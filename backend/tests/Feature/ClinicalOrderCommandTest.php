<?php

namespace Tests\Feature;

use App\Jobs\ExecuteClinicalOrder;
use App\Models\AuditLog;
use App\Models\ClinicalAlert;
use App\Models\ClinicalOrder;
use App\Models\PatientTreatment;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Orders\ClinicalCommand;
use App\Support\Orders\ClinicalOrderBook;
use App\Support\Orders\Commands\NursingTaskCommand;
use App\Support\Orders\Commands\StartTreatmentCommand;
use App\Support\Orders\Commands\SuspendTreatmentCommand;
use App\Support\Records\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClinicalOrderCommandTest extends TestCase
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

    private function ordenar(string $tipo, array $payload, array $extra = []): TestResponse
    {
        return $this->postJson('/api/clinical-orders', [
            'type' => $tipo,
            'patient_id' => $this->paciente->id,
            'payload' => $payload,
            ...$extra,
        ]);
    }

    private function anular(int $id, string $motivo = 'Orden dada por error'): TestResponse
    {
        return $this->postJson("/api/clinical-orders/{$id}/undo", ['reason' => $motivo]);
    }

    // ── Estructura del patrón ──────────────────────────────────────────────

    #[Test]
    public function todas_las_ordenes_son_comandos_con_ejecutar_y_deshacer(): void
    {
        foreach ([StartTreatmentCommand::class, SuspendTreatmentCommand::class, NursingTaskCommand::class] as $clase) {
            $this->assertTrue(is_subclass_of($clase, ClinicalCommand::class));
            $this->assertTrue(method_exists($clase, 'execute'));
            $this->assertTrue(method_exists($clase, 'undo'));
        }
    }

    #[Test]
    public function el_invocador_y_el_controlador_no_conocen_ningun_comando_concreto(): void
    {
        foreach (['Support/Orders/ClinicalOrderBook.php', 'Http/Controllers/Api/ClinicalOrderController.php'] as $archivo) {
            $codigo = file_get_contents(app_path($archivo));

            foreach (['StartTreatmentCommand', 'SuspendTreatmentCommand', 'NursingTaskCommand', 'PatientTreatment'] as $nombre) {
                $this->assertStringNotContainsString($nombre, $codigo, "{$archivo} conoce {$nombre}");
            }
        }
    }

    // ── Ejecutar ────────────────────────────────────────────────────────────

    #[Test]
    public function una_orden_inmediata_se_ejecuta_sobre_su_receptor(): void
    {
        $orden = $this->ordenar('start_treatment', ['protocol' => 'hta_resistente'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'executed')
            ->assertJsonPath('data.description', 'Iniciar «Hipertensión arterial resistente»')
            ->assertJsonPath('data.can_undo', true)
            ->json('data');

        $tratamiento = PatientTreatment::sole();
        $this->assertSame('active', $tratamiento->state);
        $this->assertSame($tratamiento->id, $orden['result']['treatment_id']);
    }

    #[Test]
    public function una_tarea_de_enfermeria_llega_a_la_bandeja_de_enfermeria(): void
    {
        $this->ordenar('nursing_task', ['task' => 'Tomar potasio sérico y creatinina'])->assertCreated();

        $alerta = ClinicalAlert::sole();
        $this->assertSame(UserRole::Enfermero, $alerta->target_role);
        $this->assertSame('orders', $alerta->source);
    }

    #[Test]
    public function cada_comando_valida_sus_propios_parametros(): void
    {
        $this->ordenar('start_treatment', ['protocol' => 'inventado'])->assertUnprocessable()->assertJsonValidationErrors('protocol');
        $this->ordenar('nursing_task', [])->assertUnprocessable()->assertJsonValidationErrors('task');
        $this->ordenar('teletransportar', ['x' => 1])->assertUnprocessable()->assertJsonValidationErrors('type');
    }

    // ── Deshacer ────────────────────────────────────────────────────────────

    #[Test]
    public function anular_iniciar_tratamiento_lo_cancela_sin_borrarlo(): void
    {
        $id = $this->ordenar('start_treatment', ['protocol' => 'dm2_inicial'])->json('data.id');

        $this->anular($id, 'Se eligió el protocolo equivocado')
            ->assertOk()
            ->assertJsonPath('data.status', 'undone')
            ->assertJsonPath('data.undo_reason', 'Se eligió el protocolo equivocado')
            ->assertJsonPath('data.can_undo', false);

        $tratamiento = PatientTreatment::sole();
        $this->assertSame('cancelled', $tratamiento->state);
        $this->assertStringContainsString('Orden anulada', $tratamiento->events()->reorder('id', 'desc')->first()->reason);
    }

    #[Test]
    public function anular_una_suspension_reanuda_el_tratamiento(): void
    {
        $tratamiento = $this->ordenar('start_treatment', ['protocol' => 'hta_resistente'])->json('data.result.treatment_id');

        $suspension = $this->ordenar('suspend_treatment', ['treatment_id' => $tratamiento, 'reason' => 'Potasio 6,1 mEq/L'])
            ->assertJsonPath('data.status', 'executed')
            ->json('data.id');
        $this->assertSame('suspended', PatientTreatment::find($tratamiento)->state);

        $this->anular($suspension, 'El potasio era de otro paciente')->assertOk();

        $this->assertSame('active', PatientTreatment::find($tratamiento)->state);
    }

    #[Test]
    public function deshacer_respeta_las_reglas_del_receptor(): void
    {
        // El comando no se salta el State: si el tratamiento ya se canceló,
        // reanudarlo no es posible y la anulación se rechaza.
        $tratamiento = $this->ordenar('start_treatment', ['protocol' => 'hta_resistente'])->json('data.result.treatment_id');
        $suspension = $this->ordenar('suspend_treatment', ['treatment_id' => $tratamiento, 'reason' => 'Reacción adversa'])->json('data.id');

        PatientTreatment::find($tratamiento)->cancel($this->medico, 'Decisión del paciente');

        $this->anular($suspension)->assertStatus(409);
        $this->assertSame('executed', ClinicalOrder::find($suspension)->status);
    }

    #[Test]
    public function anular_una_tarea_la_cierra_como_anulada(): void
    {
        $id = $this->ordenar('nursing_task', ['task' => 'Glucometría antes de cada comida'])->json('data.id');

        $this->anular($id)->assertOk();

        $alerta = ClinicalAlert::sole();
        $this->assertNotNull($alerta->acknowledged_at);
        $this->assertTrue($alerta->detail['cancelled']);
    }

    #[Test]
    public function pasada_la_ventana_ya_no_se_anula(): void
    {
        $id = $this->ordenar('nursing_task', ['task' => 'Control de peso semanal'])->json('data.id');

        $this->travel(ClinicalOrderBook::UNDO_WINDOW_HOURS + 1)->hours();

        $this->anular($id)
            ->assertStatus(409)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'decisión clínica nueva'));
    }

    #[Test]
    public function una_orden_anulada_no_se_anula_dos_veces(): void
    {
        $id = $this->ordenar('nursing_task', ['task' => 'Control de peso semanal'])->json('data.id');

        $this->anular($id)->assertOk();
        $this->anular($id)->assertStatus(409);
    }

    // ── Diferir: la cola ────────────────────────────────────────────────────

    #[Test]
    public function una_orden_diferida_se_encola_y_no_se_ejecuta_todavia(): void
    {
        Queue::fake();

        $id = $this->ordenar('nursing_task', ['task' => 'Tomar potasio sérico'], ['execute_at' => now()->addDays(10)->toIso8601String()])
            ->assertCreated()
            ->assertJsonPath('data.status', 'scheduled')
            ->json('data.id');

        Queue::assertPushed(ExecuteClinicalOrder::class, fn ($job) => $job->orderId === $id);
        $this->assertSame(0, ClinicalAlert::count());

        // Llega el día: la cola ejecuta el job y el comando se reconstruye
        // desde la base de datos.
        (new ExecuteClinicalOrder($id))->handle(app(ClinicalOrderBook::class));

        $this->assertSame('executed', ClinicalOrder::find($id)->status);
        $this->assertSame(1, ClinicalAlert::count());
    }

    #[Test]
    public function una_orden_diferida_se_puede_cancelar_antes_de_que_ocurra(): void
    {
        Queue::fake();

        $id = $this->ordenar('nursing_task', ['task' => 'Tomar potasio sérico'], ['execute_at' => now()->addDays(10)->toIso8601String()])->json('data.id');

        $this->anular($id, 'Ya no hace falta')->assertOk()->assertJsonPath('data.status', 'cancelled');

        // Aunque el job llegue a ejecutarse, la orden cancelada no hace nada.
        (new ExecuteClinicalOrder($id))->handle(app(ClinicalOrderBook::class));

        $this->assertSame('cancelled', ClinicalOrder::find($id)->status);
        $this->assertSame(0, ClinicalAlert::count());
    }

    #[Test]
    public function una_orden_que_falla_queda_registrada_con_el_error(): void
    {
        // Suspender un tratamiento que todavía no ha empezado: el State lo rechaza.
        $tratamiento = PatientTreatment::create([
            'patient_id' => $this->paciente->id,
            'protocol_key' => 'hta_resistente',
            'prescribed_by' => $this->medico->id,
        ]);

        $this->ordenar('suspend_treatment', ['treatment_id' => $tratamiento->id, 'reason' => 'Reacción adversa'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'No se puede suspender un tratamiento programado.');
    }

    // ── Trazabilidad y permisos ─────────────────────────────────────────────

    #[Test]
    public function ejecutar_y_anular_quedan_auditados(): void
    {
        $id = $this->ordenar('nursing_task', ['task' => 'Control de peso semanal'])->json('data.id');
        $this->anular($id, 'Duplicada');

        $this->assertTrue(AuditLog::where('action', 'hce.order.executed')->exists());
        $this->assertSame('Duplicada', AuditLog::where('action', 'hce.order.undone')->sole()->metadata['reason']);
    }

    #[Test]
    public function solo_el_medico_da_y_anula_ordenes(): void
    {
        $id = $this->ordenar('nursing_task', ['task' => 'Control de peso semanal'])->json('data.id');

        $this->actingAs(User::factory()->create(['role' => UserRole::Enfermero]));

        $this->ordenar('nursing_task', ['task' => 'Otra tarea'])->assertForbidden();
        $this->anular($id)->assertForbidden();
        $this->getJson('/api/clinical-orders')->assertOk()->assertJsonCount(1, 'data');
    }
}
