# Patrón Mediator en el código

## ¿Dónde se usa?

En el módulo de **alertas clínicas** (`backend/app/Support/Alerts`).

| Rol GoF | Archivo |
|---|---|
| **Mediator** | `backend/app/Support/Alerts/Contracts/ClinicalAlertMediator.php` |
| **ConcreteMediator** | `CareCoordinationMediator.php` |
| **Colleague** | `Colleagues/AlertColleague.php` |
| **ConcreteColleague** | `VitalSignsMonitor.php`, `MedicationMonitor.php`, `CareTeamNotifier.php`, `RecordFlagger.php` |
| Modelo y migración | `app/Models/ClinicalAlert.php`, `2026_11_20_090000_create_clinical_alerts_table.php` |
| Quién lo informa | `CriticalReadingAlertObserver` (desde la semana 14; antes `DeviceReadingController`), `ClinicalEncounterController`, `InteractionCheckController`, `ClinicalCareFacade` |
| Bandeja de alertas | `backend/app/Http/Controllers/Api/ClinicalAlertController.php` |
| Vista | `frontend/src/components/views/AlertsView.vue` |
| Pruebas del patrón | `tests/Feature/ClinicalAlertMediatorTest.php` |

## ¿Por qué Mediator en este proyecto?

Hasta la semana 10 el sistema **detectaba** problemas, pero no **avisaba** a
nadie:

- Una lectura crítica del glucómetro (Factory Method) quedaba guardada con
  severidad `critical`… y ahí se quedaba.
- Una interacción grave (Adapter) aparecía en la respuesta HTTP de quien
  verificó la fórmula, y se perdía al cerrar la pantalla.

Conectar esos módulos es fácil de hacer mal. Si el monitor de signos vitales
llamara directamente al notificador, al expediente y al módulo de medicación,
y el notificador llamara al expediente, y así… cada módulo acabaría conociendo
a todos los demás. Con 4 módulos eso son hasta 12 dependencias cruzadas, y
cualquier regla nueva obliga a tocar varios a la vez.

Además, la regla más valiosa **no pertenece a ningún módulo**: *«si la glucosa
es crítica y el paciente toma glibenclamida, avisa también al médico»*. El
monitor de signos vitales no sabe de fármacos, y el de medicación no sabe de
glucómetros. Esa regla es de la **coordinación** entre ambos, y el patrón
Mediator le da un lugar propio.

## Casos de uso concretos

*1. Coordinación de alertas clínicas (implementado)*
Lecturas críticas, interacciones graves, escalamiento por fármaco relacionado
y marca de revisión del expediente.

*2. Coordinación de un turno de urgencias*
Triaje, camas y especialistas notificándose a través de un coordinador.

*3. Formularios con campos interdependientes*
Tipo de atención, triaje y consentimiento habilitándose entre sí sin
referencias cruzadas.

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ClinicalAlertMediator {
        <<interface Mediator>>
        +notify(sender, event, data) void
    }

    class CareCoordinationMediator {
        <<ConcreteMediator>>
        -RELATED_DRUGS array
        -vitalSigns VitalSignsMonitor
        -medications MedicationMonitor
        -careTeam CareTeamNotifier
        -records RecordFlagger
        +notify(sender, event, data) void
        -onCriticalReading(reading) void
        -onSevereInteraction(patientId, interaction) void
        -onAcknowledged(alert, by) void
    }

    class AlertColleague {
        <<abstract Colleague>>
        #mediator ClinicalAlertMediator
    }

    class VitalSignsMonitor {
        <<ConcreteColleague>>
        +observe(reading) void
    }

    class MedicationMonitor {
        <<ConcreteColleague>>
        +observe(report, patientId) void
        +activeMedications(patientId) list
    }

    class CareTeamNotifier {
        <<ConcreteColleague>>
        +raise(patientId, role, priority, title, source, detail) ClinicalAlert
        +acknowledge(alert, by) ClinicalAlert
        +pendingFor(patientId) int
    }

    class RecordFlagger {
        <<ConcreteColleague>>
        +flag(patientId, reason) void
        +clear(patientId) void
    }

    class AuditLogger {
        <<Singleton>>
    }

    class DeviceReadingController {
        <<cliente>>
    }
    class ClinicalCareFacade {
        <<Facade>>
    }
    class ClinicalAlertController {
        <<cliente>>
    }

    ClinicalAlertMediator <|.. CareCoordinationMediator
    AlertColleague <|-- VitalSignsMonitor
    AlertColleague <|-- MedicationMonitor
    AlertColleague <|-- CareTeamNotifier
    AlertColleague <|-- RecordFlagger

    AlertColleague --> ClinicalAlertMediator : sólo conoce al mediador
    CareCoordinationMediator *-- VitalSignsMonitor
    CareCoordinationMediator *-- MedicationMonitor
    CareCoordinationMediator *-- CareTeamNotifier
    CareCoordinationMediator *-- RecordFlagger
    CareCoordinationMediator ..> AuditLogger : hce.alert.*

    DeviceReadingController ..> VitalSignsMonitor : observe(lectura)
    ClinicalCareFacade ..> MedicationMonitor : observe(reporte)
    ClinicalAlertController ..> CareTeamNotifier : acknowledge(alerta)
```

Lo que define el patrón se ve en **qué flechas faltan**: entre los cuatro
colegas no hay **ninguna**. Todos apuntan al mediador, y el mediador apunta a
todos. Son N dependencias en lugar de N×(N−1).

## El código

> **Implementación:** el patrón Mediator está implementado en
> `backend/app/Support/Alerts/`: la interfaz `ClinicalAlertMediator`, el
> mediador concreto `CareCoordinationMediator` y los cuatro colegas en
> `Colleagues/`. Lo informan `DeviceReadingController`,
> `ClinicalEncounterController`, `InteractionCheckController` y
> `ClinicalCareFacade`; las alertas se consultan y atienden en
> `ClinicalAlertController`.

Un **colega** sabe una sola cosa y avisa al mediador. El monitor de signos
vitales ni siquiera recalcula la severidad: ya la calculó el producto del
Factory Method.

```php
final class VitalSignsMonitor extends AlertColleague
{
    public function observe(DeviceReading $reading): void
    {
        if ($reading->patient_id === null || $reading->severity !== ReadingSeverity::Critical) {
            return;
        }

        $this->mediator->notify($this, 'reading.critical', ['reading' => $reading]);
    }
}
```

El **mediador** concentra las reglas que cruzan módulos. Fíjese en la regla 1:
**le pregunta a un colega** (medicación) para decidir **cómo reaccionan otros**
(notificador y expediente).

```php
final class CareCoordinationMediator implements ClinicalAlertMediator
{
    public function notify(AlertColleague $sender, string $event, array $data = []): void
    {
        match ($event) {
            'reading.critical' => $this->onCriticalReading($data['reading']),
            'interaction.severe' => $this->onSevereInteraction($data['patient_id'], $data['interaction']),
            'alert.acknowledged' => $this->onAcknowledged($data['alert'], $data['by']),
        };
    }

    private function onCriticalReading(DeviceReading $reading): void
    {
        $relacionados = $this->relatedDrugs(
            $reading->device_type,
            $this->medications->activeMedications($reading->patient_id),
        );

        $this->careTeam->raise($patientId, UserRole::Enfermero, 'urgente', $titulo, 'vital_signs', $detalle);

        if ($relacionados !== []) {          // escalamiento: sólo el mediador cruza ambos datos
            $this->careTeam->raise($patientId, UserRole::Medico, 'urgente', $titulo, 'vital_signs', $detalle);
        }

        $this->records->flag($patientId, $titulo);
    }

    private function onAcknowledged(ClinicalAlert $alert, User $by): void
    {
        if ($this->careTeam->pendingFor($alert->patient_id) === 0) {
            $this->records->clear($alert->patient_id);
        }
    }
}
```

La comunicación va **en los dos sentidos**: cuando un enfermero atiende una
alerta, el notificador (un colega) se lo cuenta al mediador, y el mediador
decide si el expediente ya puede desmarcarse. El notificador nunca toca el
expediente.

## ¿Para qué se usa?

Para que lo que detecta un módulo llegue a la persona correcta, con la
prioridad correcta, sin que los módulos se conozcan entre sí.

| Evento | Quién lo informa | Qué decide el mediador |
|---|---|---|
| Lectura **crítica** | `VitalSignsMonitor` | Alerta urgente a **enfermería** + marca el expediente |
| … y el paciente toma un fármaco relacionado | (el mediador pregunta a `MedicationMonitor`) | **Además** escala al **médico** |
| Interacción **grave o contraindicada** | `MedicationMonitor` | Alerta al **médico** + marca el expediente |
| Alerta **atendida** | `CareTeamNotifier` | Si era la última pendiente, **quita la marca** |

Fármacos que el mediador considera relacionados con cada dispositivo:

| Dispositivo | Fármacos que pueden explicar una lectura crítica |
|---|---|
| Glucómetro | insulina, glibenclamida, glimepirida, gliclazida |
| Tensiómetro | losartán, enalapril, amlodipino, hidroclorotiazida, espironolactona… |
| Oxímetro | opioides y benzodiacepinas |

En la interfaz, la sección **Alertas** muestra lo dirigido al rol conectado y
permite atenderlo. La lista de pacientes indica qué expedientes requieren
revisión, sin revelar el motivo, porque esa lista la ve también el rol
administrativo.

## ¿Por qué tiene que ser Mediator?

1. **Los colegas no se conocen.** Una prueba lee el código de cada colega y
   falla si menciona a otro.
2. **La regla transversal tiene dueño.** El escalamiento por fármaco
   relacionado no es del monitor ni del notificador: vive en el mediador, en
   una sola constante y un solo método.
3. **Añadir un colega es barato.** Mañana un `SmsNotifier` sólo necesita al
   mediador; ningún otro colega cambia.
4. **Todo queda auditado en un sitio.** El mediador registra `hce.alert.raised`
   y `hce.alert.acknowledged` en el Singleton de auditoría.

### La pregunta que conviene tener contestada

**«¿Y esto no es la Facade de la semana 9?»** Los dos centralizan, pero la
dirección de la comunicación es opuesta:

| | Facade | Mediator |
|---|---|---|
| Dirección | **Unidireccional**: el cliente llama, la fachada orquesta | **Multidireccional**: los colegas avisan al mediador y el mediador les responde |
| ¿Los subsistemas la conocen? | **No.** El Builder no sabe que existe `ClinicalCareFacade` | **Sí.** Cada colega guarda una referencia al mediador |
| Propósito | Simplificar el **acceso** a un subsistema | Desacoplar la **interacción** entre pares |

En este proyecto conviven: la fachada informa al monitor de medicación, que es
un colega, y a partir de ahí el mediador toma el control.

## Pruebas

| Prueba | Qué verifica |
|---|---|
| `ClinicalAlertMediatorTest` (integración, 18) | Que los colegas no se mencionen entre sí, un mediador por petición, escalamiento sólo con fármaco vigente y relacionado, sin alertas para lecturas no críticas ni interacciones leves, alertas por rol, que la marca se retire sólo con la última alerta, 403/409 al atender, auditoría, y que la atención completa (fachada) también informe |
