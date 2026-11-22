<?php

namespace App\Support\Treatments\Steps;

use App\Support\Treatments\Contracts\TreatmentComponent;
use App\Support\Treatments\Visitors\TreatmentVisitor;

/**
 * LEAF: educación al paciente.
 *
 * Forma parte del plan de manejo y se consigna en la historia clínica, pero no
 * consume días de tratamiento ni aporta fármacos. Es la hoja que demuestra que
 * el compuesto no necesita saber nada de los tipos que contiene.
 */
final class EducationStep implements TreatmentComponent
{
    public function __construct(
        private readonly string $topic,
    ) {}

    public function label(): string
    {
        return $this->topic;
    }

    public function kind(): string
    {
        return 'education';
    }

    /** No alarga el tratamiento: se imparte dentro de la consulta. */
    public function durationDays(): int
    {
        return 0;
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
        return $visitor->visitEducation($this);
    }

    public function toArray(): array
    {
        return [
            'kind' => $this->kind(),
            'label' => $this->label(),
            'duration_days' => 0,
            'step_count' => 1,
        ];
    }
}
