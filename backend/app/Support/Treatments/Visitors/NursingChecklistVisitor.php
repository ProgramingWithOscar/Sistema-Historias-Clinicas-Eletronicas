<?php

namespace App\Support\Treatments\Visitors;

use App\Support\Treatments\Steps\EducationStep;
use App\Support\Treatments\Steps\MedicationStep;
use App\Support\Treatments\Steps\ProcedureStep;

/**
 * CONCRETE VISITOR: lista de chequeo para enfermería, por fase.
 *
 * Enfermería no receta, así que de cada medicamento le interesa una sola cosa:
 * verificar que el paciente lo esté tomando. De los controles, que se hagan el
 * día que tocan; de la educación, que se imparta. Tres reglas distintas para
 * tres tipos de nodo, que es justo lo que el Visitor separa.
 */
final class NursingChecklistVisitor extends TreeWalkingVisitor
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $items = [];

    public function visitMedication(MedicationStep $step): mixed
    {
        return $this->add('medication', "Verificar adherencia a {$step->activeIngredient()} ({$step->dose()}, {$step->frequency()})");
    }

    public function visitProcedure(ProcedureStep $step): mixed
    {
        return $this->add('procedure', "{$step->label()} — día {$step->onDay()} de la fase");
    }

    public function visitEducation(EducationStep $step): mixed
    {
        return $this->add('education', "Educar al paciente: {$step->label()}");
    }

    public function result(): array
    {
        return [
            'phases' => array_map(
                fn (string $fase, array $items) => ['phase' => $fase, 'items' => $items],
                array_keys($this->items),
                array_values($this->items),
            ),
            'total' => array_sum(array_map('count', $this->items)),
        ];
    }

    private function add(string $kind, string $text): null
    {
        $this->items[$this->currentPhase()][] = ['kind' => $kind, 'text' => $text, 'done' => false];

        return null;
    }
}
