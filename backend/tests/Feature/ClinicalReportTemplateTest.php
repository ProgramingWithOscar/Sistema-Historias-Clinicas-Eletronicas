<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClinicalEncounter;
use App\Models\DeviceReading;
use App\Models\PatientTreatment;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Encounters\EncounterType;
use App\Support\Records\UserRole;
use App\Support\Reports\ClinicalReport;
use App\Support\Reports\CriticalReadingsReport;
use App\Support\Reports\RipsDiagnosisReport;
use App\Support\Reports\TreatmentAdherenceReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class ClinicalReportTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $medico;

    private User $paciente;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->medico = User::factory()->create(['role' => UserRole::Medico]);
        $this->paciente = User::factory()->create(['name' => 'Ana María Rodríguez']);
        $this->actingAs($this->medico);
    }

    private function atencion(array $diagnosticos): void
    {
        ClinicalEncounter::create([
            'type' => EncounterType::OutpatientControl,
            'patient_id' => $this->paciente->id,
            'professional_id' => $this->medico->id,
            'professional_license' => 'RM-1',
            'attended_at' => now(),
            'chief_complaint' => 'Control',
            'present_illness' => 'Control de rutina.',
            'diagnoses' => $diagnosticos,
            'treatment_plan' => 'Continuar.',
        ]);
    }

    // ── Estructura del patrón ──────────────────────────────────────────────

    #[Test]
    public function el_metodo_plantilla_es_final_y_la_clase_abstracta(): void
    {
        $clase = new ReflectionClass(ClinicalReport::class);

        $this->assertTrue($clase->isAbstract());
        $this->assertTrue($clase->getMethod('generate')->isFinal());
        $this->assertTrue($clase->getMethod('toCsv')->isFinal());
    }

    #[Test]
    public function distingue_operaciones_abstractas_de_ganchos(): void
    {
        $clase = new ReflectionClass(ClinicalReport::class);

        foreach (['key', 'title', 'description', 'columns', 'collect'] as $abstracta) {
            $this->assertTrue($clase->getMethod($abstracta)->isAbstract(), "{$abstracta} debería ser abstracta");
        }

        foreach (['allowedRoles', 'requiresAnonymization', 'summarize'] as $gancho) {
            $this->assertFalse($clase->getMethod($gancho)->isAbstract(), "{$gancho} es un gancho con valor por defecto");
        }
    }

    #[Test]
    public function cada_reporte_redefine_solo_los_ganchos_que_necesita(): void
    {
        $redefine = fn (string $clase, string $metodo) => (new ReflectionMethod($clase, $metodo))->getDeclaringClass()->getName() === $clase;

        // RIPS: roles y resumen; no anonimiza (filas agregadas).
        $this->assertTrue($redefine(RipsDiagnosisReport::class, 'allowedRoles'));
        $this->assertFalse($redefine(RipsDiagnosisReport::class, 'requiresAnonymization'));

        // Seguimiento: anonimiza, pero lo ve cualquier rol.
        $this->assertTrue($redefine(TreatmentAdherenceReport::class, 'requiresAnonymization'));
        $this->assertFalse($redefine(TreatmentAdherenceReport::class, 'allowedRoles'));

        // Ninguno puede redefinir el método plantilla.
        foreach ([RipsDiagnosisReport::class, TreatmentAdherenceReport::class, CriticalReadingsReport::class] as $clase) {
            $this->assertFalse($redefine($clase, 'generate'));
        }
    }

    // ── Los reportes en uso ─────────────────────────────────────────────────

    #[Test]
    public function el_rips_cuenta_por_codigo_con_la_descripcion_oficial(): void
    {
        // Dos médicos escribieron I10 con textos distintos: el Flyweight unifica.
        $this->atencion([['code' => 'I10', 'description' => 'Hipertensión esencial', 'primary' => true]]);
        $this->atencion([['code' => 'I10', 'description' => 'HTA', 'primary' => true], ['code' => 'E11', 'description' => 'Diabetes']]);

        $reporte = $this->getJson('/api/reports/rips_diagnoses')->assertOk()->json('data');

        $this->assertSame(['codes' => 2, 'diagnoses' => 3], $reporte['summary']);
        $this->assertSame('I10', $reporte['rows'][0]['code']);
        $this->assertSame(2, $reporte['rows'][0]['total']);
        $this->assertSame(2, $reporte['rows'][0]['as_primary']);
        $this->assertNotSame('HTA', $reporte['rows'][0]['description']);
    }

    #[Test]
    public function el_gancho_de_anonimizacion_depende_de_quien_pide(): void
    {
        PatientTreatment::create(['patient_id' => $this->paciente->id, 'protocol_key' => 'hta_resistente', 'prescribed_by' => $this->medico->id]);

        // El médico ve el nombre.
        $this->getJson('/api/reports/treatment_adherence')
            ->assertOk()
            ->assertJsonPath('data.anonymized', false)
            ->assertJsonPath('data.rows.0.patient', 'Ana María Rodríguez');

        // El administrativo ve el MISMO reporte con seudónimo.
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrativo]));

        $reporte = $this->getJson('/api/reports/treatment_adherence')->assertOk()->json('data');

        $this->assertTrue($reporte['anonymized']);
        $this->assertStringStartsWith('PAC-', $reporte['rows'][0]['patient']);
        $this->assertArrayNotHasKey('patient_id', $reporte['rows'][0]);
        $this->assertStringNotContainsString('Rodríguez', json_encode($reporte));
    }

    #[Test]
    public function las_lecturas_criticas_se_agrupan_por_mes_y_criterio(): void
    {
        foreach ([['glucometer', 'adult'], ['glucometer', 'adult'], ['sphygmomanometer', 'pregnancy']] as [$dispositivo, $criterio]) {
            DeviceReading::create([
                'device_type' => $dispositivo, 'loinc_code' => 'x', 'display' => 'x', 'value' => 1, 'unit' => 'x',
                'severity' => 'critical', 'interpretation' => $criterio, 'patient_id' => $this->paciente->id, 'measured_at' => now(),
            ]);
        }

        $reporte = $this->getJson('/api/reports/critical_readings')->assertOk()->json('data');

        $this->assertSame(3, $reporte['summary']['critical_readings']);
        $glucometro = collect($reporte['rows'])->firstWhere('device', 'Glucómetro');
        $this->assertSame(2, $glucometro['total']);
        $this->assertSame(1, $glucometro['patients']);
    }

    #[Test]
    public function el_gancho_de_roles_lo_aplica_la_plantilla(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Enfermero]));
        $this->getJson('/api/reports/rips_diagnoses')->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => UserRole::Administrativo]));
        $this->getJson('/api/reports/critical_readings')->assertForbidden();

        $catalogo = collect($this->getJson('/api/reports')->json('data'))->pluck('available', 'key')->all();
        $this->assertSame(['rips_diagnoses' => true, 'treatment_adherence' => true, 'critical_readings' => false], $catalogo);
    }

    #[Test]
    public function todo_reporte_queda_auditado_por_la_plantilla(): void
    {
        $this->getJson('/api/reports/rips_diagnoses')->assertOk();
        $this->getJson('/api/reports/critical_readings')->assertOk();

        $this->assertSame(
            ['rips_diagnoses', 'critical_readings'],
            AuditLog::where('action', 'hce.report.generated')->orderBy('id')->get()->map(fn ($l) => $l->metadata['report'])->all(),
        );
    }

    #[Test]
    public function el_csv_se_arma_igual_para_todos_los_reportes(): void
    {
        $this->atencion([['code' => 'I10', 'description' => 'Hipertensión esencial', 'primary' => true]]);

        $respuesta = $this->get('/api/reports/rips_diagnoses?format=csv')->assertOk();

        $this->assertStringContainsString('text/csv', $respuesta->headers->get('Content-Type'));
        $lineas = array_values(array_filter(explode("\n", $respuesta->getContent())));
        $this->assertSame('Código,"Descripción oficial",Capítulo,Registros,"Como principal"', $lineas[0]);
        $this->assertStringStartsWith('I10,', $lineas[1]);
    }

    #[Test]
    public function un_reporte_inexistente_no_existe(): void
    {
        $this->getJson('/api/reports/inventado')->assertNotFound();
    }
}
