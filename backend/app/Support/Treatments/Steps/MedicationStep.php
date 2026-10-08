<?php

namespace App\Support\Treatments\Steps;

use App\Support\Treatments\Contracts\TreatmentComponent;

/**
 * LEAF: un medicamento del plan.
 *
 * Es la única hoja que aporta principio activo, y por eso la que alimenta la
 * verificación de interacciones del árbol completo.
 */
final class MedicationStep implements TreatmentComponent
{
    public function __construct(
        private readonly string $activeIngredient,
        private readonly string $dose,
        private readonly string $frequency,
        private readonly int $durationDays,
        private readonly ?string $notes = null,
    ) {}

    public function label(): string
    {
        return "{$this->activeIngredient} {$this->dose} · {$this->frequency}";
    }

    public function kind(): string
    {
        return 'medication';
    }

    /** Una hoja responde por sí misma: no tiene hijos que agregar. */
    public function durationDays(): int
    {
        return $this->durationDays;
    }

    public function medications(): array
    {
        return [$this->activeIngredient];
    }

    public function prescriptions(): array
    {
        return [array_filter([
            'active_ingredient' => $this->activeIngredient,
            'dose' => $this->dose,
            'frequency' => $this->frequency,
            'duration_days' => $this->durationDays,
            'notes' => $this->notes,
        ], fn ($valor) => $valor !== null)];
    }

    public function stepCount(): int
    {
        return 1;
    }

    public function toArray(): array
    {
        return array_filter([
            'kind' => $this->kind(),
            'label' => $this->label(),
            'active_ingredient' => $this->activeIngredient,
            'dose' => $this->dose,
            'frequency' => $this->frequency,
            'duration_days' => $this->durationDays,
            'step_count' => 1,
            'notes' => $this->notes,
        ], fn ($valor) => $valor !== null);
    }
}
