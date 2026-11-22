<?php

namespace App\Support\Treatments\Contracts;

use App\Support\Treatments\Iterators\StepOccurrence;
use App\Support\Treatments\Iterators\TreatmentIterator;
use IteratorAggregate;

/**
 * AGGREGATE del patrón Iterator (GoF).
 *
 * Lo implementan los dos compuestos del árbol —el protocolo y la fase—, que
 * son los únicos nodos con algo que recorrer. Al extender `IteratorAggregate`,
 * cualquiera de ellos se puede usar directamente en un `foreach`:
 *
 *     foreach ($protocolo as $paso) { … }
 *
 * y quien lo recorre nunca ve fases dentro de fases ni escribe una recursión.
 *
 * @extends IteratorAggregate<int, StepOccurrence>
 */
interface TreatmentGroup extends IteratorAggregate, TreatmentComponent
{
    /** @return list<TreatmentComponent> */
    public function children(): array;

    /**
     * ¿Los hijos se ejecutan uno tras otro (true) o a la vez (false)?
     *
     * Es conocimiento del compuesto, no de quien lo recorre: el protocolo
     * encadena sus fases; la fase corre sus pasos en paralelo. El iterador lo
     * pregunta para saber en qué día del tratamiento cae cada paso.
     */
    public function runsInSequence(): bool;

    /**
     * FACTORY METHOD del iterador: el recorrido por defecto, en orden clínico.
     */
    public function getIterator(): TreatmentIterator;
}
