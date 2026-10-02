<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TreatmentProtocolTest extends TestCase
{
    use RefreshDatabase;

    private User $professional;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->professional = User::factory()->create(['name' => 'Dra. Helena Ruiz']);
        $this->actingAs($this->professional);
    }

    #[Test]
    public function lista_los_protocolos_con_sus_indicadores_agregados(): void
    {
        $response = $this->getJson('/api/treatment-protocols');

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.key', 'hta_resistente')
            // Los números los calcula el árbol, no están digitados en ningún campo.
            ->assertJsonPath('data.0.duration_days', 180)
            ->assertJsonPath('data.0.step_count', 9)
            ->assertJsonPath('data.0.phase_count', 3);
    }

    #[Test]
    public function devuelve_el_arbol_completo_del_protocolo(): void
    {
        $response = $this->getJson('/api/treatment-protocols/hta_resistente');

        $response->assertOk()
            ->assertJsonPath('data.kind', 'protocol')
            ->assertJsonPath('data.children.0.kind', 'phase')
            ->assertJsonPath('data.children.0.label', 'Fase 1 · Inducción')
            ->assertJsonPath('data.children.0.children.0.kind', 'medication')
            ->assertJsonPath('data.children.0.children.0.active_ingredient', 'Losartán')
            ->assertJsonPath('data.children.0.children.2.kind', 'procedure')
            ->assertJsonPath('data.children.0.children.3.kind', 'education');
    }

    #[Test]
    public function cada_nodo_del_arbol_trae_sus_propios_indicadores(): void
    {
        $arbol = $this->getJson('/api/treatment-protocols/hta_resistente')->json('data');

        // Fase 1: máx(30, 30, 15, 0) = 30, con 4 pasos.
        $this->assertSame(30, $arbol['children'][0]['duration_days']);
        $this->assertSame(4, $arbol['children'][0]['step_count']);

        // Fase 2: máx(60, 10, 30) = 60, con 3 pasos.
        $this->assertSame(60, $arbol['children'][1]['duration_days']);
        $this->assertSame(3, $arbol['children'][1]['step_count']);

        // La raíz suma las tres fases.
        $this->assertSame(180, $arbol['duration_days']);
    }

    #[Test]
    public function detecta_una_interaccion_grave_entre_dos_fases_distintas(): void
    {
        // ESTE es el hallazgo que el patrón hace posible: el losartán está en la
        // fase 1 y la espironolactona en la fase 2. Ninguna fase tiene problema
        // por separado; el árbol completo sí.
        $response = $this->postJson('/api/treatment-protocols/hta_resistente/safety-check');

        $response->assertOk()
            ->assertJsonPath('data.protocol.key', 'hta_resistente')
            ->assertJsonPath('data.interactions.has_warnings', true)
            ->assertJsonPath('data.interactions.most_severe', 'grave');

        $hallazgos = collect($response->json('data.interactions.interactions'));
        $cruzada = $hallazgos->firstWhere('severity', 'grave');

        $this->assertNotNull($cruzada);
        $this->assertEqualsCanonicalizing(
            ['Losartán', 'Espironolactona'],
            [$cruzada['drug_a'], $cruzada['drug_b']],
        );
    }

    #[Test]
    public function el_protocolo_de_diabetes_tambien_cruza_fases(): void
    {
        $this->postJson('/api/treatment-protocols/dm2_inicial/safety-check')
            ->assertOk()
            ->assertJsonPath('data.interactions.most_severe', 'moderada')
            ->assertJsonPath('data.interactions.has_warnings', true);
    }

    #[Test]
    public function un_protocolo_sin_riesgo_no_genera_alerta(): void
    {
        // Acetaminofén + ibuprofeno es asociación aceptada: se reporta como leve
        // y no debe frenar al profesional.
        $this->postJson('/api/treatment-protocols/ira_ambulatoria/safety-check')
            ->assertOk()
            ->assertJsonPath('data.interactions.most_severe', 'leve')
            ->assertJsonPath('data.interactions.has_warnings', false);
    }

    #[Test]
    public function la_verificacion_usa_los_medicamentos_de_todo_el_arbol(): void
    {
        $response = $this->postJson('/api/treatment-protocols/hta_resistente/safety-check');

        $response->assertOk()->assertJsonPath('data.interactions.checked_drugs', [
            'Losartán', 'Hidroclorotiazida', 'Espironolactona',
        ]);
    }

    #[Test]
    public function un_protocolo_inexistente_se_rechaza(): void
    {
        $this->getJson('/api/treatment-protocols/protocolo_inventado')
            ->assertStatus(422)
            ->assertJsonValidationErrors('protocol');
    }

    #[Test]
    public function la_verificacion_queda_auditada_con_los_datos_del_arbol(): void
    {
        $this->postJson('/api/treatment-protocols/hta_resistente/safety-check')->assertOk();

        $evento = AuditLog::where('action', 'hce.protocol.safety_checked')->firstOrFail();

        $this->assertSame($this->professional->id, $evento->actor_id);
        $this->assertSame('hta_resistente', $evento->metadata['protocol']);
        $this->assertSame('grave', $evento->metadata['warning']);
        $this->assertSame(9, $evento->metadata['steps']);
        $this->assertSame(180, $evento->metadata['duration_days']);
    }

    #[Test]
    public function los_protocolos_exigen_sesion(): void
    {
        app('auth')->forgetGuards();

        $this->getJson('/api/treatment-protocols')->assertUnauthorized();
    }
}
