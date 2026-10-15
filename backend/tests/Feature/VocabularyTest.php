<?php

namespace Tests\Feature;

use App\Models\ClinicalEncounter;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Vocabulary\ConceptFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VocabularyTest extends TestCase
{
    use RefreshDatabase;

    private User $professional;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();
        ConceptFactory::flushPool();

        $this->professional = User::factory()->create();
        $this->actingAs($this->professional);
    }

    /**
     * @param  array<string, mixed>  $diagnostico
     * @return array<string, mixed>
     */
    private function consulta(array $diagnostico): array
    {
        return [
            'encounter_type' => 'teleconsultation',
            'consent' => true,
            'channel' => 'Videollamada institucional',
            'professional_license' => 'RM-12345',
            'chief_complaint' => 'Control',
            'present_illness' => 'Paciente estable, sin cambios desde la última consulta.',
            'diagnoses' => [$diagnostico],
            'treatment_plan' => 'Continuar manejo actual y control en tres meses.',
        ];
    }

    #[Test]
    public function el_mismo_codigo_ya_no_puede_tener_dos_descripciones(): void
    {
        // ESTE era el problema real: en la base de datos había «I10 —
        // Hipertensión esencial» y «I10 — Hipertensión esencial (primaria)».
        $this->postJson('/api/clinical-encounters', $this->consulta(
            ['code' => 'I10', 'description' => 'Hipertensión esencial', 'primary' => true]
        ))->assertCreated();

        $this->postJson('/api/clinical-encounters', $this->consulta(
            ['code' => 'I10', 'description' => 'Presión alta', 'primary' => true]
        ))->assertCreated();

        $descripciones = ClinicalEncounter::all()
            ->flatMap(fn ($e) => array_column($e->diagnoses, 'description'))
            ->unique()
            ->values()
            ->all();

        $this->assertSame(['Hipertensión esencial (primaria)'], $descripciones);
    }

    #[Test]
    public function la_nota_marca_si_el_codigo_estaba_catalogado(): void
    {
        $this->postJson('/api/clinical-encounters', $this->consulta(
            ['code' => 'E11.9', 'description' => 'lo que sea', 'primary' => true]
        ))
            ->assertCreated()
            ->assertJsonPath('data.diagnoses.0.catalogued', true)
            ->assertJsonPath('data.diagnoses.0.description', 'Diabetes mellitus tipo 2 sin complicaciones');
    }

    #[Test]
    public function un_codigo_fuera_del_catalogo_se_acepta_y_queda_senalado(): void
    {
        $this->postJson('/api/clinical-encounters', $this->consulta(
            ['code' => 'Z99.9', 'description' => 'Diagnóstico raro', 'primary' => true]
        ))
            ->assertCreated()
            ->assertJsonPath('data.diagnoses.0.catalogued', false)
            ->assertJsonPath('data.diagnoses.0.description', 'Diagnóstico raro');
    }

    #[Test]
    public function busca_diagnosticos_por_texto_para_el_autocompletado(): void
    {
        // Se busca por el prefijo que realmente teclea alguien, no por la
        // palabra completa: «hipertensión» e «hipertensiva» comparten raíz
        // pero no son subcadena la una de la otra.
        $response = $this->getJson('/api/vocabulary/cie10?q=hipertensi');

        $response->assertOk();
        $codigos = array_column($response->json('data'), 'code');

        $this->assertContains('I10', $codigos);        // Hipertensión esencial
        $this->assertContains('I16.0', $codigos);      // Urgencia hipertensiva
        $this->assertContains('I11.9', $codigos);      // Cardíaca hipertensiva
    }

    #[Test]
    public function busca_tambien_por_codigo(): void
    {
        $this->getJson('/api/vocabulary/cie10?q=E11')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'E11.9');
    }

    #[Test]
    public function busca_observables_loinc(): void
    {
        $response = $this->getJson('/api/vocabulary/loinc?q=glucosa');

        $response->assertOk();
        $codigos = array_column($response->json('data'), 'code');

        $this->assertContains('1558-6', $codigos);
        $this->assertContains('2339-0', $codigos);
    }

    #[Test]
    public function el_catalogo_devuelve_la_unidad_oficial_del_observable(): void
    {
        $this->getJson('/api/vocabulary/loinc?q=85354-9')
            ->assertOk()
            ->assertJsonPath('data.0.display', 'Presión arterial')
            ->assertJsonPath('data.0.unit', 'mm[Hg]');
    }

    #[Test]
    public function las_estadisticas_muestran_cuantos_conceptos_se_comparten(): void
    {
        // Tres consultas con el mismo diagnóstico: un solo concepto en el pool.
        foreach (range(1, 3) as $i) {
            $this->postJson('/api/clinical-encounters', $this->consulta(
                ['code' => 'I10', 'description' => 'Hipertensión', 'primary' => true]
            ))->assertCreated();
        }

        $this->getJson('/api/vocabulary/stats')
            ->assertOk()
            ->assertJsonPath('data.by_catalog.Cie10Catalog', 1);
    }

    #[Test]
    public function el_vocabulario_exige_sesion(): void
    {
        app('auth')->forgetGuards();

        $this->getJson('/api/vocabulary/cie10?q=hipertension')->assertUnauthorized();
    }
}
