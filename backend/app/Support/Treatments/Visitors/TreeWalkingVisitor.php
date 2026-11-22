<?php

namespace App\Support\Treatments\Visitors;

use App\Support\Treatments\Contracts\TreatmentComponent;
use App\Support\Treatments\Steps\EducationStep;
use App\Support\Treatments\Steps\MedicationStep;
use App\Support\Treatments\Steps\ProcedureStep;
use App\Support\Treatments\TreatmentPhase;
use App\Support\Treatments\TreatmentProtocol;

/**
 * Base de los visitantes que recorren el árbol completo.
 *
 * Resuelve lo que todos necesitan: entrar en cada fase, visitar a sus hijos y
 * saber en qué fase se está (`currentPhase()`). Las hojas no hacen nada por
 * defecto: cada visitante concreto sobreescribe sólo las que le interesan. El
 * checklist de enfermería, por ejemplo, apenas mira los medicamentos.
 *
 * Al terminar, `result()` entrega lo que el visitante acumuló.
 */
abstract class TreeWalkingVisitor implements TreatmentVisitor
{
    /** @var list<string> */
    private array $phases = [];

    /** @return array<string, mixed> */
    abstract public function result(): array;

    /** Atajo: visita el árbol completo y devuelve el resultado. */
    public function visit(TreatmentComponent $root): array
    {
        $root->accept($this);

        return $this->result();
    }

    public function visitProtocol(TreatmentProtocol $protocol): mixed
    {
        $this->visitChildren($protocol->children());

        return null;
    }

    public function visitPhase(TreatmentPhase $phase): mixed
    {
        $this->phases[] = $phase->label();
        $this->visitChildren($phase->children());
        array_pop($this->phases);

        return null;
    }

    public function visitMedication(MedicationStep $step): mixed
    {
        return null;
    }

    public function visitProcedure(ProcedureStep $step): mixed
    {
        return null;
    }

    public function visitEducation(EducationStep $step): mixed
    {
        return null;
    }

    /** Fase en la que está el recorrido, con sus antecesoras: «Fase 1 › Subfase A». */
    protected function currentPhase(): string
    {
        return $this->phases === [] ? 'Sin fase' : implode(' › ', $this->phases);
    }

    /** @param  list<TreatmentComponent>  $children */
    private function visitChildren(array $children): void
    {
        foreach ($children as $child) {
            $child->accept($this);   // doble despacho: el hijo decide qué visit* se llama
        }
    }
}
