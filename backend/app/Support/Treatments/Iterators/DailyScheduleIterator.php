<?php

namespace App\Support\Treatments\Iterators;

use InvalidArgumentException;

/**
 * CONCRETE ITERATOR: lo que le toca al paciente un día concreto.
 *
 * Responde a «¿qué debe estar haciendo el paciente el día 15?»: los
 * medicamentos en curso ese día y los controles programados para él. Es la
 * pregunta que hace enfermería al llamar al paciente, y no se puede contestar
 * mirando un paso suelto, porque el día en que cae depende de la fase que lo
 * contiene y de cuánto duraron las fases anteriores.
 */
final class DailyScheduleIterator extends FilteringIterator
{
    public function __construct(
        TreatmentIterator $inner,
        private readonly int $day,
    ) {
        if ($day < 1) {
            throw new InvalidArgumentException('El día del tratamiento empieza en 1.');
        }

        parent::__construct($inner);
    }

    protected function accepts(StepOccurrence $occurrence): bool
    {
        return $occurrence->isActiveOn($this->day);
    }
}
