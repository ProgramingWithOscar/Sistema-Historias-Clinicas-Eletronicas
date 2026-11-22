<?php

namespace App\Support\Treatments\Iterators;

/**
 * Base de los iteradores que **filtran** otro recorrido.
 *
 * No recorre el árbol: envuelve un iterador cualquiera y se salta lo que no
 * cumpla su criterio. Por eso los filtros se pueden encadenar —«sólo
 * medicamentos» dentro de «lo que toca el día 15»— sin que ninguno sepa nada
 * del otro ni de fases y pasos.
 */
abstract class FilteringIterator implements TreatmentIterator
{
    public function __construct(
        private readonly TreatmentIterator $inner,
    ) {}

    abstract protected function accepts(StepOccurrence $occurrence): bool;

    public function rewind(): void
    {
        $this->inner->rewind();
        $this->skipRejected();
    }

    public function valid(): bool
    {
        return $this->inner->valid();
    }

    public function current(): StepOccurrence
    {
        return $this->inner->current();
    }

    public function key(): int
    {
        return $this->inner->key();
    }

    public function next(): void
    {
        $this->inner->next();
        $this->skipRejected();
    }

    public function collect(): array
    {
        return iterator_to_array($this, false);
    }

    private function skipRejected(): void
    {
        while ($this->inner->valid() && ! $this->accepts($this->inner->current())) {
            $this->inner->next();
        }
    }
}
