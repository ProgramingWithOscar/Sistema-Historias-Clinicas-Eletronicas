<?php

namespace App\Support\Treatments\Iterators;

use Iterator;

/**
 * ITERATOR del patrón Iterator (GoF).
 *
 * Es el contrato común de todos los recorridos del plan de tratamiento. Extiende
 * el `Iterator` nativo de PHP, que ya trae las cinco operaciones del patrón
 * (`rewind`, `valid`, `current`, `key`, `next`), y fija el tipo de lo que se
 * entrega: siempre un `StepOccurrence`, nunca un nodo del árbol pelado.
 *
 * Así el cliente puede recibir CUALQUIER recorrido —en profundidad, sólo los
 * medicamentos, sólo lo que toca el día 15— y tratarlo igual.
 *
 * @extends Iterator<int, StepOccurrence>
 */
interface TreatmentIterator extends Iterator
{
    public function current(): StepOccurrence;

    public function key(): int;

    /**
     * Agota el recorrido y devuelve la lista de lo recorrido.
     *
     * @return list<StepOccurrence>
     */
    public function collect(): array;
}
