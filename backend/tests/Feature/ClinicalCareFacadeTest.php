<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClinicalEncounter;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Care\ClinicalCareFacade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class ClinicalCareFacadeTest extends TestCase
{
    use RefreshDatabase;

    private User $professional;

    private User $patient;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->professional = User::factory()->create(['name' => 'Dra. Helena Ruiz']);
        $this->patient = User::factory()->create([
            'name' => 'Ana María Rodríguez',
            'document_type' => 'CC',
            'document_number' => '52847391',
            'birth_date' => '1985-04-12',
        ]);

        $this->actingAs($this->professional);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function consulta(array $extra = []): array
    {
        return [
            'encounter_type' => 'outpatient_control',
            'patient_id' => $this->patient->id,
            'professional_license' => 'RM-12345',
            'present_illness' => 'Paciente asintomática, adherente al tratamiento.',
            'history' => 'Hipertensa desde 2019, sin otras comorbilidades.',
            'follow_up_at' => now()->addMonths(3)->toDateString(),
            ...$extra,
        ];
    }

    #[Test]
    public function una_sola_peticion_hace_el_recorrido_completo(): void
    {
        // Antes esto eran hasta cinco llamadas en el orden correcto.
        $response = $this->postJson('/api/clinical-care', $this->consulta([
            'template' => 'hta_control',
            'protocol' => 'hta_resistente',
            'export_as' => 'fhir_r4',
            'seals' => ['sign'],
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.has_warnings', true)
            ->assertJsonPath('data.protocol.key', 'hta_resistente')
            ->assertJsonPath('data.export.standard', 'fhir_r4');

        // La fachada declara qué coordinó: la caja no es negra.
        $pasos = $response->json('data.steps');
        $this->assertCount(5, $pasos);
        $this->assertStringContainsString('plantilla', $pasos[0]);
        $this->assertStringContainsString('protocolo', $pasos[1]);
        $this->assertStringContainsString('nota', $pasos[2]);
        $this->assertStringContainsString('fórmula', $pasos[3]);
        $this->assertStringContainsString('exportada', $pasos[4]);
    }

    #[Test]
    public function la_plantilla_rellena_lo_que_el_profesional_no_escribio(): void
    {
        $this->postJson('/api/clinical-care', $this->consulta(['template' => 'hta_control']))
            ->assertCreated();

        $nota = ClinicalEncounter::latest('id')->firstOrFail();

        // Motivo, diagnóstico y plan salieron de la copia del prototipo.
        $this->assertSame('Control de hipertensión arterial', $nota->chief_complaint);
        $this->assertSame('I10', $nota->diagnoses[0]['code']);
        $this->assertNotEmpty($nota->treatment_plan);
    }

    #[Test]
    public function lo_que_escribe_el_profesional_gana_sobre_la_plantilla(): void
    {
        $this->postJson('/api/clinical-care', $this->consulta([
            'template' => 'hta_control',
            'chief_complaint' => 'Hipertensión no controlada',
        ]))->assertCreated();

        $this->assertSame(
            'Hipertensión no controlada',
            ClinicalEncounter::latest('id')->firstOrFail()->chief_complaint,
        );
    }

    #[Test]
    public function el_protocolo_receta_su_fase_inicial_y_no_el_arbol_entero(): void
    {
        // Un protocolo de 180 días no se entrega completo en una consulta: sólo
        // la fase que arranca hoy.
        $this->postJson('/api/clinical-care', $this->consulta([
            'template' => 'hta_control',
            'protocol' => 'hta_resistente',
        ]))->assertCreated();

        $principios = array_column(
            ClinicalEncounter::latest('id')->firstOrFail()->prescriptions,
            'active_ingredient',
        );

        // Fase 1: losartán e hidroclorotiazida. La espironolactona es de la 2.
        $this->assertContains('Losartán', $principios);
        $this->assertContains('Hidroclorotiazida', $principios);
        $this->assertNotContains('Espironolactona', $principios);
    }

    #[Test]
    public function la_verificacion_mira_tambien_las_fases_futuras_del_protocolo(): void
    {
        // Lo que hace valiosa la coordinación: se receta la fase 1, pero se
        // avisa YA de que la fase 2 traerá un problema con lo de hoy.
        $response = $this->postJson('/api/clinical-care', $this->consulta([
            'template' => 'hta_control',
            'protocol' => 'hta_resistente',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.interactions.most_severe', 'grave');

        $this->assertContains('Espironolactona', $response->json('data.interactions.checked_drugs'));
    }

    #[Test]
    public function sin_protocolo_ni_plantilla_tambien_funciona(): void
    {
        $response = $this->postJson('/api/clinical-care', $this->consulta([
            'chief_complaint' => 'Control de rutina',
            'diagnoses' => [['code' => 'Z00.0', 'description' => 'Examen médico general', 'primary' => true]],
            'treatment_plan' => 'Continuar hábitos saludables y control anual.',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.protocol', null)
            ->assertJsonPath('data.export', null)
            // Sin fármacos no hay nada que verificar.
            ->assertJsonPath('data.interactions', null);

        $this->assertSame(['nota de atención construida y validada'], $response->json('data.steps'));
    }

    #[Test]
    public function la_fachada_no_debilita_la_validacion_del_builder(): void
    {
        // Coordinar no es saltarse reglas: el control ambulatorio sigue
        // exigiendo antecedentes.
        $datos = $this->consulta(['template' => 'hta_control']);
        unset($datos['history']);

        $this->postJson('/api/clinical-care', $datos)
            ->assertStatus(422)
            ->assertJsonValidationErrors('history');
    }

    #[Test]
    public function una_urgencia_sin_triaje_se_rechaza_igual_que_por_la_via_larga(): void
    {
        $this->postJson('/api/clinical-care', [
            'encounter_type' => 'emergency',
            'patient_id' => $this->patient->id,
            'professional_license' => 'RM-12345',
            'chief_complaint' => 'Cefalea intensa',
            'present_illness' => 'Cuadro de tres horas de evolución.',
            'physical_exam' => 'Paciente álgida, sin focalización neurológica.',
            'diagnoses' => [['code' => 'I10', 'description' => 'Hipertensión esencial', 'primary' => true]],
            'treatment_plan' => 'Monitorización y antihipertensivo endovenoso.',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('triage');
    }

    #[Test]
    public function el_documento_exportado_sale_sellado_si_se_pide(): void
    {
        $response = $this->postJson('/api/clinical-care', $this->consulta([
            'template' => 'hta_control',
            'export_as' => 'fhir_r4',
            'seals' => ['sign', 'encrypt'],
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.export.seals', ['sign', 'encrypt'])
            ->assertJsonPath('data.export.document.encrypted', true);
    }

    #[Test]
    public function la_atencion_completa_deja_un_evento_que_la_resume(): void
    {
        $this->postJson('/api/clinical-care', $this->consulta([
            'template' => 'hta_control',
            'protocol' => 'hta_resistente',
        ]))->assertCreated();

        $evento = AuditLog::where('action', 'hce.care.completed')->firstOrFail();

        $this->assertSame($this->professional->id, $evento->actor_id);
        $this->assertSame($this->patient->id, $evento->metadata['patient_id']);
        $this->assertSame('hta_control', $evento->metadata['template']);
        $this->assertSame('hta_resistente', $evento->metadata['protocol']);
        $this->assertSame('grave', $evento->metadata['warning']);
    }

    #[Test]
    public function los_subsistemas_siguen_auditando_por_su_cuenta(): void
    {
        // Una fachada no sustituye a los subsistemas: los coordina. Cada uno
        // sigue dejando su propio rastro.
        $this->postJson('/api/clinical-care', $this->consulta([
            'template' => 'hta_control',
            'export_as' => 'fhir_r4',
        ]))->assertCreated();

        $acciones = AuditLog::pluck('action')->all();

        $this->assertContains('hce.care.completed', $acciones);
        $this->assertContains('hce.export.generated', $acciones);
    }

    #[Test]
    public function la_via_larga_sigue_funcionando(): void
    {
        // La fachada es un atajo cómodo, no un muro: quien quiera usar los
        // subsistemas por separado puede seguir haciéndolo.
        $this->postJson('/api/clinical-encounters', $this->consulta([
            'chief_complaint' => 'Control de hipertensión',
            'diagnoses' => [['code' => 'I10', 'description' => 'Hipertensión esencial', 'primary' => true]],
            'treatment_plan' => 'Continuar losartán y dieta hiposódica.',
        ]))->assertCreated();

        $this->getJson('/api/encounter-templates')->assertOk();
        $this->postJson('/api/interaction-checks', ['drugs' => ['Losartán', 'Ibuprofeno']])->assertOk();
    }

    #[Test]
    public function el_controlador_de_la_fachada_no_conoce_ningun_subsistema(): void
    {
        // La medida del patrón: el cliente pasó de cinco subsistemas a uno.
        $codigo = file_get_contents(app_path('Http/Controllers/Api/ClinicalCareController.php'));
        $usos = preg_match_all('/^use App\\\\Support\\\\[^;]+;$/m', $codigo, $m);

        $this->assertSame(1, $usos, 'El controlador sólo debería conocer la fachada.');
        $this->assertStringContainsString('ClinicalCareFacade', $m[0][0]);
    }

    #[Test]
    public function la_fachada_solo_coordina_y_no_decide_nada_clinico(): void
    {
        // Guardia contra el objeto-Dios: la fachada no debe acumular reglas de
        // negocio. Si crece mucho o empieza a decidir, esta prueba avisa.
        $clase = new ReflectionClass(ClinicalCareFacade::class);
        $publicos = array_filter(
            $clase->getMethods(ReflectionMethod::IS_PUBLIC),
            fn ($m) => $m->getDeclaringClass()->getName() === ClinicalCareFacade::class
                && $m->getName() !== '__construct',
        );

        $this->assertCount(1, $publicos, 'La fachada expone un solo punto de entrada.');
        $this->assertSame('attend', reset($publicos)->getName());

        $lineas = $clase->getEndLine() - $clase->getStartLine();
        $this->assertLessThan(140, $lineas, 'La fachada está creciendo: revisa si se le coló lógica de negocio.');
    }
}
