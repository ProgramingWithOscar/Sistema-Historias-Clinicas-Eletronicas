<?php

namespace App\Support\Treatments\Visitors;

use App\Support\Treatments\Steps\EducationStep;
use App\Support\Treatments\Steps\MedicationStep;
use App\Support\Treatments\Steps\ProcedureStep;
use App\Support\Treatments\TreatmentPhase;
use App\Support\Treatments\TreatmentProtocol;

/**
 * VISITOR del patrón Visitor (GoF).
 *
 * Un método por cada tipo de nodo del árbol del protocolo. Cada operación nueva
 * sobre el árbol —costo, exportación FHIR, checklist de enfermería— es una
 * clase que implementa esta interfaz, y las cinco clases del árbol no se
 * vuelven a tocar.
 *
 * Es el lado opuesto del Composite: allí añadir una operación obligaba a
 * escribir un método en cada nodo (`medications()`, `prescriptions()`,
 * `stepCount()`…); aquí añadir una operación es añadir UNA clase.
 */
interface TreatmentVisitor
{
    public function visitProtocol(TreatmentProtocol $protocol): mixed;

    public function visitPhase(TreatmentPhase $phase): mixed;

    public function visitMedication(MedicationStep $step): mixed;

    public function visitProcedure(ProcedureStep $step): mixed;

    public function visitEducation(EducationStep $step): mixed;
}
