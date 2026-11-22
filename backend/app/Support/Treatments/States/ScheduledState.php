<?php

namespace App\Support\Treatments\States;

use App\Models\PatientTreatment;
use App\Models\User;

/**
 * CONCRETE STATE: prescrito, todavía sin empezar.
 *
 * Sólo admite empezar o cancelar. No hay fase que avanzar ni nada que
 * suspender: el paciente aún no ha tomado nada.
 */
final class ScheduledState extends BaseTreatmentState
{
    public function name(): string
    {
        return 'scheduled';
    }

    public function label(): string
    {
        return 'Programado';
    }

    public function start(PatientTreatment $treatment, User $actor): void
    {
        $treatment->forceFill([
            'started_at' => now(),
            'phase_started_at' => now(),
            'current_phase' => 1,
        ]);

        $treatment->transitionTo(new ActiveState, 'start', $actor);
    }

    public function cancel(PatientTreatment $treatment, User $actor, string $reason): void
    {
        $treatment->forceFill(['ended_at' => now()]);
        $treatment->transitionTo(new CancelledState, 'cancel', $actor, $reason);
    }
}
