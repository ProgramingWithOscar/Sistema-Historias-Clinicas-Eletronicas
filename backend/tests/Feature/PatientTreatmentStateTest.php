<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PatientTreatment;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Records\UserRole;
use App\Support\Treatments\States\ActiveState;
use App\Support\Treatments\States\BaseTreatmentState;
use App\Support\Treatments\States\CancelledState;
use App\Support\Treatments\States\CompletedState;
use App\Support\Treatments\States\ScheduledState;
use App\Support\Treatments\States\SuspendedState;
use App\Support\Treatments\States\TreatmentState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PatientTreatmentStateTest extends TestCase
{
    use RefreshDatabase;

    private User $medico;

    private User $paciente;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->medico = User::factory()->create(['role' => UserRole::Medico]);
        $this->paciente = User::factory()->create();
        $this->actingAs($this->medico);
    }

    private function asignar(bool $iniciar = false): int
    {
        return $this->postJson('/api/patient-treatments', [
            'patient_id' => $this->paciente->id,
            'protocol' => 'hta_resistente',
            'start_now' => $iniciar,
        ])->assertCreated()->json('data.id');
    }

    private function accion(int $id, string $accion, array $body = []): TestResponse
    {
        return $this->postJson("/api/patient-treatments/{$id}/{$accion}", $body);
    }

    // ── Estructura del patrón ──────────────────────────────────────────────

    #[Test]
    #[DataProvider('estados')]
    public function cada_estado_declara_lo_que_admite(string $clase, array $acciones, bool $final): void
    {
        /** @var TreatmentState $estado */
        $estado = new $clase;

        $this->assertInstanceOf(TreatmentState::class, $estado);
        $this->assertSame($acciones, $estado->allowedActions());
        $this->assertSame($final, $estado->isFinal());
    }

    /** @return array<string, array{class-string, list<string>, bool}> */
    public static function estados(): array
    {
        return [
            'programado' => [ScheduledState::class, ['start', 'cancel'], false],
            'activo' => [ActiveState::class, ['advance', 'suspend', 'complete', 'cancel'], false],
            'suspendido' => [SuspendedState::class, ['resume', 'cancel'], false],
            'completado' => [CompletedState::class, [], true],
            'cancelado' => [CancelledState::class, [], true],
        ];
    }

    #[Test]
    public function el_contexto_no_pregunta_por_su_estado(): void
    {
        // Las acciones del tratamiento delegan; ninguna compara el estado.
        $codigo = file_get_contents(app_path('Models/PatientTreatment.php'));
        $controlador = file_get_contents(app_path('Http/Controllers/Api/PatientTreatmentController.php'));

        foreach ([$codigo, $controlador] as $fuente) {
            $this->assertDoesNotMatchRegularExpression("/state\s*===?\s*'/", $fuente);
            $this->assertStringNotContainsString("=== 'active'", $fuente);
            $this->assertStringNotContainsString('instanceof ActiveState', $fuente);
        }
    }

    #[Test]
    public function los_estados_finales_no_sobreescriben_nada(): void
    {
        foreach ([CompletedState::class, CancelledState::class] as $final) {
            foreach (['start', 'advance', 'suspend', 'resume', 'complete', 'cancel'] as $accion) {
                $this->assertSame(
                    BaseTreatmentState::class,
                    (new \ReflectionMethod($final, $accion))->getDeclaringClass()->getName(),
                );
            }
        }
    }

    // ── Ciclo de vida ───────────────────────────────────────────────────────

    #[Test]
    public function un_tratamiento_nuevo_queda_programado(): void
    {
        $id = $this->asignar();

        $this->getJson("/api/patient-treatments/{$id}")
            ->assertOk()
            ->assertJsonPath('data.state', 'scheduled')
            ->assertJsonPath('data.allowed_actions', ['start', 'cancel'])
            ->assertJsonPath('data.today', [])
            ->assertJsonPath('data.events.0.action', 'prescribe');
    }

    #[Test]
    public function iniciar_lo_activa_en_la_fase_1_y_le_da_agenda(): void
    {
        $id = $this->asignar();

        $data = $this->accion($id, 'start')->assertOk()->json('data');

        $this->assertSame('active', $data['state']);
        $this->assertSame(1, $data['current_phase']);
        $this->assertSame('Fase 1 · Inducción', $data['phase_label']);

        // Día 1: los dos fármacos de la fase y la educación inicial (Iterator).
        $this->assertSame(
            ['Losartán', 'Hidroclorotiazida'],
            array_values(array_filter(array_column($data['today'], 'active_ingredient'))),
        );
    }

    #[Test]
    public function la_agenda_avanza_con_los_dias(): void
    {
        $id = $this->asignar(iniciar: true);
        $this->travel(14)->days();

        $hoy = $this->getJson("/api/patient-treatments/{$id}")->json('data.today');

        $this->assertContains('Control de presión arterial en consulta', array_column($hoy, 'label'));
    }

    #[Test]
    public function avanzar_desde_la_ultima_fase_completa_el_tratamiento(): void
    {
        $id = $this->asignar(iniciar: true);

        $this->accion($id, 'advance')->assertJsonPath('data.current_phase', 2);
        $this->accion($id, 'advance')->assertJsonPath('data.current_phase', 3);
        $this->accion($id, 'advance')
            ->assertJsonPath('data.state', 'completed')
            ->assertJsonPath('data.is_final', true)
            ->assertJsonPath('data.allowed_actions', []);
    }

    #[Test]
    public function suspendido_no_tiene_agenda_y_al_reanudar_vuelve_a_activo(): void
    {
        $id = $this->asignar(iniciar: true);

        $this->accion($id, 'suspend', ['reason' => 'Hiperpotasemia: K 6,1 mEq/L'])
            ->assertOk()
            ->assertJsonPath('data.state', 'suspended')
            ->assertJsonPath('data.suspension_reason', 'Hiperpotasemia: K 6,1 mEq/L')
            ->assertJsonPath('data.today', []);

        $this->accion($id, 'resume')
            ->assertOk()
            ->assertJsonPath('data.state', 'active')
            ->assertJsonPath('data.current_phase', 1)
            ->assertJsonPath('data.suspension_reason', null);
    }

    #[Test]
    #[DataProvider('transicionesInvalidas')]
    public function rechaza_lo_que_el_estado_actual_no_admite(array $previas, string $accion, string $mensaje): void
    {
        $id = $this->asignar();

        foreach ($previas as [$paso, $body]) {
            $this->accion($id, $paso, $body)->assertOk();
        }

        $this->accion($id, $accion, ['reason' => 'Motivo de prueba'])
            ->assertStatus(409)
            ->assertJsonPath('message', $mensaje);
    }

    /** @return array<string, array{list<array{string, array}>, string, string}> */
    public static function transicionesInvalidas(): array
    {
        $suspender = ['suspend', ['reason' => 'Reacción adversa']];
        $cancelar = ['cancel', ['reason' => 'Decisión del paciente']];

        return [
            'avanzar sin iniciar' => [[], 'advance', 'No se puede avanzar de fase un tratamiento programado.'],
            'reanudar uno activo' => [[['start', []]], 'resume', 'No se puede reanudar un tratamiento activo.'],
            'avanzar uno suspendido' => [[['start', []], $suspender], 'advance', 'No se puede avanzar de fase un tratamiento suspendido.'],
            'iniciar uno cancelado' => [[$cancelar], 'start', 'No se puede iniciar un tratamiento cancelado.'],
            'cancelar uno cancelado' => [[$cancelar], 'cancel', 'No se puede cancelar un tratamiento cancelado.'],
        ];
    }

    #[Test]
    public function suspender_y_cancelar_exigen_motivo(): void
    {
        $id = $this->asignar(iniciar: true);

        $this->accion($id, 'suspend')->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->accion($id, 'cancel')->assertUnprocessable()->assertJsonValidationErrors('reason');
    }

    #[Test]
    public function cada_transicion_queda_en_la_bitacora_y_en_la_auditoria(): void
    {
        $id = $this->asignar(iniciar: true);
        $this->accion($id, 'suspend', ['reason' => 'Reacción adversa']);
        $this->accion($id, 'resume');

        $eventos = $this->getJson("/api/patient-treatments/{$id}")->json('data.events');

        $this->assertSame(
            [['prescribe', null, 'scheduled'], ['start', 'scheduled', 'active'], ['suspend', 'active', 'suspended'], ['resume', 'suspended', 'active']],
            array_map(fn ($e) => [$e['action'], $e['from'], $e['to']], $eventos),
        );

        $this->assertSame(3, AuditLog::where('action', 'like', 'hce.treatment.%')->count());
        $this->assertSame('Reacción adversa', AuditLog::where('action', 'hce.treatment.suspend')->sole()->metadata['reason']);
    }

    #[Test]
    public function solo_el_medico_prescribe_y_cambia_el_curso(): void
    {
        $id = $this->asignar();

        $this->actingAs(User::factory()->create(['role' => UserRole::Enfermero]));

        $this->accion($id, 'start')->assertForbidden();
        $this->postJson('/api/patient-treatments', ['patient_id' => $this->paciente->id, 'protocol' => 'dm2_inicial'])
            ->assertForbidden();

        // Ver sí puede: enfermería consulta la agenda del paciente.
        $this->getJson('/api/patient-treatments')->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('scheduled', PatientTreatment::find($id)->state);
    }

    #[Test]
    public function una_accion_inexistente_no_existe(): void
    {
        $this->accion($this->asignar(), 'teleport')->assertNotFound();
    }
}
