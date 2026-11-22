<?php

namespace App\Support\Treatments\States;

/**
 * CONCRETE STATE (final): el tratamiento se cumplió.
 *
 * No sobreescribe ninguna acción, así que las rechaza todas. No hace falta
 * escribir «si está completado, no se puede…» en ningún sitio.
 */
final class CompletedState extends BaseTreatmentState
{
    public function name(): string
    {
        return 'completed';
    }

    public function label(): string
    {
        return 'Completado';
    }
}
