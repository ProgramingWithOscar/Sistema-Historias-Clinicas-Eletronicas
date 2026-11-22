<?php

namespace App\Support\Treatments\Steps;

use App\Support\Treatments\Contracts\TreatmentComponent;
use App\Support\Treatments\Visitors\TreatmentVisitor;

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

    public function activeIngredient(): string
    {
        return $this->activeIngredient;
    }

    public function dose(): string
    {
        return $this->dose;
    }

    public function frequency(): string
    {
        return $this->frequency;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    /**
     * Tomas por día, leídas de la frecuencia («cada 8 horas» → 3).
     * Si la frecuencia no dice cada cuántas horas, se asume una toma diaria.
     */
    public function dosesPerDay(): int
    {
        if (preg_match('/cada\s+(\d+)\s*h/u', mb_strtolower($this->frequency), $m) && (int) $m[1] > 0) {
            return max(1, intdiv(24, (int) $m[1]));
        }

        return 1;
    }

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

    /** Doble despacho: el nodo se identifica ante el visitante. */
    public function accept(TreatmentVisitor $visitor): mixed
    {
        return $visitor->visitMedication($this);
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
