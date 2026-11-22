<?php

namespace App\Support\Treatments\Iterators;

use App\Support\Treatments\Contracts\TreatmentGroup;

/**
 * CONCRETE ITERATOR: recorre todos los pasos del plan en orden clínico.
 *
 * Fase 1 con todos sus pasos, después la fase 2, y así; si una fase contiene
 * subfases, entra en ellas antes de seguir. Sólo entrega HOJAS —medicamentos,
 * controles, educación—: las fases son estructura, no algo que se le hace al
 * paciente.
 *
 * Lo importante es CÓMO lo hace: con una **pila explícita** en lugar de una
 * función recursiva. La recursión guarda el «por dónde iba» en la pila de
 * llamadas de PHP, y eso obliga a recorrer el árbol entero de una sentada. Con
 * la pila dentro del objeto, el recorrido se puede detener después de cualquier
 * paso y reanudar con `next()`, que es lo que exige un iterador. Es perezoso:
 * no calcula el paso siguiente hasta que se lo piden.
 */
final class DepthFirstIterator implements TreatmentIterator
{
    /** @var list<IteratorFrame> */
    private array $stack = [];

    private ?StepOccurrence $current = null;

    private int $position = 0;

    public function __construct(
        private readonly TreatmentGroup $root,
    ) {
        $this->rewind();
    }

    public function rewind(): void
    {
        $this->stack = [new IteratorFrame(
            children: $this->root->children(),
            index: 0,
            nextStart: 1,
            path: [],
            sequential: $this->root->runsInSequence(),
        )];
        $this->position = 0;
        $this->advance();
    }

    public function valid(): bool
    {
        return $this->current !== null;
    }

    public function current(): StepOccurrence
    {
        return $this->current;
    }

    public function key(): int
    {
        return $this->position;
    }

    public function next(): void
    {
        $this->position++;
        $this->advance();
    }

    public function collect(): array
    {
        return iterator_to_array($this, false);
    }

    /**
     * Avanza hasta la siguiente hoja.
     *
     * Si en la cima de la pila hay un grupo, se apila y se baja a él; si hay una
     * hoja, se entrega; si el grupo se agotó, se desapila y se sigue con el
     * hermano del padre.
     */
    private function advance(): void
    {
        while ($this->stack !== []) {
            $top = array_key_last($this->stack);
            $frame = $this->stack[$top];

            if ($frame->exhausted()) {
                array_pop($this->stack);

                continue;
            }

            $node = $frame->node();
            $start = $frame->nextStart;
            $this->stack[$top] = $frame->advancedPast($node);

            if ($node instanceof TreatmentGroup) {
                $this->stack[] = new IteratorFrame(
                    children: $node->children(),
                    index: 0,
                    nextStart: $start,
                    path: [...$frame->path, $node->label()],
                    sequential: $node->runsInSequence(),
                );

                continue;
            }

            $this->current = StepOccurrence::at($node, $frame->path, $start);

            return;
        }

        $this->current = null;
    }
}
