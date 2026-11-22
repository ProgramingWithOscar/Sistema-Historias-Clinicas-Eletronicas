# Patrón Visitor en el código

## ¿Dónde se usa?

En los **reportes del protocolo de tratamiento** (`backend/app/Support/Treatments/Visitors`).

| Rol GoF | Archivo |
|---|---|
| **Visitor** | `Visitors/TreatmentVisitor.php` |
| Base que recorre el árbol | `Visitors/TreeWalkingVisitor.php` |
| **ConcreteVisitor** | `CostEstimateVisitor.php`, `FhirCarePlanVisitor.php`, `NursingChecklistVisitor.php` |
| **Element** | `Contracts/TreatmentComponent.php` (`accept`) |
| **ConcreteElement** | `TreatmentProtocol.php`, `TreatmentPhase.php`, `Steps/MedicationStep.php`, `ProcedureStep.php`, `EducationStep.php` |
| Selección del reporte | `Visitors/TreatmentReportResolver.php` |
| Quién lo usa | `backend/app/Http/Controllers/Api/TreatmentProtocolController.php` (`report`) |
| Vista | `frontend/src/components/views/ProtocolsView.vue` (tarjeta «Reportes del protocolo») |
| Pruebas del patrón | `tests/Unit/TreatmentVisitorTest.php`, `tests/Feature/TreatmentStepsTest.php` |

## ¿Por qué Visitor en este proyecto?

El árbol del protocolo (Composite, semana 8) tiene cinco clases: protocolo,
fase, medicamento, control y educación. Cada operación sobre el árbol se
escribió como un método **en las cinco clases**: `medications()`,
`prescriptions()`, `stepCount()`, `durationDays()` y `toArray()`.

Esta semana aparecieron tres operaciones nuevas:

- el **costo estimado** del tratamiento para la EPS,
- el **CarePlan FHIR** para enviar el plan a otra institución,
- la **lista de chequeo de enfermería**.

Con el diseño anterior serían quince métodos nuevos repartidos en cinco clases,
y cada clase del árbol acabaría mezclando tarifas, formato FHIR y tareas de
enfermería. El patrón Visitor saca cada operación a **una clase propia** y deja
las clases del árbol cerradas.

## Casos de uso concretos

*1. Costo, CarePlan FHIR y checklist del protocolo (implementado)*
Tres visitantes sobre el mismo árbol, sin tocar sus clases.

*2. Validación clínica del protocolo*
Un visitante que compruebe dosis máximas por principio activo.

*3. Exportación a PDF*
Un visitante que dibuje cada tipo de nodo con su propio formato.

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class TreatmentComponent {
        <<interface Element>>
        +accept(visitor) mixed
    }

    class TreatmentProtocol {
        <<ConcreteElement>>
        +accept(visitor) mixed
    }
    class TreatmentPhase {
        <<ConcreteElement>>
        +accept(visitor) mixed
    }
    class MedicationStep {
        <<ConcreteElement>>
        +accept(visitor) mixed
        +dosesPerDay() int
    }
    class ProcedureStep {
        <<ConcreteElement>>
        +accept(visitor) mixed
    }
    class EducationStep {
        <<ConcreteElement>>
        +accept(visitor) mixed
    }

    class TreatmentVisitor {
        <<interface Visitor>>
        +visitProtocol(p) mixed
        +visitPhase(f) mixed
        +visitMedication(m) mixed
        +visitProcedure(p) mixed
        +visitEducation(e) mixed
    }

    class TreeWalkingVisitor {
        <<abstract>>
        -phases list
        +visit(root) array
        +result() array
        #currentPhase() string
    }

    class CostEstimateVisitor {
        <<ConcreteVisitor>>
        -DRUG_PRICES array
        -PROCEDURE_FEES array
        +visitMedication(m) mixed
        +visitProcedure(p) mixed
        +visitEducation(e) mixed
    }
    class FhirCarePlanVisitor {
        <<ConcreteVisitor>>
        +visitProtocol(p) mixed
        +visitMedication(m) mixed
    }
    class NursingChecklistVisitor {
        <<ConcreteVisitor>>
        +visitMedication(m) mixed
    }

    class TreatmentReportResolver {
        +for(report) TreeWalkingVisitor
    }
    class TreatmentProtocolController {
        <<cliente>>
        +report(request, key, report) JsonResponse
    }

    TreatmentComponent <|.. TreatmentProtocol
    TreatmentComponent <|.. TreatmentPhase
    TreatmentComponent <|.. MedicationStep
    TreatmentComponent <|.. ProcedureStep
    TreatmentComponent <|.. EducationStep

    TreatmentVisitor <|.. TreeWalkingVisitor
    TreeWalkingVisitor <|-- CostEstimateVisitor
    TreeWalkingVisitor <|-- FhirCarePlanVisitor
    TreeWalkingVisitor <|-- NursingChecklistVisitor

    TreatmentComponent ..> TreatmentVisitor : accept()
    TreatmentProtocolController ..> TreatmentReportResolver
    TreatmentReportResolver ..> TreeWalkingVisitor : crea
```

Lo que define el patrón es el **doble despacho**. `$nodo->accept($visitante)`
resuelve dos cosas a la vez: el nodo elige **qué método** del visitante se
llama (`visitMedication`, `visitProcedure`…) y el visitante elige **qué
operación** se hace (costo, FHIR, checklist). Ni el nodo pregunta por el
visitante, ni el visitante pregunta por el nodo con `instanceof`.

## El código

> **Implementación:** el patrón Visitor está implementado en
> `backend/app/Support/Treatments/Visitors/`. Los elementos son las cinco
> clases del Composite, que implementan `accept()` a través de la interfaz
> `TreatmentComponent`. Los visitantes concretos son `CostEstimateVisitor`,
> `FhirCarePlanVisitor` y `NursingChecklistVisitor`, y los usa
> `TreatmentProtocolController::report()`.

Cada **elemento** gana un solo método, y nunca más tendrá que cambiar por una
operación nueva:

```php
final class MedicationStep implements TreatmentComponent
{
    public function accept(TreatmentVisitor $visitor): mixed
    {
        return $visitor->visitMedication($this);   // el nodo dice QUÉ es
    }
}
```

La **base** de los visitantes recorre el árbol y lleva la cuenta de en qué fase
está:

```php
abstract class TreeWalkingVisitor implements TreatmentVisitor
{
    public function visitPhase(TreatmentPhase $phase): mixed
    {
        $this->phases[] = $phase->label();

        foreach ($phase->children() as $child) {
            $child->accept($this);                 // doble despacho
        }

        array_pop($this->phases);

        return null;
    }
}
```

Un **visitante concreto** aplica una regla distinta a cada tipo de nodo:

```php
final class CostEstimateVisitor extends TreeWalkingVisitor
{
    public function visitMedication(MedicationStep $step): mixed
    {
        // precio por toma × tomas al día × días
        $tomas = $step->dosesPerDay() * $step->durationDays();
        $this->lines[] = ['subtotal' => self::DRUG_PRICES[$clave] * $tomas, /* … */];

        return null;
    }

    public function visitProcedure(ProcedureStep $step): mixed
    {
        // tarifa fija según el tipo: laboratorio, consulta de control…
    }

    public function visitEducation(EducationStep $step): mixed
    {
        // una sesión educativa
    }
}
```

## ¿Para qué se usa?

Para obtener del mismo protocolo tres cosas para tres destinatarios distintos.
Se piden con `GET /api/treatment-protocols/{key}/reports/{cost|fhir|checklist}`:

| Visitante | Medicamento | Control | Educación |
|---|---|---|---|
| **Costo** (EPS) | precio × tomas/día × días | tarifa por tipo | sesión educativa |
| **CarePlan FHIR** (otra institución) | `MedicationRequest` con `scheduledTiming` | `ServiceRequest` | `CommunicationRequest` |
| **Checklist** (enfermería) | «Verificar adherencia a…» | «… — día N de la fase» | «Educar al paciente: …» |

Resultado real del costo para el protocolo de hipertensión resistente (tarifas
de referencia con fines académicos):

| Fase | Total |
|---|---:|
| Fase 1 · Inducción | $ 77.100 |
| Fase 2 · Ajuste | $ 107.000 |
| Fase 3 · Mantenimiento | $ 66.000 |
| **Total** | **$ 250.100** |

En la interfaz, **Protocolos** tiene ahora la tarjeta **«Reportes del
protocolo»**, con los tres reportes: tabla de costos, checklist con casillas y
el JSON FHIR.

## ¿Por qué tiene que ser Visitor?

1. **Operaciones nuevas sin tocar el árbol.** Una prueba crea un cuarto
   visitante (medicamentos por fase) en cinco líneas, sin modificar ninguna
   clase del Composite.
2. **Cada operación en un solo archivo.** Las tarifas están en
   `CostEstimateVisitor` y el formato FHIR en `FhirCarePlanVisitor`; ninguna
   clase del árbol sabe de dinero ni de FHIR.
3. **Doble despacho, sin `instanceof`.** Otra prueba recorre los archivos de
   los visitantes y falla si alguno pregunta por el tipo del nodo.
4. **Un medicamento sin tarifa no se inventa.** Se marca como «sin tarifa»
   y no suma.

### La pregunta que conviene tener contestada

**«¿Cuándo NO conviene el Visitor?»** Cuando las clases del árbol cambian a
menudo. Añadir un tipo de nodo nuevo (por ejemplo `VaccineStep`) obliga a
añadir `visitVaccine()` a **todos** los visitantes. Es el intercambio del
patrón:

| | Composite (métodos en los nodos) | Visitor |
|---|---|---|
| Añadir una **operación** | Tocar las 5 clases del árbol | Una clase nueva |
| Añadir un **tipo de nodo** | Una clase nueva | Tocar todos los visitantes |

En este proyecto los tipos de nodo llevan estables desde la semana 8 y las
operaciones crecen, así que el Visitor es la elección correcta.

## Pruebas

| Prueba | Qué verifica |
|---|---|
| `TreatmentVisitorTest` (unitaria, 10) | Doble despacho en los 5 nodos, `accept` en el contrato, costo por fase y total, tomas leídas de la frecuencia, medicamento sin tarifa, CarePlan FHIR por tipo de actividad, checklist por fase, subfases anidadas, visitante nuevo sin tocar el árbol, ningún `instanceof` |
| `TreatmentStepsTest` (integración) | Los tres reportes por la API y el rechazo de un reporte inexistente |
