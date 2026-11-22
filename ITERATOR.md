# Patrón Iterator en el código

## ¿Dónde se usa?

En el módulo de **protocolos de tratamiento** (`backend/app/Support/Treatments/Iterators`).

| Rol GoF | Archivo |
|---|---|
| **Aggregate** | `backend/app/Support/Treatments/Contracts/TreatmentGroup.php` |
| **ConcreteAggregate** | `TreatmentProtocol.php`, `TreatmentPhase.php` |
| **Iterator** | `Iterators/TreatmentIterator.php` |
| **ConcreteIterator** | `Iterators/DepthFirstIterator.php`, `StepKindIterator.php`, `DailyScheduleIterator.php` |
| Base de los filtros | `Iterators/FilteringIterator.php` |
| Elemento entregado | `Iterators/StepOccurrence.php` |
| Quién lo usa | `backend/app/Http/Controllers/Api/TreatmentProtocolController.php` (`steps`) |
| Vista | `frontend/src/components/views/ProtocolsView.vue` (panel «Plan día a día») |
| Pruebas del patrón | `tests/Unit/TreatmentIteratorTest.php`, `tests/Feature/TreatmentStepsTest.php` |

## ¿Por qué Iterator en este proyecto?

En la semana 8 los protocolos de tratamiento se armaron como un árbol
(Composite): el protocolo contiene fases, las fases contienen pasos y pueden
contener subfases. El Composite responde muy bien las preguntas **agregadas**
—¿cuánto dura el tratamiento?, ¿qué medicamentos lleva?—, pero no resuelve una
pregunta que en la práctica aparece todo el tiempo: **«dame los pasos, uno por
uno»**.

Enfermería necesita saber qué le toca al paciente el día 15 para la llamada de
seguimiento. Farmacia quiere sólo los medicamentos. La agenda quiere sólo los
controles. Sin un iterador, cada uno de esos clientes tendría que:

1. saber que el árbol tiene fases dentro de fases,
2. escribir su propia recursión con `children()` e `instanceof`, y
3. calcular por su cuenta en qué día cae cada paso. Eso depende de cuánto
   duraron las fases anteriores, porque las fases van en secuencia y los pasos
   de una fase en paralelo.

Eso es exactamente lo que el patrón Iterator evita: **recorrer una colección sin
exponer su estructura interna**.

## Casos de uso concretos

*1. Plan día a día del protocolo (implementado)*
`GET /api/treatment-protocols/{key}/steps?kind=medication&day=40`: lista plana
de pasos con su fase y su día de inicio y fin.

*2. Agenda de controles de un paciente*
Recorrer sólo los `procedure` de su protocolo activo para proponer las citas.

*3. Dispensación por farmacia*
Recorrer sólo los `medication` hasta un día dado para saber cuánto entregar.

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class IteratorAggregate {
        <<PHP nativo>>
        +getIterator() Traversable
    }

    class TreatmentGroup {
        <<interface Aggregate>>
        +children() list
        +runsInSequence() bool
        +getIterator() TreatmentIterator
    }

    class TreatmentProtocol {
        <<ConcreteAggregate>>
        +runsInSequence() true
        +getIterator() TreatmentIterator
        +steps(kind, day) TreatmentIterator
    }

    class TreatmentPhase {
        <<ConcreteAggregate>>
        +runsInSequence() false
        +getIterator() TreatmentIterator
        +steps(kind, day) TreatmentIterator
    }

    class TreatmentIterator {
        <<interface Iterator>>
        +rewind() void
        +valid() bool
        +current() StepOccurrence
        +key() int
        +next() void
        +collect() list
    }

    class DepthFirstIterator {
        <<ConcreteIterator>>
        -stack list~IteratorFrame~
        -current StepOccurrence
        -advance() void
    }

    class FilteringIterator {
        <<abstract>>
        -inner TreatmentIterator
        #accepts(occurrence) bool
    }

    class StepKindIterator {
        <<ConcreteIterator>>
        -kind string
    }

    class DailyScheduleIterator {
        <<ConcreteIterator>>
        -day int
    }

    class StepOccurrence {
        +step TreatmentComponent
        +path list
        +startsOnDay int
        +endsOnDay int
        +phase() string
        +isActiveOn(day) bool
    }

    class TreatmentProtocolController {
        <<cliente>>
        +steps(request, key) JsonResponse
    }

    IteratorAggregate <|-- TreatmentGroup
    TreatmentGroup <|.. TreatmentProtocol
    TreatmentGroup <|.. TreatmentPhase

    TreatmentIterator <|.. DepthFirstIterator
    TreatmentIterator <|.. FilteringIterator
    FilteringIterator <|-- StepKindIterator
    FilteringIterator <|-- DailyScheduleIterator
    FilteringIterator o-- TreatmentIterator : envuelve

    TreatmentProtocol ..> DepthFirstIterator : crea
    DepthFirstIterator --> TreatmentGroup : recorre
    DepthFirstIterator ..> StepOccurrence : entrega

    TreatmentProtocolController ..> TreatmentProtocol : foreach
```

Hay dos cosas que mirar en el diagrama.

**El cliente no tiene flecha hacia ninguna fase ni paso.** Sólo conoce al
protocolo y hace `foreach`. La forma del árbol queda escondida.

**Los filtros son iteradores que envuelven a otro iterador.** «Sólo
medicamentos» y «sólo el día 40» no saben nada de árboles: se saltan lo que no
les sirve del iterador que tienen dentro. Por eso se combinan en cualquier orden.

## El código

> **Implementación:** el patrón Iterator está implementado en
> `backend/app/Support/Treatments/Iterators/`. El agregado es la interfaz
> `TreatmentGroup` (`Support/Treatments/Contracts/TreatmentGroup.php`), que
> implementan `TreatmentProtocol` y `TreatmentPhase`. Lo usa
> `TreatmentProtocolController::steps()`.

El **agregado** se limita a fabricar su iterador. Los filtros se apilan encima:

```php
final class TreatmentProtocol implements TreatmentGroup
{
    /** Las fases del protocolo van una después de otra. */
    public function runsInSequence(): bool
    {
        return true;
    }

    public function getIterator(): TreatmentIterator
    {
        return new DepthFirstIterator($this);
    }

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
}
```

El **iterador concreto** recorre el árbol con una **pila explícita**, no con
recursión. Esa es la decisión de diseño clave: con recursión, el «por dónde
iba» se guarda en la pila de llamadas de PHP y hay que recorrer el árbol entero
de una sola vez. Con la pila dentro del objeto, el recorrido se detiene después
de cualquier paso y se reanuda con `next()`.

```php
final class DepthFirstIterator implements TreatmentIterator
{
    /** @var list<IteratorFrame> */
    private array $stack = [];

    private function advance(): void
    {
        while ($this->stack !== []) {
            $top = array_key_last($this->stack);
            $frame = $this->stack[$top];

            if ($frame->exhausted()) {
                array_pop($this->stack);
                continue;
            }

            $node = $frame->node();
            $start = $frame->nextStart;
            $this->stack[$top] = $frame->advancedPast($node);   // secuencial o paralelo

            if ($node instanceof TreatmentGroup) {               // una fase: se baja a ella
                $this->stack[] = new IteratorFrame(
                    children: $node->children(),
                    index: 0,
                    nextStart: $start,
                    path: [...$frame->path, $node->label()],
                    sequential: $node->runsInSequence(),
                );
                continue;
            }

            $this->current = StepOccurrence::at($node, $frame->path, $start);   // una hoja: se entrega
            return;
        }

        $this->current = null;
    }
}
```

Un **filtro** entero cabe en un método:

```php
final class DailyScheduleIterator extends FilteringIterator
{
    protected function accepts(StepOccurrence $occurrence): bool
    {
        return $occurrence->isActiveOn($this->day);
    }
}
```

Y el **cliente** queda así. No hay `children()` ni `instanceof`, y una prueba
verifica que nunca aparezcan en ese archivo:

```php
foreach ($protocol->steps($kind, $day) as $paso) {
    $pasos[] = $paso->toArray();
}
```

## ¿Para qué se usa?

Para preguntarle al plan de tratamiento **qué hay que hacer y cuándo**, sin
recorrer el árbol a mano. Resultado real con el protocolo de hipertensión
resistente:

| Día | Pasos que entrega el iterador |
|---:|---|
| 15 | Losartán 50 mg · Hidroclorotiazida 25 mg · Control de presión arterial en consulta |
| 40 | Espironolactona 25 mg · Potasio sérico y creatinina |
| 40, sólo medicamentos | Espironolactona 25 mg |

El control de potasio está declarado como «día 10» **de la fase 2**. El
iterador sabe que la fase 2 empieza el día 31 porque la fase 1 duró 30 días, y
lo ubica en el **día 40 del tratamiento**. Mirando el paso suelto no hay forma
de saberlo.

En la interfaz, la sección **Protocolos** tiene ahora el panel **«Plan día a
día»**, con filtros por tipo de paso y por día.

## ¿Por qué tiene que ser Iterator?

1. **Oculta la estructura.** El cliente recibe pasos, no un árbol. Si mañana
   las fases se guardan en otra estructura, sólo cambia el iterador.
2. **Varios recorridos sobre la misma colección.** Profundidad, por tipo, por
   día, y cualquier combinación. Ninguno obliga a modificar
   `TreatmentProtocol`.
3. **El estado del recorrido es del iterador, no del árbol.** Dos iteradores
   pueden recorrer el mismo protocolo a la vez sin estorbarse (hay una prueba
   para eso).
4. **Es perezoso.** No calcula el paso siguiente hasta que se lo piden.

### La pregunta que conviene tener contestada

**«¿No bastaba con un `foreach` sobre `children()`?»** No: `children()`
devuelve sólo un nivel. Para llegar a las hojas hay que recursar, y cada
cliente acabaría escribiendo su propia recursión y su propio cálculo de días.
El Composite y el Iterator se complementan:

| Patrón | Pregunta que responde |
|---|---|
| **Composite** | «¿Cuánto suma todo?» Operaciones agregadas sobre el árbol completo |
| **Iterator** | «¿Qué hay, uno por uno?» Recorrido elemento a elemento |

## Pruebas

| Prueba | Qué verifica |
|---|---|
| `TreatmentIteratorTest` (unitaria, 14) | Agregado con `foreach`, orden clínico, días calculados, subfases anidadas, filtros encadenables, iteradores independientes, recorrido reanudable, que no use recursión |
| `TreatmentStepsTest` (integración, 6) | Endpoint completo, filtros por tipo y por día, validación de rangos, que el controlador no recorra el árbol a mano |
