# Patrón Observer en el código

## ¿Dónde se usa?

En el **canal de lecturas de dispositivos** (`backend/app/Support/Iot/Observers`).

| Rol GoF | Archivo |
|---|---|
| **Subject** | `SplSubject` (PHP nativo) |
| **ConcreteSubject** | `backend/app/Support/Iot/Observers/ReadingFeed.php` |
| **Observer** | `SplObserver` (PHP nativo) → `ReadingObserver.php` |
| **ConcreteObserver** | `ReadingAuditObserver.php`, `CriticalReadingAlertObserver.php`, `VitalTrendObserver.php` |
| Quién publica | `backend/app/Support/Iot/DeviceReadingFactory.php` (`ingest`) |
| Suscripciones | `backend/app/Providers/AppServiceProvider.php` |
| Modelo y migración | `app/Models/VitalTrend.php`, `2026_11_27_090000_create_vital_trends_table.php` |
| Vista | `frontend/src/components/views/DeviceReadingsView.vue` (tendencias y «se envió a») |
| Pruebas del patrón | `tests/Feature/ReadingObserverTest.php` |

## ¿Por qué Observer en este proyecto?

Cada lectura de un dispositivo (glucómetro, tensiómetro, oxímetro) le
interesa a más de un módulo. Hasta la semana 13, cada interesado estaba
**escrito a mano** en el flujo:

- la fábrica del Factory Method llamaba directamente a la auditoría,
- el controlador llamaba directamente al mediador de alertas.

Así, cada interesado nuevo obligaba a abrir la fábrica o el controlador. Esta
semana apareció uno: **la tendencia del paciente** («tres glucosas seguidas en
subida»). Con el diseño anterior, habría sido la tercera llamada escrita a mano
en el mismo método.

El patrón Observer invierte la relación. El que publica **no conoce** a los
interesados: los interesados **se suscriben** y el publicador avisa a todos los
que haya.

## Casos de uso concretos

*1. Difusión de lecturas IoT (implementado)*
Auditoría, alertas clínicas y tendencias reciben cada lectura sin que la
fábrica sepa que existen.

*2. Notificación al paciente*
Un observador que envíe un SMS al paciente cuando su lectura sale de rango.

*3. Panel en tiempo real*
Un observador que publique la lectura por WebSocket para el tablero de
enfermería.

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class SplSubject {
        <<interface PHP nativo>>
        +attach(observer) void
        +detach(observer) void
        +notify() void
    }

    class SplObserver {
        <<interface PHP nativo>>
        +update(subject) void
    }

    class ReadingFeed {
        <<ConcreteSubject>>
        -observers SplObjectStorage
        -reading DeviceReading
        +publish(reading, request) void
        +reading() DeviceReading
        +lastNotified() list
        +subscribers() list
    }

    class ReadingObserver {
        <<abstract Observer>>
        +update(subject) void
        +name() string
        #onReading(reading, feed) void
    }

    class ReadingAuditObserver {
        <<ConcreteObserver>>
    }
    class CriticalReadingAlertObserver {
        <<ConcreteObserver>>
        -alerts CareCoordinationMediator
    }
    class VitalTrendObserver {
        <<ConcreteObserver>>
        +direction(values)$ string
    }

    class DeviceReadingFactory {
        <<Factory Method>>
        +ingest(payload, patientId, request) DeviceReading
    }

    class AuditLogger {
        <<Singleton>>
    }
    class CareCoordinationMediator {
        <<Mediator>>
    }
    class VitalTrend {
        <<Eloquent>>
    }

    SplSubject <|.. ReadingFeed
    SplObserver <|.. ReadingObserver
    ReadingObserver <|-- ReadingAuditObserver
    ReadingObserver <|-- CriticalReadingAlertObserver
    ReadingObserver <|-- VitalTrendObserver

    ReadingFeed o-- "0..*" SplObserver : suscriptores
    DeviceReadingFactory ..> ReadingFeed : publish()

    ReadingAuditObserver ..> AuditLogger
    CriticalReadingAlertObserver ..> CareCoordinationMediator
    VitalTrendObserver ..> VitalTrend
```

Lo que define el patrón se ve en dos flechas. **La fábrica sólo apunta al
canal**, no a la auditoría, al mediador ni a las tendencias. **El canal apunta
a `SplObserver`**, la interfaz, no a ningún observador concreto: no sabe
quiénes son ni cuántos hay.

## El código

> **Implementación:** el patrón Observer está implementado en
> `backend/app/Support/Iot/Observers/`. El sujeto es `ReadingFeed` y los
> observadores heredan de `ReadingObserver`. La suscripción se arma en
> `AppServiceProvider`, y quien publica es `DeviceReadingFactory::ingest()`.

PHP ya trae las dos interfaces del libro, `SplSubject` y `SplObserver`. El
**sujeto** las implementa tal cual:

```php
final class ReadingFeed implements SplSubject
{
    private SplObjectStorage $observers;

    public function attach(SplObserver $observer): void
    {
        $this->observers->attach($observer);
    }

    public function detach(SplObserver $observer): void
    {
        $this->observers->detach($observer);
    }

    public function notify(): void
    {
        foreach ($this->observers as $observer) {
            $observer->update($this);     // modelo pull: el observador pide lo que necesita
        }
    }

    public function publish(DeviceReading $reading, ?Request $request = null): void
    {
        $this->reading = $reading;
        $this->request = $request;
        $this->notify();
    }
}
```

La **fábrica** pasó de llamar a la auditoría a publicar una sola vez:

```php
// Antes (semanas 4 a 13)
AuditLogger::getInstance()->record(action: 'iot.reading.ingested', /* … */);
// y en el controlador: $this->alerts->vitalSigns()->observe($reading);

// Ahora
app(ReadingFeed::class)->publish($record, $request);
```

Las **suscripciones** viven en un solo sitio. Añadir un interesado es añadir
una línea:

```php
$this->app->scoped(ReadingFeed::class, function ($app) {
    $feed = new ReadingFeed;
    $feed->attach(new ReadingAuditObserver);
    $feed->attach(new CriticalReadingAlertObserver($app->make(CareCoordinationMediator::class)));
    $feed->attach(new VitalTrendObserver);

    return $feed;
});
```

Un **observador concreto** sólo escribe su reacción:

```php
final class VitalTrendObserver extends ReadingObserver
{
    protected function onReading(DeviceReading $reading, ReadingFeed $feed): void
    {
        $valores = /* últimas 3 lecturas del mismo LOINC del paciente */;

        VitalTrend::updateOrCreate(
            ['patient_id' => $reading->patient_id, 'loinc_code' => $reading->loinc_code],
            ['direction' => self::direction($valores), 'values' => $valores, /* … */],
        );
    }
}
```

## ¿Para qué se usa?

Para que cada lectura llegue a todos los que la necesitan, sin que el que la
registra tenga que saber quiénes son.

| Observador | Qué hace con la lectura |
|---|---|
| `ReadingAuditObserver` | La registra en `audit_logs` (`iot.reading.ingested`) |
| `CriticalReadingAlertObserver` | Se la pasa al mediador de alertas de la semana 13 |
| `VitalTrendObserver` | Recalcula si el signo vital va en subida, en bajada o estable |

La respuesta de `POST /api/device-readings` dice a quién llegó la lectura:

```json
{ "data": { "…": "…" }, "meta": { "notified": ["Auditoría", "Alertas clínicas", "Tendencias"] } }
```

En la interfaz, **Signos vitales** muestra a quién se envió cada lectura y
una tarjeta de **Tendencias por paciente** (`GET /api/vital-trends`).

## ¿Por qué tiene que ser Observer?

1. **El publicador no conoce a los suscriptores.** Una prueba lee la fábrica
   y el controlador y falla si mencionan la auditoría, el mediador o las
   tendencias.
2. **Suscripción en tiempo de ejecución.** `attach` y `detach` funcionan en
   caliente; una prueba suscribe un espía, publica, lo desuscribe y comprueba
   que no recibe la segunda lectura.
3. **Abierto a extensión.** El observador de tendencias se añadió sin tocar ni
   una línea del Factory Method; otra prueba añade un cuarto observador al
   vuelo y recibe las lecturas de la API.

### La pregunta que conviene tener contestada

**«¿Y esto no es el Mediator de la semana 13?»** Los dos desacoplan, pero de
forma distinta, y en este proyecto trabajan encadenados:

| | Observer | Mediator |
|---|---|---|
| Forma | **Uno a muchos**: un sujeto difunde | **Muchos a muchos**: los colegas hablan a través de un centro |
| ¿Hay reglas? | **No.** El sujeto avisa a todos por igual | **Sí.** «Si es crítica y toma glibenclamida, escala al médico» |
| ¿Los receptores se coordinan? | **No.** Cada observador va por su lado | **Sí.** El mediador decide cómo reaccionan unos según otros |
| En el proyecto | `ReadingFeed` difunde cada lectura | `CareCoordinationMediator` coordina las alertas |

Uno de los observadores (`CriticalReadingAlertObserver`) es justamente el
puente: recibe la difusión y se la entrega al mediador.

## Pruebas

| Prueba | Qué verifica |
|---|---|
| `ReadingObserverTest` (integración, 12) | Interfaces nativas `SplSubject`/`SplObserver`, que fábrica y controlador no conozcan observadores, difusión a los tres suscriptores, `attach`/`detach` en caliente, observador añadido al vuelo, tendencia en subida, cálculo de dirección (5 series), lecturas sin paciente |
| `DeviceReadingIngestionTest` y `ClinicalAlertMediatorTest` (existentes) | Que la auditoría y las alertas sigan funcionando igual, ahora como observadores |
