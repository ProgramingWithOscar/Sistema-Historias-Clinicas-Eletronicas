<?php

namespace App\Support\Orders\Commands;

use App\Models\ClinicalAlert;
use App\Support\Alerts\CareCoordinationMediator;
use App\Support\Records\UserRole;
use Illuminate\Support\Carbon;

/**
 * CONCRETE COMMAND: encargarle una tarea a enfermería.
 *
 * «Tomar potasio sérico», «glucometría antes de cada comida»… Es la orden que
 * más sentido tiene DIFERIR: el control de potasio va el día 10 de la fase 2,
 * no hoy. Con `execute_at` el invocador la encola y el contenedor `queue` la
 * ejecuta cuando toca.
 *
 * Receptor: el notificador del equipo (un colega del Mediator, semana 13).
 * Deshacer: la tarea se da por cerrada como anulada, sin borrarla.
 */
final class NursingTaskCommand extends BaseCommand
{
    public static function type(): string
    {
        return 'nursing_task';
    }

    public static function label(): string
    {
        return 'Tarea para enfermería';
    }

    public static function rules(): array
    {
        return ['task' => ['required', 'string', 'min:5', 'max:180']];
    }

    public function describe(): string
    {
        return "Enfermería: {$this->payload['task']}";
    }

    public function execute(): array
    {
        $alerta = app(CareCoordinationMediator::class)->careTeam()->raise(
            patientId: $this->patient->id,
            targetRole: UserRole::Enfermero,
            priority: 'alta',
            title: "Tarea ordenada: {$this->payload['task']}",
            source: 'orders',
            detail: ['ordered_by' => $this->orderer->name],
        );

        return ['alert_id' => $alerta->id];
    }

    public function undo(array $result, string $reason): void
    {
        $alerta = ClinicalAlert::findOrFail($result['alert_id']);

        $alerta->update([
            'acknowledged_by' => $this->orderer->id,
            'acknowledged_at' => Carbon::now(),
            'detail' => [...($alerta->detail ?? []), 'cancelled' => true, 'cancel_reason' => $reason],
        ]);
    }
}
