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
 * COMPOSITE RAÍZ: el protocolo de tratamiento completo.
 *
 * Es también un `TreatmentComponent`, y eso no es un detalle: significa que un
 * protocolo puede colgarse dentro de una fase de otro protocolo —un plan de
 * anticoagulación insertado en el manejo de una arritmia— sin que nada más
 * cambie.
 *
 * Agrega distinto que `TreatmentPhase`: sus fases se ejecutan **en secuencia**
 * —primero inducir, después ajustar, después mantener—, así que la duración
 * total es la suma. Dos compuestos con la misma interfaz y reglas de agregación
 * opuestas: eso es lo que el patrón permite y lo que un `if` en el cliente
 * nunca sostendría.
 */
final class TreatmentProtocol implements TreatmentGroup
{
    /** @var list<TreatmentComponent> */
    private array $children = [];

    public function __construct(
        private readonly string $key,
        private readonly string $name,
        private readonly string $indication,
        private readonly ?string $evidence = null,
    ) {}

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

    /** Las fases del protocolo van una después de otra. */
    public function runsInSequence(): bool
    {
        return true;
    }

    /**
     * AGGREGATE (Iterator): el recorrido por defecto, en orden clínico.
     *
     * Permite `foreach ($protocolo as $paso)` sin saber cuántos niveles tiene el árbol.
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

    public function indication(): string
    {
        return $this->indication;
    }

    public function evidence(): ?string
    {
        return $this->evidence;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return $this->name;
    }

    public function kind(): string
    {
        return 'protocol';
    }

    /** Agregación por SUMA: las fases van una después de otra. */
    public function durationDays(): int
    {
        return array_sum(array_map(
            fn (TreatmentComponent $hijo) => $hijo->durationDays(),
            $this->children,
        ));
    }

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

    /**
     * Primera fase del protocolo: la que se prescribe en esta consulta.
     *
     * Un protocolo de 180 días no se receta entero de una vez. Saber cuál es el
     * tramo que arranca hoy es conocimiento del protocolo, no de quien lo
     * aplica, y por eso vive aquí.
     */
    public function initialPhase(): ?TreatmentComponent
    {
        return $this->children[0] ?? null;
    }

    /** Ficha corta para el catálogo, sin desplegar el árbol. */
    public function summary(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'indication' => $this->indication,
            'duration_days' => $this->durationDays(),
            'step_count' => $this->stepCount(),
            'phase_count' => count($this->children),
            'medications' => $this->medications(),
        ];
    }

    /** Doble despacho: el nodo se identifica ante el visitante. */
    public function accept(TreatmentVisitor $visitor): mixed
    {
        return $visitor->visitProtocol($this);
    }

    public function toArray(): array
    {
        return array_filter([
            'kind' => $this->kind(),
            'key' => $this->key,
            'label' => $this->label(),
            'indication' => $this->indication,
            'evidence' => $this->evidence,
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
