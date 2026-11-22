<?php

namespace App\Support\Treatments;

use App\Support\Treatments\Contracts\TreatmentComponent;
use App\Support\Treatments\Contracts\TreatmentGroup;
use App\Support\Treatments\Iterators\DailyScheduleIterator;
use App\Support\Treatments\Iterators\DepthFirstIterator;
use App\Support\Treatments\Iterators\StepKindIterator;
use App\Support\Treatments\Iterators\TreatmentIterator;
use App\Support\Treatments\Visitors\TreatmentVisitor;

/**
 * COMPOSITE: una fase del tratamiento.
 *
 * Contiene pasos —y puede contener otras fases, que es lo que hace del plan un
 * árbol de profundidad arbitraria—. No sabe ni le importa qué tipo de hijos
 * tiene: les pregunta a todos lo mismo a través de `TreatmentComponent`.
 *
 * Sus hijos ocurren **en paralelo**: el paciente toma dos fármacos a la vez y se
 * controla a mitad de camino. Por eso la fase dura lo que dure su hijo más
 * largo, no la suma de todos.
 */
final class TreatmentPhase implements TreatmentGroup
{
    /** @var list<TreatmentComponent> */
    private array $children = [];

    public function __construct(
        private readonly string $name,
        private readonly ?string $goal = null,
    ) {}

    /**
     * Gestión de hijos: vive sólo en el compuesto, no en la interfaz común.
     *
     * Acepta cualquier `TreatmentComponent`, así que un paso y una subfase
     * entran por la misma puerta. Ésa es la recursión del patrón.
     */
    public function add(TreatmentComponent ...$components): self
    {
        foreach ($components as $component) {
            $this->children[] = $component;
        }

        return $this;
    }

    /** @return list<TreatmentComponent> */
    public function children(): array
    {
        return $this->children;
    }

    /** Los pasos de una fase corren a la vez. */
    public function runsInSequence(): bool
    {
        return false;
    }

    /**
     * AGGREGATE (Iterator): el recorrido por defecto, en orden clínico.
     *
     * Permite `foreach ($fase as $paso)` sin saber cuántos niveles tiene el árbol.
     */
    public function getIterator(): TreatmentIterator
    {
        return new DepthFirstIterator($this);
    }

    /**
     * Recorrido a la medida: los filtros se apilan sobre el recorrido base.
     *
     * Quien llama elige QUÉ quiere ver; cómo se recorre el árbol sigue siendo
     * asunto del iterador.
     */
    public function steps(?string $kind = null, ?int $day = null): TreatmentIterator
    {
        $iterador = $this->getIterator();

        if ($kind !== null) {
            $iterador = new StepKindIterator($iterador, $kind);
        }

        if ($day !== null) {
            $iterador = new DailyScheduleIterator($iterador, $day);
        }

        return $iterador;
    }

    public function goal(): ?string
    {
        return $this->goal;
    }

    public function label(): string
    {
        return $this->name;
    }

    public function kind(): string
    {
        return 'phase';
    }

    /** Agregación por MÁXIMO: los hijos de una fase corren a la vez. */
    public function durationDays(): int
    {
        $duraciones = array_map(
            fn (TreatmentComponent $hijo) => $hijo->durationDays(),
            $this->children,
        );

        return $duraciones === [] ? 0 : max($duraciones);
    }

    /**
     * Recolecta los principios activos de toda la descendencia.
     *
     * La hoja devuelve el suyo, la subfase devuelve los de su propio subárbol:
     * la recursión se resuelve sola porque ambos responden al mismo método.
     */
    public function medications(): array
    {
        $principios = [];

        foreach ($this->children as $hijo) {
            $principios = [...$principios, ...$hijo->medications()];
        }

        return array_values(array_unique($principios));
    }

    public function prescriptions(): array
    {
        $pautas = [];

        foreach ($this->children as $hijo) {
            $pautas = [...$pautas, ...$hijo->prescriptions()];
        }

        return $pautas;
    }

    public function stepCount(): int
    {
        return array_sum(array_map(
            fn (TreatmentComponent $hijo) => $hijo->stepCount(),
            $this->children,
        ));
    }

    /** Doble despacho: el nodo se identifica ante el visitante. */
    public function accept(TreatmentVisitor $visitor): mixed
    {
        return $visitor->visitPhase($this);
    }

    public function toArray(): array
    {
        return array_filter([
            'kind' => $this->kind(),
            'label' => $this->label(),
            'goal' => $this->goal,
            'duration_days' => $this->durationDays(),
            'step_count' => $this->stepCount(),
            'medications' => $this->medications(),
            'children' => array_map(
                fn (TreatmentComponent $hijo) => $hijo->toArray(),
                $this->children,
            ),
        ], fn ($valor) => $valor !== null);
    }
}
