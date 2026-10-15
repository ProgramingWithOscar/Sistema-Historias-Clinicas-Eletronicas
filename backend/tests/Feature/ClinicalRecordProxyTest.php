<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClinicalEncounter;
use App\Models\DeviceReading;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditOutcome;
use App\Support\Encounters\EncounterType;
use App\Support\Iot\Readings\ReadingSeverity;
use App\Support\Records\Contracts\ClinicalRecord;
use App\Support\Records\Exceptions\AccessDeniedException;
use App\Support\Records\ProtectedClinicalRecord;
use App\Support\Records\RealClinicalRecord;
use App\Support\Records\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

class ClinicalRecordProxyTest extends TestCase
{
    use RefreshDatabase;

    private User $patient;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->patient = User::factory()->create([
            'name' => 'Ana María Rodríguez',
            'role' => UserRole::Medico,
            'document_type' => 'CC',
            'document_number' => '52847391',
            'birth_date' => '1985-04-12',
            'allergies' => ['Penicilina'],
        ]);

        ClinicalEncounter::create([
            'type' => EncounterType::OutpatientControl,
            'patient_id' => $this->patient->id,
            'professional_id' => $this->patient->id,
            'professional_license' => 'RM-12345',
            'attended_at' => now(),
            'chief_complaint' => 'Control de hipertensión',
            'present_illness' => 'Paciente asintomática.',
            'diagnoses' => [['code' => 'I10', 'description' => 'Hipertensión esencial (primaria)', 'primary' => true]],
            'treatment_plan' => 'Continuar losartán.',
        ]);

        DeviceReading::create([
            'device_type' => 'sphygmomanometer',
            'loinc_code' => '85354-9',
            'display' => 'Presión arterial',
            'value' => 150,
            'unit' => 'mm[Hg]',
            'severity' => ReadingSeverity::Warning,
            'patient_id' => $this->patient->id,
            'measured_at' => now(),
        ]);
    }

    private function comoRol(UserRole $rol): User
    {
        $usuario = User::factory()->create(['role' => $rol]);
        $this->actingAs($usuario);

        return $usuario;
    }

    #[Test]
    public function el_proxy_y_el_registro_real_comparten_la_misma_interfaz(): void
    {
        // La premisa del patrón: el cliente no puede notar la diferencia, y por
        // eso no hay forma de pedir «el de verdad».
        $this->assertTrue((new ReflectionClass(RealClinicalRecord::class))
            ->implementsInterface(ClinicalRecord::class));
        $this->assertTrue((new ReflectionClass(ProtectedClinicalRecord::class))
            ->implementsInterface(ClinicalRecord::class));
    }

    #[Test]
    public function el_controlador_nunca_entrega_el_registro_real(): void
    {
        // Si existiera una puerta por la que pedir el registro sin pasar por el
        // proxy, el control de acceso sería decorativo.
        $codigo = file_get_contents(app_path('Http/Controllers/Api/ClinicalRecordController.php'));

        $this->assertStringContainsString('ProtectedClinicalRecord', $codigo);
        $this->assertStringNotContainsString('new RealClinicalRecord', $codigo);
    }

    #[Test]
    public function el_medico_ve_el_expediente_completo(): void
    {
        $this->comoRol(UserRole::Medico);

        $this->getJson("/api/clinical-records/{$this->patient->id}")
            ->assertOk()
            ->assertJsonPath('data.permissions.can.encounters', true)
            ->assertJsonPath('data.permissions.can.vitals', true)
            ->assertJsonPath('data.permissions.can.export', true)
            ->assertJsonPath('data.encounters.0.diagnoses.0.code', 'I10')
            ->assertJsonPath('data.vitals.0.display', 'Presión arterial')
            ->assertJsonPath('data.patient.allergies.0', 'Penicilina');
    }

    #[Test]
    public function el_enfermero_ve_signos_vitales_pero_no_diagnosticos(): void
    {
        $this->comoRol(UserRole::Enfermero);

        $response = $this->getJson("/api/clinical-records/{$this->patient->id}");

        $response->assertOk()
            ->assertJsonPath('data.permissions.can.vitals', true)
            ->assertJsonPath('data.permissions.can.encounters', false)
            ->assertJsonPath('data.vitals.0.display', 'Presión arterial');

        $this->assertArrayNotHasKey('encounters', $response->json('data'));
    }

    #[Test]
    public function el_administrativo_no_ve_nada_clinico(): void
    {
        $this->comoRol(UserRole::Administrativo);

        $response = $this->getJson("/api/clinical-records/{$this->patient->id}");

        $response->assertOk()
            // Identificación y fechas sí: las necesita para agendar y facturar.
            ->assertJsonPath('data.patient.name', 'Ana María Rodríguez')
            ->assertJsonPath('data.summary.encounters', 1);

        $datos = $response->json('data');
        $this->assertArrayNotHasKey('vitals', $datos);
        $this->assertArrayNotHasKey('encounters', $datos);
        // Ni siquiera las alergias, que son dato de salud.
        $this->assertArrayNotHasKey('allergies', $datos['patient']);
    }

    #[Test]
    #[DataProvider('rolesSinAccesoANotas')]
    public function pedir_las_notas_directamente_tambien_se_bloquea(string $rol): void
    {
        // No basta con ocultarlas en la respuesta general: hay que negarlas
        // también cuando alguien va derecho al endpoint.
        $this->comoRol(UserRole::from($rol));

        $this->getJson("/api/clinical-records/{$this->patient->id}/encounters")
            ->assertStatus(403)
            ->assertJsonPath('denied.operation', 'encounters')
            ->assertJsonPath('denied.role', $rol);
    }

    /** @return array<string, array{string}> */
    public static function rolesSinAccesoANotas(): array
    {
        return [
            'enfermero' => ['enfermero'],
            'administrativo' => ['administrativo'],
        ];
    }

    #[Test]
    public function solo_el_medico_puede_sacar_la_historia_de_la_institucion(): void
    {
        $this->comoRol(UserRole::Medico);
        $this->postJson("/api/clinical-records/{$this->patient->id}/export", ['standard' => 'fhir_r4'])
            ->assertOk()
            ->assertJsonPath('data.standard', 'fhir_r4');

        $this->comoRol(UserRole::Enfermero);
        $this->postJson("/api/clinical-records/{$this->patient->id}/export", ['standard' => 'fhir_r4'])
            ->assertStatus(403)
            ->assertJsonPath('denied.operation', 'export');
    }

    #[Test]
    public function el_acceso_denegado_queda_auditado(): void
    {
        // ESTE es el registro que busca un auditor: no qué vio alguien, sino
        // qué intentó ver y no pudo.
        $enfermero = $this->comoRol(UserRole::Enfermero);

        $this->getJson("/api/clinical-records/{$this->patient->id}/encounters")->assertStatus(403);

        $evento = AuditLog::where('action', 'hce.record.encounters')->firstOrFail();

        $this->assertSame(AuditOutcome::Denied, $evento->outcome);
        $this->assertSame($enfermero->id, $evento->actor_id);
        $this->assertSame($this->patient->id, $evento->subject_id);
        $this->assertSame('enfermero', $evento->metadata['role']);
    }

    #[Test]
    public function el_acceso_concedido_tambien_queda_auditado(): void
    {
        $medico = $this->comoRol(UserRole::Medico);

        $this->getJson("/api/clinical-records/{$this->patient->id}")->assertOk();

        $evento = AuditLog::where('action', 'hce.record.encounters')->firstOrFail();

        $this->assertSame(AuditOutcome::Success, $evento->outcome);
        $this->assertSame($medico->id, $evento->actor_id);
    }

    #[Test]
    public function el_proxy_no_toca_la_base_de_datos_si_niega_el_acceso(): void
    {
        // Carga diferida: si no hay permiso, el expediente no llega a existir.
        // Es la diferencia práctica con un Decorator, que recibe el objeto ya
        // construido.
        $administrativo = User::factory()->create(['role' => UserRole::Administrativo]);
        $proxy = new ProtectedClinicalRecord($this->patient, $administrativo);

        $consultas = 0;
        \DB::listen(function () use (&$consultas) {
            $consultas++;
        });

        try {
            $proxy->encounters();
            $this->fail('Debió negarse el acceso.');
        } catch (AccessDeniedException) {
            // Sólo la consulta que escribe la auditoría, ninguna al expediente.
            $this->assertLessThanOrEqual(1, $consultas);
        }
    }

    #[Test]
    public function el_mensaje_de_denegacion_explica_que_se_puede_ver(): void
    {
        // Quien se topa con esto suele ser personal haciendo su trabajo, no un
        // intruso: el mensaje debe orientar, no sólo cerrar la puerta.
        $this->comoRol(UserRole::Administrativo);

        $this->getJson("/api/clinical-records/{$this->patient->id}/encounters")
            ->assertStatus(403)
            ->assertJsonPath('denied.scope', 'Identificación y fechas de atención, sin contenido clínico')
            ->assertJsonPath('denied.role_label', 'Administrativo');
    }

    #[Test]
    public function el_registro_real_no_comprueba_permisos(): void
    {
        // El control vive sólo en el proxy. Si el registro real tuviera sus
        // propias comprobaciones, la regla estaría en dos sitios.
        $codigo = file_get_contents(app_path('Support/Records/RealClinicalRecord.php'));

        $this->assertStringNotContainsString('UserRole', $codigo);
        $this->assertStringNotContainsString('canRead', $codigo);
    }

    #[Test]
    public function la_consulta_del_expediente_exige_sesion(): void
    {
        app('auth')->forgetGuards();

        $this->getJson("/api/clinical-records/{$this->patient->id}")->assertUnauthorized();
    }
}
