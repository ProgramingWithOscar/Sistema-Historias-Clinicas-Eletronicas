<?php

namespace App\Support\Treatments\States;

use App\Models\PatientTreatment;
use App\Models\User;

/**
 * Base de los estados: por defecto, TODO se rechaza.
 *
 * Cada estado concreto sobreescribe sólo las acciones que admite. Así la regla
 * «en este estado no se puede hacer esto» no se escribe nunca: es lo que pasa
 * si el estado no dice lo contrario. Y `allowedActions()` se deduce sola de qué
 * métodos sobreescribió cada clase, de modo que no puede desincronizarse.
 */
abstract class BaseTreatmentState implements TreatmentState
{
    private const ACTIONS = ['start', 'advance', 'suspend', 'resume', 'complete', 'cancel'];

    public function isFinal(): bool
    {
        return $this->allowedActions() === [];
    }

    public function allowedActions(): array
    {
        $reflexion = new \ReflectionClass($this);

        return array_values(array_filter(
            self::ACTIONS,
            fn (string $accion) => $reflexion->getMethod($accion)->getDeclaringClass()->getName() !== self::class,
        ));
    }

    public function start(PatientTreatment $treatment, User $actor): void
    {
        throw new InvalidTransitionException('start', $this);
    }

    public function advance(PatientTreatment $treatment, User $actor): void
    {
        throw new InvalidTransitionException('advance', $this);
    }

    public function suspend(PatientTreatment $treatment, User $actor, string $reason): void
    {
        throw new InvalidTransitionException('suspend', $this);
    }

    public function resume(PatientTreatment $treatment, User $actor): void
    {
        throw new InvalidTransitionException('resume', $this);
    }

    public function complete(PatientTreatment $treatment, User $actor): void
    {
        throw new InvalidTransitionException('complete', $this);
    }

    public function cancel(PatientTreatment $treatment, User $actor, string $reason): void
    {
        throw new InvalidTransitionException('cancel', $this);
    }

    public function today(PatientTreatment $treatment): array
    {
        return [];
    }
}
