<?php

namespace App\Support\Treatments\Iterators;

use App\Support\Treatments\Contracts\TreatmentComponent;

/**
 * Una entrada de la pila del iterador en profundidad: «en qué grupo voy, por
 * qué hijo voy y en qué día arranca el siguiente».
 *
 * Es el ESTADO DEL RECORRIDO, y vive en el iterador, no en el árbol. Por eso
 * dos iteradores pueden recorrer el mismo protocolo a la vez sin estorbarse.
 *
 * @internal Sólo lo usa `DepthFirstIterator`.
 */
final class IteratorFrame
{
    /**
     * @param  list<TreatmentComponent>  $children
     * @param  list<string>  $path
     */
    public function __construct(
        public readonly array $children,
        public readonly int $index,
        public readonly int $nextStart,
        public readonly array $path,
        public readonly bool $sequential,
    ) {}

    public function exhausted(): bool
    {
        return $this->index >= count($this->children);
    }

    public function node(): TreatmentComponent
    {
        return $this->children[$this->index];
    }

    /**
     * El mismo marco, una posición más adelante.
     *
     * Si el grupo es secuencial, el siguiente hijo arranca cuando termina el
     * actual; si es paralelo, arrancan todos el mismo día.
     */
    public function advancedPast(TreatmentComponent $node): self
    {
        return new self(
            children: $this->children,
            index: $this->index + 1,
            nextStart: $this->sequential ? $this->nextStart + $node->durationDays() : $this->nextStart,
            path: $this->path,
            sequential: $this->sequential,
        );
    }
}
