<?php

namespace App\Support\Treatments\States;

use App\Models\PatientTreatment;
use App\Models\User;

/**
 * CONCRETE STATE: tratamiento en pausa (reacción adversa, hospitalización…).
 *
 * No se avanza de fase ni se completa estando suspendido: primero hay que
 * reanudarlo o cancelarlo. Y no tiene agenda: «hoy no le toca nada» es la
 * respuesta correcta para un paciente con el tratamiento suspendido.
 */
final class SuspendedState extends BaseTreatmentState
{
    public function name(): string
    {
        return 'suspended';
    }

    public function label(): string
    {
        return 'Suspendido';
    }

    public function resume(PatientTreatment $treatment, User $actor): void
    {
        // La fase se retoma desde cero: los días suspendidos no cuentan.
        $treatment->forceFill([
            'suspended_at' => null,
            'suspension_reason' => null,
            'phase_started_at' => now(),
        ]);

        $treatment->transitionTo(new ActiveState, 'resume', $actor);
    }

    public function cancel(PatientTreatment $treatment, User $actor, string $reason): void
    {
        $treatment->forceFill(['ended_at' => now()]);
        $treatment->transitionTo(new CancelledState, 'cancel', $actor, $reason);
    }
}
