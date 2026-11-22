# Patrón Command en el código

## ¿Dónde se usa?

En el módulo de **órdenes clínicas** (`backend/app/Support/Orders`).

| Rol GoF | Archivo |
|---|---|
| **Command** | `backend/app/Support/Orders/ClinicalCommand.php` |
| **ConcreteCommand** | `Commands/StartTreatmentCommand.php`, `SuspendTreatmentCommand.php`, `NursingTaskCommand.php` |
| **Invoker** | `ClinicalOrderBook.php` |
| **Receiver** | `app/Models/PatientTreatment.php` (State), `Support/Alerts/Colleagues/CareTeamNotifier.php` (Mediator) |
| **Client** | `backend/app/Http/Controllers/Api/ClinicalOrderController.php` |
| Reconstrucción desde datos | `CommandRegistry.php` |
| Ejecución diferida | `app/Jobs/ExecuteClinicalOrder.php` (cola de Redis, contenedor `queue`) |
| Modelo y migración | `app/Models/ClinicalOrder.php`, `2026_12_04_100000_create_clinical_orders_table.php` |
| Vista | `frontend/src/components/views/OrdersView.vue` |
| Pruebas del patrón | `tests/Feature/ClinicalOrderCommandTest.php` |

## ¿Por qué Command en este proyecto?

Hasta la semana 14, cuando el médico decidía algo (iniciar un protocolo,
suspender un tratamiento, encargarle una tarea a enfermería), el sistema lo
**ejecutaba en el acto** y la decisión no quedaba en ningún lado como objeto.
Tres cosas eran imposibles:

1. **Anular** una orden dada por error y revertir su efecto.
2. **Diferir** una orden: «tomar potasio sérico el día 10 de la fase 2» no es
   para hoy.
3. Tener un **registro uniforme** de lo que se ordenó, quién lo ordenó y qué
   produjo.

Había además una pieza sin usar desde el principio: el contenedor `queue`
(`php artisan queue:work` sobre Redis) corría en `compose.yaml` sin que
ninguna parte del sistema le mandara trabajo.

El patrón Command resuelve las tres cosas: convierte la orden en un
**objeto**, y un objeto se puede guardar, encolar, ejecutar más tarde y deshacer.

## Casos de uso concretos

*1. Órdenes clínicas con anulación y ejecución diferida (implementado)*
Iniciar protocolo, suspender tratamiento y tarea para enfermería.

*2. Órdenes de laboratorio e imágenes*
Un `OrderLabTestCommand` que cree la solicitud en el sistema del laboratorio y
la anule si se ordenó por error.

*3. Macros de atención*
Un comando compuesto («ingreso de paciente diabético») que ejecute varias
órdenes y las deshaga todas juntas.

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ClinicalCommand {
        <<interface Command>>
        +type()$ string
        +label()$ string
        +rules()$ array
        +describe() string
        +execute() array
        +undo(result, reason) void
    }

    class BaseCommand {
        <<abstract>>
        #patient User
        #orderer User
        #payload array
    }

    class StartTreatmentCommand {
        <<ConcreteCommand>>
        +execute() array
        +undo(result, reason) void
    }
    class SuspendTreatmentCommand {
        <<ConcreteCommand>>
        +execute() array
        +undo(result, reason) void
    }
    class NursingTaskCommand {
        <<ConcreteCommand>>
        +execute() array
        +undo(result, reason) void
    }

    class ClinicalOrderBook {
        <<Invoker>>
        +UNDO_WINDOW_HOURS int
        +submit(type, patient, orderer, payload, executeAt) ClinicalOrder
        +run(order) ClinicalOrder
        +undo(order, by, reason) ClinicalOrder
        +canUndo(order) bool
    }

    class CommandRegistry {
        +make(type, patient, orderer, payload) ClinicalCommand
        +fromOrder(order) ClinicalCommand
    }

    class ExecuteClinicalOrder {
        <<Job en la cola>>
        +orderId int
        +handle(book) void
    }

    class ClinicalOrder {
        <<Eloquent>>
        +type string
        +payload array
        +status string
        +result array
    }

    class PatientTreatment {
        <<Receiver · State>>
        +start(actor) void
        +suspend(actor, reason) void
        +resume(actor) void
        +cancel(actor, reason) void
    }
    class CareTeamNotifier {
        <<Receiver · Mediator>>
        +raise(...) ClinicalAlert
    }

    class ClinicalOrderController {
        <<Client>>
        +store(request) JsonResponse
        +undo(request, order) JsonResponse
    }

    ClinicalCommand <|.. BaseCommand
    BaseCommand <|-- StartTreatmentCommand
    BaseCommand <|-- SuspendTreatmentCommand
    BaseCommand <|-- NursingTaskCommand

    StartTreatmentCommand ..> PatientTreatment : receptor
    SuspendTreatmentCommand ..> PatientTreatment : receptor
    NursingTaskCommand ..> CareTeamNotifier : receptor

    ClinicalOrderController ..> ClinicalOrderBook : submit / undo
    ClinicalOrderBook ..> CommandRegistry : reconstruye el comando
    ClinicalOrderBook ..> ClinicalCommand : execute / undo
    ClinicalOrderBook --> ClinicalOrder : persiste
    ClinicalOrderBook ..> ExecuteClinicalOrder : encola si es diferida
    ExecuteClinicalOrder ..> ClinicalOrderBook : run()
```

Los cuatro papeles del patrón se leen en el diagrama:

- **Cliente**: el controlador, que arma la orden.
- **Invocador**: el libro de órdenes, que decide cuándo ejecutarla y lleva el
  historial.
- **Comando**: la orden, que sabe ejecutarse y deshacerse.
- **Receptor**: el tratamiento o el equipo de enfermería, que hacen el trabajo
  de verdad.

El invocador **no tiene flechas hacia ningún comando concreto ni hacia ningún
receptor**. Sólo llama a `execute()` y a `undo()`.

## El código

> **Implementación:** el patrón Command está implementado en
> `backend/app/Support/Orders/`: la interfaz `ClinicalCommand`, los comandos
> concretos en `Commands/`, el invocador `ClinicalOrderBook` y el catálogo
> `CommandRegistry`. Las órdenes diferidas las ejecuta el job
> `app/Jobs/ExecuteClinicalOrder.php` desde la cola de Redis. El cliente es
> `ClinicalOrderController`.

Un **comando concreto** sabe pedirle el trabajo a su receptor y cómo revertirlo:

```php
final class SuspendTreatmentCommand extends BaseCommand
{
    public function execute(): array
    {
        $tratamiento = PatientTreatment::findOrFail($this->payload['treatment_id']);
        $tratamiento->suspend($this->orderer, $this->payload['reason']);   // receptor

        return ['treatment_id' => $tratamiento->id];   // lo necesario para deshacer
    }

    public function undo(array $result, string $reason): void
    {
        PatientTreatment::findOrFail($result['treatment_id'])->resume($this->orderer);
    }
}
```

El **invocador** decide cuándo ejecutar y aplica las reglas comunes:

```php
final class ClinicalOrderBook
{
    public const UNDO_WINDOW_HOURS = 24;

    public function submit(string $type, User $patient, User $orderer, array $payload, ?Carbon $executeAt = null): ClinicalOrder
    {
        $order = ClinicalOrder::create([/* tipo, paciente, parámetros, 'status' => 'scheduled' */]);

        if ($executeAt?->isFuture()) {
            // El comando viaja como DATOS por la cola de Redis.
            ExecuteClinicalOrder::dispatch($order->id)->delay($executeAt);
            return $order;
        }

        return $this->run($order);
    }

    public function undo(ClinicalOrder $order, User $by, string $reason): ClinicalOrder
    {
        if (! $this->withinWindow($order)) {
            throw new OrderCannotBeUndoneException('… revertirla es una decisión clínica nueva, no una anulación.');
        }

        $this->registry->fromOrder($order)->undo($order->result, $reason);
        // …
    }
}
```

El **job** de la cola sólo lleva el id de la orden. El comando se reconstruye
del otro lado:

```php
class ExecuteClinicalOrder implements ShouldQueue
{
    public function __construct(public readonly int $orderId) {}

    public function handle(ClinicalOrderBook $book): void
    {
        $book->run(ClinicalOrder::find($this->orderId));
    }
}
```

## ¿Para qué se usa?

Para dar órdenes clínicas que quedan registradas, pueden esperar a su fecha y se
pueden anular.

| Orden | Receptor | Ejecutar | Deshacer |
|---|---|---|---|
| Iniciar protocolo | `PatientTreatment` (State) | Crea y activa el tratamiento | Lo **cancela** con «Orden anulada: …» |
| Suspender tratamiento | `PatientTreatment` (State) | Lo suspende con motivo | Lo **reanuda** |
| Tarea para enfermería | `CareTeamNotifier` (Mediator) | Alerta en la bandeja de enfermería | La cierra como **anulada** |

Reglas del invocador, iguales para todas las órdenes:

| Situación | Qué pasa |
|---|---|
| Orden sin fecha | Se ejecuta en el acto |
| Orden con fecha futura | Se encola en Redis y la ejecuta el contenedor `queue` |
| Anular una orden programada | Se **cancela** sin deshacer nada: todavía no ocurrió |
| Anular una orden ejecutada (< 24 h) | Se llama a `undo()` del comando |
| Anular pasadas 24 h | **409**: revertir ya es una decisión clínica nueva |
| La orden falla al ejecutarse | Queda como `failed` con el error, sin tumbar nada |

En la interfaz, la sección nueva **Órdenes** tiene el formulario (los campos
cambian según el tipo), la opción de fecha y el historial con el botón
**Anular**.

## ¿Por qué tiene que ser Command?

1. **Separa quién ordena de quién ejecuta.** Una prueba verifica que el
   invocador y el controlador no mencionen ningún comando concreto ni ningún
   receptor.
2. **La orden es un objeto, así que viaja.** Se guarda en `clinical_orders`,
   viaja por Redis como un id y se reconstruye al otro lado. Hay una prueba del
   ciclo completo: encolar, comprobar que aún no pasó nada, ejecutar el job y
   ver el efecto.
3. **Deshacer sin romper las reglas del receptor.** Si el tratamiento ya se
   canceló, «anular la suspensión» (reanudar) lo rechaza el State de la semana
   14, y la orden sigue como ejecutada. El comando no se salta las reglas del
   dominio.
4. **Todo queda auditado** (`hce.order.executed`, `scheduled`, `undone`,
   `cancelled`, `failed`).

### La pregunta que conviene tener contestada

**«¿Y no es lo mismo que el Memento de la semana 13?»** Los dos permiten
deshacer, pero guardan cosas distintas:

| | Memento | Command |
|---|---|---|
| Qué guarda | Una **foto del estado** | La **acción** y cómo revertirla |
| Cómo deshace | Restaurando la foto entera | Ejecutando la operación inversa (`undo`) |
| Sirve para | Un objeto que cambia mucho (un borrador) | Acciones sobre otros objetos (un tratamiento, una alerta) |
| Bonus | — | Se puede **diferir** y **encolar** |

## Pruebas

| Prueba | Qué verifica |
|---|---|
| `ClinicalOrderCommandTest` (integración, 16) | Contrato `execute`/`undo`, invocador y controlador sin comandos concretos, ejecución sobre el receptor, validación por comando, anulación de cada tipo, respeto de las reglas del State al deshacer, ventana de 24 h, doble anulación, cola (encolar → ejecutar job), cancelar una orden programada, orden fallida, auditoría y permisos |
