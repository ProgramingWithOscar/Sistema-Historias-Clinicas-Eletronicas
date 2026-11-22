<?php

namespace App\Support\Treatments\Iterators;

use InvalidArgumentException;

/**
 * CONCRETE ITERATOR: sólo un tipo de paso.
 *
 * «Dame los medicamentos del protocolo» para la farmacia, «dame los controles»
 * para la agenda, «dame la educación» para enfermería. Cada servicio recorre el
 * mismo árbol y ve sólo lo suyo.
 */
final class StepKindIterator extends FilteringIterator
{
    public const KINDS = ['medication', 'procedure', 'education'];

    public function __construct(
        TreatmentIterator $inner,
        private readonly string $kind,
    ) {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Tipo de paso desconocido: «{$kind}».");
        }

        parent::__construct($inner);
    }

    protected function accepts(StepOccurrence $occurrence): bool
    {
        return $occurrence->step->kind() === $this->kind;
    }
}
