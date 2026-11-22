<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TreatmentStepsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->actingAs(User::factory()->create());
    }

    #[Test]
    public function devuelve_todos_los_pasos_en_orden_clinico_y_planos(): void
    {
        $response = $this->getJson('/api/treatment-protocols/hta_resistente/steps');

        $response->assertOk()
            ->assertJsonPath('data.total', 9)
            ->assertJsonPath('data.filters', ['kind' => null, 'day' => null])
            ->assertJsonPath('data.steps.0.kind', 'medication')
            ->assertJsonPath('data.steps.0.phase', 'Fase 1 · Inducción')
            ->assertJsonPath('data.steps.0.starts_on_day', 1)
            ->assertJsonPath('data.steps.4.active_ingredient', 'Espironolactona')
            ->assertJsonPath('data.steps.4.starts_on_day', 31);

        // La lista es plana: el cliente no recibe árbol que recorrer.
        $this->assertArrayNotHasKey('children', $response->json('data.steps.0'));
    }

    #[Test]
    public function filtra_por_tipo_de_paso(): void
    {
        $this->getJson('/api/treatment-protocols/hta_resistente/steps?kind=medication')
            ->assertOk()
            ->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.steps.*.active_ingredient', ['Losartán', 'Hidroclorotiazida', 'Espironolactona']);
    }

    #[Test]
    public function responde_que_le_toca_al_paciente_un_dia_concreto(): void
    {
        $this->getJson('/api/treatment-protocols/hta_resistente/steps?day=40')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.steps.0.active_ingredient', 'Espironolactona')
            ->assertJsonPath('data.steps.1.label', 'Potasio sérico y creatinina');
    }

    #[Test]
    public function combina_tipo_y_dia(): void
    {
        $this->getJson('/api/treatment-protocols/dm2_inicial/steps?kind=medication&day=100')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.steps.0.active_ingredient', 'Glibenclamida');
    }

    #[Test]
    public function rechaza_un_dia_fuera_del_tratamiento_y_un_tipo_desconocido(): void
    {
        $this->getJson('/api/treatment-protocols/hta_resistente/steps?day=181')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('day');

        $this->getJson('/api/treatment-protocols/hta_resistente/steps?kind=cirugia')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('kind');
    }

    #[Test]
    public function los_reportes_del_protocolo_los_calcula_un_visitante(): void
    {
        $this->getJson('/api/treatment-protocols/hta_resistente/reports/cost')
            ->assertOk()
            ->assertJsonPath('data.total', 250100)
            ->assertJsonPath('meta.reports.1.key', 'fhir');

        $this->getJson('/api/treatment-protocols/hta_resistente/reports/fhir')
            ->assertOk()
            ->assertJsonPath('data.resourceType', 'CarePlan');

        $this->getJson('/api/treatment-protocols/dm2_inicial/reports/checklist')
            ->assertOk()
            ->assertJsonPath('data.phases.0.phase', 'Fase 1 · Monoterapia');

        $this->getJson('/api/treatment-protocols/hta_resistente/reports/inventado')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('report');
    }

    #[Test]
    public function el_controlador_no_recorre_el_arbol_a_mano(): void
    {
        $codigo = file_get_contents(app_path('Http/Controllers/Api/TreatmentProtocolController.php'));

        $this->assertStringNotContainsString('->children()', $codigo);
        $this->assertStringNotContainsString('instanceof', $codigo);
    }
}
