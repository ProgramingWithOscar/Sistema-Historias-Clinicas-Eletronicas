<?php

namespace App\Support\Treatments\States;

/**
 * CONCRETE STATE (final): el tratamiento se canceló antes de cumplirse.
 */
final class CancelledState extends BaseTreatmentState
{
    public function name(): string
    {
        return 'cancelled';
    }

    public function label(): string
    {
        return 'Cancelado';
    }
}
