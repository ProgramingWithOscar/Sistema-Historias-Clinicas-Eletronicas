# Patrón State en el código

## ¿Dónde se usa?

En el **ciclo de vida del tratamiento de un paciente** (`backend/app/Support/Treatments/States`).

| Rol GoF | Archivo |
|---|---|
| **Context** | `backend/app/Models/PatientTreatment.php` |
| **State** | `States/TreatmentState.php` |
| Base que rechaza todo | `States/BaseTreatmentState.php` |
| **ConcreteState** | `ScheduledState.php`, `ActiveState.php`, `SuspendedState.php`, `CompletedState.php`, `CancelledState.php` |
| Transición inválida | `States/InvalidTransitionException.php` (409) |
| Bitácora | `app/Models/PatientTreatmentEvent.php`, `2026_11_27_100000_create_patient_treatments_tables.php` |
| Quién lo usa | `backend/app/Http/Controllers/Api/PatientTreatmentController.php` |
| Vista | `frontend/src/components/views/TreatmentsView.vue` |
| Pruebas del patrón | `tests/Feature/PatientTreatmentStateTest.php` |

## ¿Por qué State en este proyecto?

Hasta ahora los protocolos de tratamiento eran un **catálogo**: se podían ver,
recorrer y verificar, pero no **asignar a un paciente** y seguir en el tiempo.
Un tratamiento real tiene un ciclo de vida, y en cada etapa se puede hacer algo
distinto:

| Estado | Acciones permitidas | Agenda del día |
|---|---|---|
| **Programado** | iniciar, cancelar | no |
| **Activo** | pasar de fase, suspender, completar, cancelar | sí |
| **Suspendido** | reanudar, cancelar | no |
| **Completado** | ninguna (final) | no |
| **Cancelado** | ninguna (final) | no |

La forma ingenua de programarlo es un `switch ($this->state)` dentro de **cada**
acción. Seis acciones por cinco estados son treinta ramas repartidas en seis
métodos. Añadir un estado («En pausa por hospitalización», por ejemplo)
obligaría a tocar los seis. Y hay reglas que se esconden fácilmente en esa
maraña, como que **avanzar desde la última fase significa terminar**.

El patrón State da a cada estado su propia clase. El tratamiento **delega** en
su estado actual, y es el estado el que decide qué hacer y a cuál pasar.

## Casos de uso concretos

*1. Ciclo de vida del tratamiento de un paciente (implementado)*
Programado → Activo (fase N) → Suspendido / Completado / Cancelado.

*2. Ciclo de vida de una cita*
Solicitada → Confirmada → Atendida / No asistió / Cancelada.

*3. Ciclo de vida de una orden de laboratorio*
Ordenada → Muestra tomada → En proceso → Resultado disponible.

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class PatientTreatment {
        <<Context>>
        -state string
        -current_phase int
        +state() TreatmentState
        +transitionTo(next, action, actor, reason) void
        +start(actor) void
        +advance(actor) void
        +suspend(actor, reason) void
        +resume(actor) void
        +complete(actor) void
        +cancel(actor, reason) void
        +today() list
    }

    class TreatmentState {
        <<interface State>>
        +name() string
        +label() string
        +isFinal() bool
        +allowedActions() list
        +start(t, actor) void
        +advance(t, actor) void
        +suspend(t, actor, reason) void
        +resume(t, actor) void
        +complete(t, actor) void
        +cancel(t, actor, reason) void
        +today(t) list
    }

    class BaseTreatmentState {
        <<abstract>>
        +allowedActions() list
        +start() void
        +suspend() void
    }

    class ScheduledState {
        <<ConcreteState>>
        +start(t, actor) void
        +cancel(t, actor, reason) void
    }
    class ActiveState {
        <<ConcreteState>>
        +advance(t, actor) void
        +suspend(t, actor, reason) void
        +complete(t, actor) void
        +cancel(t, actor, reason) void
        +today(t) list
    }
    class SuspendedState {
        <<ConcreteState>>
        +resume(t, actor) void
        +cancel(t, actor, reason) void
    }
    class CompletedState {
        <<ConcreteState final>>
        +name() string
    }
    class CancelledState {
        <<ConcreteState final>>
        +name() string
    }

    class InvalidTransitionException {
        +action string
        +render(request) JsonResponse
    }

    class PatientTreatmentController {
        <<cliente>>
        +transition(request, id, action) JsonResponse
    }

    PatientTreatment --> TreatmentState : delega en el estado actual
    TreatmentState <|.. BaseTreatmentState
    BaseTreatmentState <|-- ScheduledState
    BaseTreatmentState <|-- ActiveState
    BaseTreatmentState <|-- SuspendedState
    BaseTreatmentState <|-- CompletedState
    BaseTreatmentState <|-- CancelledState
    BaseTreatmentState ..> InvalidTransitionException

    ScheduledState ..> ActiveState : start
    ActiveState ..> SuspendedState : suspend
    SuspendedState ..> ActiveState : resume
    ActiveState ..> CompletedState : complete / avanzar en la última fase
    ScheduledState ..> CancelledState : cancel
    ActiveState ..> CancelledState : cancel
    SuspendedState ..> CancelledState : cancel

    PatientTreatmentController ..> PatientTreatment
```

El diagrama de transiciones del ciclo de vida, que es lo que cada clase
implementa:

```mermaid
stateDiagram-v2
    [*] --> Programado : prescribir
    Programado --> Activo : iniciar
    Programado --> Cancelado : cancelar
    Activo --> Activo : pasar de fase
    Activo --> Suspendido : suspender (motivo)
    Activo --> Completado : completar / pasar de la última fase
    Activo --> Cancelado : cancelar (motivo)
    Suspendido --> Activo : reanudar
    Suspendido --> Cancelado : cancelar (motivo)
    Completado --> [*]
    Cancelado --> [*]
```

## El código

> **Implementación:** el patrón State está implementado en
> `backend/app/Support/Treatments/States/`: la interfaz `TreatmentState`, la
> base `BaseTreatmentState` y los cinco estados concretos. El contexto es el
> modelo `PatientTreatment` y el cliente es `PatientTreatmentController`.

El **contexto** no tiene ni un condicional sobre el estado. Todas sus acciones
delegan:

```php
class PatientTreatment extends Model
{
    public function suspend(User $actor, string $reason): void
    {
        $this->state()->suspend($this, $actor, $reason);
    }

    public function advance(User $actor): void
    {
        $this->state()->advance($this, $actor);
    }
    // start, resume, complete, cancel: igual
}
```

La **base** rechaza todo. Así «en este estado no se puede» no se escribe en
ningún sitio: es lo que pasa si el estado no dice lo contrario. Y
`allowedActions()` se **deduce** de qué métodos sobreescribió cada clase, de
modo que no puede desincronizarse del comportamiento real:

```php
abstract class BaseTreatmentState implements TreatmentState
{
    public function suspend(PatientTreatment $t, User $actor, string $reason): void
    {
        throw new InvalidTransitionException('suspend', $this);   // 409
    }

    public function allowedActions(): array
    {
        $reflexion = new \ReflectionClass($this);

        return array_values(array_filter(
            self::ACTIONS,
            fn ($accion) => $reflexion->getMethod($accion)->getDeclaringClass()->getName() !== self::class,
        ));
    }
}
```

Un **estado concreto** sobreescribe sólo lo que admite y decide el siguiente:

```php
final class ActiveState extends BaseTreatmentState
{
    public function advance(PatientTreatment $t, User $actor): void
    {
        // Avanzar desde la última fase es terminar: lo decide el estado.
        if ($t->current_phase >= $t->phaseCount()) {
            $this->complete($t, $actor);
            return;
        }

        $t->forceFill(['current_phase' => $t->current_phase + 1, 'phase_started_at' => now()]);
        $t->transitionTo($this, 'advance', $actor);
    }

    public function suspend(PatientTreatment $t, User $actor, string $reason): void
    {
        $t->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason]);
        $t->transitionTo(new SuspendedState, 'suspend', $actor, $reason);
    }

    /** ITERATOR (semana 13): los pasos de la fase actual que tocan hoy. */
    public function today(PatientTreatment $t): array { /* $fase->steps(day: …) */ }
}

final class CompletedState extends BaseTreatmentState
{
    // No sobreescribe nada: rechaza todas las acciones.
}
```

## ¿Para qué se usa?

Para seguir el curso real de un tratamiento: quién lo prescribió, cuándo
empezó, en qué fase está, qué le toca hoy al paciente, si se suspendió y por
qué.

| Endpoint | Para qué |
|---|---|
| `POST /api/patient-treatments` | Asignar un protocolo a un paciente (queda Programado, o Activo si `start_now`) |
| `POST /api/patient-treatments/{id}/{action}` | `start`, `advance`, `suspend`, `resume`, `complete`, `cancel` |
| `GET /api/patient-treatments` | Lista con `allowed_actions`, la agenda de hoy y la bitácora |

Pedir una acción que el estado no admite devuelve **409** con las acciones que
sí admite:

```json
{
  "message": "No se puede avanzar de fase un tratamiento suspendido.",
  "allowed_actions": ["resume", "cancel"]
}
```

Cada transición queda en la bitácora `patient_treatment_events` y en la
auditoría (`hce.treatment.*`), con el motivo cuando lo hay.

En la interfaz, la sección nueva **Tratamientos** muestra la línea de estados,
**sólo los botones de las acciones permitidas** (vienen de `allowed_actions`),
lo que le toca al paciente hoy y la bitácora. Sólo el médico ve los botones;
enfermería consulta.

## ¿Por qué tiene que ser State?

1. **Sin condicionales sobre el estado.** Una prueba lee el modelo y el
   controlador y falla si aparece una comparación del tipo
   `state === 'active'`.
2. **Cada estado es una clase pequeña y completa.** Todo lo que significa
   «estar suspendido» está en `SuspendedState`, y en ningún otro sitio.
3. **Los estados finales no escriben nada.** `CompletedState` y
   `CancelledState` no sobreescriben ningún método, y aun así lo rechazan todo.
   Hay una prueba que lo verifica por reflexión.
4. **Las transiciones las deciden los estados.** El controlador no sabe que
   avanzar en la última fase completa el tratamiento: lo sabe `ActiveState`.

### La pregunta que conviene tener contestada

**«¿No es lo mismo que el Strategy?»** Su estructura es casi igual: un
contexto que delega en un objeto intercambiable. La diferencia es **quién
cambia ese objeto**:

| | Strategy | State |
|---|---|---|
| ¿Quién elige el objeto? | El **cliente**, desde fuera | El **propio estado**, desde dentro (`transitionTo`) |
| ¿Se conocen entre sí? | No: las estrategias son independientes | Sí: cada estado sabe a cuáles puede pasar |
| Pregunta | «¿**Cómo** hago esto?» | «¿**Qué** puedo hacer ahora?» |

## Pruebas

| Prueba | Qué verifica |
|---|---|
| `PatientTreatmentStateTest` (integración, 21) | Acciones admitidas por cada estado (5 estados), contexto sin condicionales, estados finales sin sobreescrituras, ciclo completo, agenda que avanza con los días (Iterator), avanzar en la última fase completa, suspender y reanudar, 409 en 5 transiciones inválidas, motivo obligatorio, bitácora y auditoría, permisos por rol |
