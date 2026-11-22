<?php

namespace App\Support\Treatments\States;

use App\Models\PatientTreatment;
use App\Models\User;
use App\Support\Treatments\Iterators\StepOccurrence;

/**
 * CONCRETE STATE: el paciente está en tratamiento.
 *
 * Es el estado con más comportamiento: avanza de fase (y si era la última,
 * pasa solo a Completado), se suspende con motivo, se completa o se cancela.
 * Y es el único con agenda: usa el Iterator de la semana 13 para decir qué
 * le toca hoy al paciente.
 */
final class ActiveState extends BaseTreatmentState
{
    public function name(): string
    {
        return 'active';
    }

    public function label(): string
    {
        return 'Activo';
    }

    public function advance(PatientTreatment $treatment, User $actor): void
    {
        // Avanzar desde la última fase es terminar: lo decide el estado, no el
        // controlador ni la interfaz.
        if ($treatment->current_phase >= $treatment->phaseCount()) {
            $this->complete($treatment, $actor);

            return;
        }

        $treatment->forceFill([
            'current_phase' => $treatment->current_phase + 1,
            'phase_started_at' => now(),
        ]);

        $treatment->transitionTo($this, 'advance', $actor);
    }

    public function suspend(PatientTreatment $treatment, User $actor, string $reason): void
    {
        $treatment->forceFill([
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ]);

        $treatment->transitionTo(new SuspendedState, 'suspend', $actor, $reason);
    }

    public function complete(PatientTreatment $treatment, User $actor): void
    {
        $treatment->forceFill(['ended_at' => now()]);
        $treatment->transitionTo(new CompletedState, 'complete', $actor);
    }

    public function cancel(PatientTreatment $treatment, User $actor, string $reason): void
    {
        $treatment->forceFill(['ended_at' => now()]);
        $treatment->transitionTo(new CancelledState, 'cancel', $actor, $reason);
    }

    /**
     * ITERATOR: los pasos de la fase actual que tocan hoy.
     *
     * El día se cuenta desde que empezó la fase actual, y se traslada al día
     * del protocolo sumando lo que duraron las fases anteriores.
     */
    public function today(PatientTreatment $treatment): array
    {
        $fase = $treatment->phase();

        if ($fase === null) {
            return [];
        }

        $diaEnFase = (int) $treatment->phase_started_at->startOfDay()->diffInDays(now()->startOfDay()) + 1;
        $pasos = [];

        foreach ($fase->steps(day: min($diaEnFase, max(1, $fase->durationDays()))) as $paso) {
            /** @var StepOccurrence $paso */
            $pasos[] = [...$paso->toArray(), 'day_in_phase' => $diaEnFase];
        }

        return $pasos;
    }
}
