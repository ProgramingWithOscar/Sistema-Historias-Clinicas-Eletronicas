<?php

namespace App\Support\Treatments\Steps;

use App\Support\Treatments\Contracts\TreatmentComponent;
use App\Support\Treatments\Visitors\TreatmentVisitor;

/**
 * LEAF: un control, un procedimiento o un laboratorio.
 *
 * No aporta medicamentos, así que su `medications()` devuelve vacío. Eso es
 * parte de lo que hace funcionar el patrón: el compuesto no pregunta «¿eres un
 * medicamento?», simplemente recolecta lo que cada hijo diga tener.
 */
final class ProcedureStep implements TreatmentComponent
{
    public function __construct(
        private readonly string $description,
        /** Día del tratamiento en que se realiza, contado desde el inicio de la fase. */
        private readonly int $onDay = 1,
    ) {}

    public function onDay(): int
    {
        return $this->onDay;
    }

    public function label(): string
    {
        return $this->description;
    }

    public function kind(): string
    {
        return 'procedure';
    }

    /**
     * Un control es puntual: ocupa hasta el día en que se realiza, no más.
     * Así una fase cuyo único control es al día 15 dura 15 días.
     */
    public function durationDays(): int
    {
        return max(1, $this->onDay);
    }

    public function medications(): array
    {
        return [];
    }

    public function prescriptions(): array
    {
        return [];
    }

    public function stepCount(): int
    {
        return 1;
    }

    /** Doble despacho: el nodo se identifica ante el visitante. */
    public function accept(TreatmentVisitor $visitor): mixed
    {
        return $visitor->visitProcedure($this);
    }

    public function toArray(): array
    {
        return [
            'kind' => $this->kind(),
            'label' => $this->label(),
            'on_day' => $this->onDay,
            'duration_days' => $this->durationDays(),
            'step_count' => 1,
        ];
    }
}
