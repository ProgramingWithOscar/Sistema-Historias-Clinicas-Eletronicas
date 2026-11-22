<div align="center">

# Sistema de Historias Clínicas Electrónicas

### Informe Técnico — Parcial Práctico

**Patrones de Diseño Creacionales**

Singleton · Factory Method · Abstract Factory · Builder · Prototype

---

**Integrantes**

Oscar Eduardo Poveda Lozada

Pedro Alejandro Toloza Ahogado

---

**Asignatura**

Patrones de Diseño de Software

**Institución**

UTS — Institución Universitaria Tecnológica de Santander

19 de septiembre de 2026

</div>

<div style="page-break-after: always;"></div>

---

# Sistema Historias Clínicas Electronicas 🫆
Proyecto para la gestión de pacientes, citas, diagnósticos y tratamientos.
Integración con dispositivos IoT
Alerta de interacciones medicamentosas
Cumplimiento de normativas HIPAA/leyes de protección de datos

# Contextualización
## 1. Panorama del problema
 
El sector salud ha operado durante décadas con expedientes clínicos fragmentados: registros en papel, sistemas aislados por institución (islas de información) y procesos manuales para agendamiento, facturación y seguimiento de tratamientos. Esto genera consecuencias graves:
 
- **Errores médicos evitables**: la OMS estima que los eventos adversos por medicamentos (incluyendo interacciones farmacológicas no detectadas) son una de las diez principales causas de daño al paciente en el mundo.
- **Duplicidad de exámenes** y sobrecostos al sistema porque un prestador no accede al historial de otro.
- **Pérdida de continuidad asistencial** cuando el paciente se traslada de ciudad, cambia de EPS o requiere atención de urgencia lejos de su médico habitual.
- **Baja trazabilidad** en la adherencia a tratamientos crónicos (hipertensión, diabetes), donde el seguimiento con dispositivos IoT podría anticipar descompensaciones.
- **Riesgos de privacidad**: los datos de salud son de categoría especial y su filtración expone a los pacientes y a las instituciones a sanciones y demandas.
## 2. Marco normativo aplicable
 
### En Colombia
 
- **Ley 2015 de 2020**: crea la Historia Clínica Electrónica Interoperable (HCEI) y garantiza el acceso del paciente a su información respetando el Hábeas Data.
- **Resolución 866 de 2021** (MinSalud): reglamenta el conjunto de elementos de datos clínicos relevantes para la interoperabilidad.
- **Resolución 1888 de 2025**: adopta el Resumen Digital de Atención en Salud (RDA) como mecanismo para implementar la Interoperabilidad de la HCE a nivel nacional.
- **Resolución 1995 de 1999**: define contenidos mínimos, diligenciamiento, conservación y custodia de la historia clínica (sigue vigente).
- **Ley 1581 de 2012 y Decreto 1377 de 2013**: régimen general de protección de datos personales, con tratamiento reforzado para datos sensibles (salud).
- **Resolución 3100 de 2019**: habilitación de prestadores de servicios de salud.
### Estándares internacionales de referencia
 
- **HL7 FHIR** — estándar exigido de facto para interoperabilidad clínica; en Colombia la Resolución 866 requiere que los sistemas lo soporten junto con el conjunto mínimo de datos.
- **HIPAA** (EE.UU.) — referente global de privacidad y seguridad; útil como benchmark aunque no aplique legalmente en Colombia.
- **ISO 27799** — seguridad de la información en salud.
- **SNOMED CT, LOINC, CIE-10** — vocabularios clínicos controlados.
## 3. Justificación del proyecto
 
Un sistema de HCE moderno debe responder simultáneamente a tres presiones:
 
1. **Regulatoria**: la HCEI dejó de ser opcional en Colombia; los prestadores que no se alineen enfrentan riesgos de habilitación y acreditación.
2. **Clínica**: reducir errores mediante soporte a la decisión (alertas de interacciones medicamentosas, alergias, dosis) y aprovechar señales de dispositivos IoT (glucómetros, tensiómetros, oxímetros, wearables) para monitoreo remoto y alertas tempranas.
3. **Operacional**: unificar gestión de pacientes, agendamiento, diagnósticos, tratamientos y facturación en una sola plataforma con trazabilidad de auditoría.

# Objetivos

## Objetivo general

Desarrollar un Sistema de Historias Clínicas Electrónicas que centralice la gestión de pacientes, citas, diagnósticos y tratamientos, integrando el monitoreo remoto con dispositivos IoT y el soporte a la decisión clínica, bajo los estándares de interoperabilidad (HL7 FHIR) y las exigencias de protección de datos sensibles establecidas por la normativa colombiana (Ley 2015 de 2020, Ley 1581 de 2012) y referentes internacionales como HIPAA e ISO 27799.

## Objetivos específicos

1. **Unificar el expediente clínico y su trazabilidad.** Implementar los módulos de gestión de pacientes, agendamiento, diagnósticos y tratamientos sobre un registro único, con auditoría centralizada de todos los accesos y modificaciones a la historia clínica, conforme a la Resolución 1995 de 1999 y la HCEI.

2. **Integrar la ingesta normalizada de dispositivos IoT.** Construir un módulo capaz de recibir lecturas de equipos heterogéneos (glucómetros, tensiómetros, oxímetros) y convertirlas en observaciones clínicas estandarizadas con código LOINC, valor, unidad y severidad, exportables a HL7 FHIR según la Resolución 866 de 2021, de forma extensible a nuevos dispositivos sin modificar el código existente.

3. **Incorporar soporte a la decisión y control de acceso.** Desarrollar un motor de alertas de interacciones medicamentosas y fármaco-alergia, junto con la autenticación y autorización por rol (médico, enfermero, administrativo), para reducir eventos adversos evitables y garantizar el tratamiento reforzado que exige el manejo de datos sensibles de salud.

## Patrón de Diseño: Singleton

### ¿Por qué Singleton en este proyecto?

En un Sistema de Historias Clínicas Electrónicas hay componentes que *deben existir en una única instancia* dentro de la aplicación, porque múltiples instancias generarían inconsistencias, condiciones de carrera o violaciones de las normativas de auditoría y seguridad (Res. 1995/1999, Ley 1581/2012, ISO 27799).

### Casos de uso concretos

*1. Conexión a la base de datos clínica*
Un único punto de acceso a la base de datos evita conexiones duplicadas descontroladas, centraliza el pool de conexiones y facilita el control transaccional cuando se registran diagnósticos, tratamientos o eventos IoT en tiempo real.

*2. Gestor de auditoría / logging clínico*
La trazabilidad exigida por la HCEI (Ley 2015 de 2020) requiere que *todos* los accesos y modificaciones a una historia clínica queden registrados de forma centralizada y cronológicamente consistente. Si existieran múltiples instancias del logger, se podrían perder o desordenar eventos críticos para una auditoría.

*3. Motor de reglas de interacciones medicamentosas*
El componente que valida interacciones fármaco-fármaco o fármaco-alergia debe cargar una única vez el catálogo de reglas (basado en vocabularios como SNOMED CT o bases de interacciones) y mantenerlo en memoria. Instanciarlo múltiples veces desperdiciaría recursos y podría generar respuestas inconsistentes ante la misma consulta.

*4. Gestor de configuración global*
Parámetros como las credenciales de integración con dispositivos IoT, endpoints de FHIR, o llaves de cifrado para datos sensibles deben leerse de un solo lugar consistente, evitando que distintos módulos trabajen con configuraciones desincronizadas.

*5. Gestor de sesión/autenticación*
Para cumplir con el control de acceso exigido por la protección de datos sensibles de salud, conviene centralizar la validación de sesiones activas y permisos por rol (médico, enfermero, administrativo) en un único componente.

### Semana 3 - PATRON DE DISEÑO SINGLETON

## Link de video explicativo: https://drive.google.com/file/d/15UcTiR7eaimJ0NZa0y0N0Fs_M6TaDz42/view?usp=sharing

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class AuditLogger {
        -instance AuditLogger
        -requestId string
        -sequence int
        -__construct() void
        +getInstance() AuditLogger
        -__clone() void
        +__wakeup() void
        +resetInstance() void
        +requestId() string
        +eventCount() int
        +record(action, outcome, actorId, subjectType, subjectId, metadata, request) AuditLog
    }

    class AuditOutcome {
        <<enumeration>>
        Success
        Failure
        Denied
        +label() string
    }

    class AuditLog {
        <<Eloquent>>
        +request_id string
        +sequence int
        +action string
        +outcome AuditOutcome
        +metadata array
        +actor() BelongsTo
    }

    class AuthController {
        <<cliente>>
    }
    class DeviceReadingFactory {
        <<cliente>>
    }
    class ClinicalRecordExporter {
        <<cliente>>
    }
    class ClinicalEncounterController {
        <<cliente>>
    }

    AuditLogger --> AuditLog : persiste eventos
    AuditLog --> AuditOutcome : clasifica

    AuthController ..> AuditLogger : getInstance()
    DeviceReadingFactory ..> AuditLogger : getInstance()
    ClinicalRecordExporter ..> AuditLogger : getInstance()
    ClinicalEncounterController ..> AuditLogger : getInstance()
```

`instance`, `getInstance()` y `resetInstance()` son **estáticos**. Las tres
puertas de entrada están cerradas a propósito: `__construct()` y `__clone()` son
privados y `__wakeup()` lanza excepción, de modo que no hay forma de obtener una
segunda instancia ni por `new`, ni por `clone`, ni deserializando.

Nótese que ningún cliente recibe el logger por inyección: todos lo piden con
`getInstance()`, que es justo lo que garantiza que `requestId` y `sequence` sean
los mismos para toda la petición.

## ¿ Donde de usa ?

> **Implementación:** el patron singleton está implementado en la clase `AuditLogger`
> (`backend/app/Support/Audit/AuditLogger.php`) y se usa desde `AuthController`.

Extracto de `backend/app/Support/Audit/AuditLogger.php`:

```php
final class AuditLogger
{
    /** Única instancia viva del logger en el proceso. */
    private static ?self $instance = null;

    /** Correlativo compartido por todos los eventos de una misma petición. */
    private readonly string $requestId;

    /** Orden monotónico de los eventos; sólo tiene sentido si la instancia es única. */
    private int $sequence = 0;

    /** Privado: nadie fuera de la clase puede hacer `new AuditLogger()`. */
    private function __construct()
    {
        $this->requestId = (string) Str::uuid();
    }

    /** Único punto de acceso a la instancia. */
    public static function getInstance(): self
    {
        return self::$instance ??= new self;
    }

    /** Bloquea la clonación: `clone $logger` crearía una segunda instancia. */
    private function __clone(): void {}

    /** Bloquea la deserialización, la otra vía para duplicar la instancia. */
    public function __wakeup(): void
    {
        throw new \LogicException('AuditLogger es un Singleton y no puede deserializarse.');
    }
}
```

Y así lo consume `AuthController`, sin instanciarlo ni recibirlo por inyección:

```php
$audit = AuditLogger::getInstance();

$audit->record(
    action: 'auth.login.succeeded',
    actorId: $user->id,
    subjectType: User::class,
    subjectId: $user->id,
    request: $request,
);
```

## ¿Para qué se usa?

Para que *todos* los accesos y cambios sobre una historia clínica se registren a
través de un único componente. Hoy audita el flujo de autenticación
(`auth.login.succeeded`, `auth.login.failed`, `auth.logout`, `auth.session.read`)
y guarda cada evento en la tabla `audit_logs`.

## ¿Por qué tiene que ser Singleton?

Porque el logger mantiene dos datos que sólo son correctos si existe una sola
instancia en toda la petición:

- `requestId`: identificador que agrupa todos los eventos de una misma atención.
- `sequence`: contador que da el orden cronológico de esos eventos.
## Pruebas del patrón Singleton

```bash
cd backend
php artisan test --filter="AuditLoggerSingletonTest|AuthAuditTest"
```

**`tests/Unit/AuditLoggerSingletonTest.php`** — la mecánica del patrón

| Prueba | Qué garantiza |
|---|---|
| Devuelve siempre la misma instancia | `getInstance()` nunca crea una segunda instancia |
| El constructor es privado | No se puede esquivar el patrón con `new AuditLogger()` |
| No puede clonarse | `clone` está bloqueado: sería la segunda vía de duplicación |
| No puede deserializarse | `__wakeup()` lanza excepción: la tercera vía, también cerrada |
| El contenedor resuelve la misma instancia que `getInstance` | Ni siquiera la inyección de dependencias de Laravel rompe la unicidad |
| Comparte `requestId` y secuencia entre llamadas desacopladas | Dos módulos que no se conocen escriben en el mismo correlativo |

**`tests/Feature/AuthAuditTest.php`** — el patrón en uso real

| Prueba | Qué garantiza |
|---|---|
| Un login exitoso queda auditado | El evento llega a `audit_logs` con su actor |
| Un login fallido queda auditado sin la contraseña | Se traza el intento sin filtrar credenciales |
| El logout cierra la sesión y queda auditado | El cierre también deja rastro |

**Resultado**

```
Tests:    9 passed (28 assertions)
```

---

## Patrón de Diseño: Factory Method

### ¿Por qué Factory Method en este proyecto?

El módulo de **monitoreo remoto con dispositivos IoT** recibe lecturas de equipos
heterogéneos —glucómetros, tensiómetros, oxímetros— cada uno con su propio
formato, sus propias unidades y sus propios rangos de alarma. El sistema, en
cambio, necesita almacenar y exportar siempre lo mismo: una observación clínica
normalizada con su código LOINC, su valor, su unidad y su criticidad, como exige
la Resolución 866 de 2021 para la interoperabilidad de la HCE.

El tipo de dispositivo llega dentro del JSON de la petición, es decir, **sólo se
conoce en tiempo de ejecución**, de modo que la creación del objeto no puede
fijarse con un `new` en el código. Ése es exactamente el problema que resuelve el
Factory Method: una clase creadora define el flujo de ingesta y delega en sus
subclases la decisión de qué producto concreto instanciar.

### Casos de uso concretos

*1. Normalización de lecturas de dispositivos IoT (implementado)*
Cada fábrica traduce el payload de su equipo al producto `ClinicalReading`, con
su código LOINC y su interpretación clínica. Dar de alta un termómetro o una
báscula es añadir una subclase, sin tocar el controlador ni la base de datos.

*2. Exportación de la historia clínica*
Un `ClinicalExportFactory` con variantes FHIR, PDF y RDA (Res. 1888 de 2025)
resuelve el formato de salida según lo que pida el prestador receptor.

*3. Notificación de alertas críticas*
El canal por el que se avisa una hipoxemia o una crisis hipertensiva (SMS, push,
correo, integración con el sistema de urgencias) depende de la configuración de
la institución y del turno, otro dato conocido sólo en runtime.

### Semana 4 - PATRON DE DISEÑO FACTORY METHOD

## Link de video explicativo: https://drive.google.com/file/d/1lFiXxtjQ45YPVZPrdQzlTTKG5lYu10HB/view?usp=sharing

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class DeviceReadingFactory {
        <<abstract>>
        +ingest(payload, patientId, request) DeviceReading
        #makeReading(payload) ClinicalReading
        +deviceType() string
        +payloadRules() array
        -validate(payload) void
    }

    class GlucometerFactory {
        +deviceType() string
        +payloadRules() array
        #makeReading(payload) ClinicalReading
    }
    class SphygmomanometerFactory {
        +deviceType() string
        +payloadRules() array
        #makeReading(payload) ClinicalReading
    }
    class PulseOximeterFactory {
        +deviceType() string
        +payloadRules() array
        #makeReading(payload) ClinicalReading
    }

    class ClinicalReading {
        <<interface>>
        +loincCode() string
        +display() string
        +value() float
        +unit() string
        +severity() ReadingSeverity
        +components() array
    }

    class GlucoseReading {
        -mgPerDl float
        -fasting bool
    }
    class BloodPressureReading {
        -systolic float
        -diastolic float
        -pulse int
    }
    class OxygenSaturationReading {
        -spo2 float
        -pulse int
    }

    class ReadingSeverity {
        <<enumeration>>
        Normal
        Warning
        Critical
        +label() string
        +requiresAttention() bool
    }

    class DeviceReadingFactoryResolver {
        -FACTORIES array
        +for(deviceType) DeviceReadingFactory
        +supportedDevices() array
    }

    class DeviceReadingController {
        <<cliente>>
        +store(request) JsonResponse
    }

    DeviceReadingFactory <|-- GlucometerFactory
    DeviceReadingFactory <|-- SphygmomanometerFactory
    DeviceReadingFactory <|-- PulseOximeterFactory

    ClinicalReading <|.. GlucoseReading
    ClinicalReading <|.. BloodPressureReading
    ClinicalReading <|.. OxygenSaturationReading

    DeviceReadingFactory ..> ClinicalReading : makeReading() devuelve
    GlucometerFactory ..> GlucoseReading : crea
    SphygmomanometerFactory ..> BloodPressureReading : crea
    PulseOximeterFactory ..> OxygenSaturationReading : crea

    ClinicalReading ..> ReadingSeverity : interpreta
    DeviceReadingFactoryResolver ..> DeviceReadingFactory : elige en runtime
    DeviceReadingController ..> DeviceReadingFactoryResolver : for(device_type)
```

La línea punteada de `DeviceReadingFactory` a `ClinicalReading` es la clave: el
creador depende de la **abstracción** del producto, nunca de las clases
concretas. Quien decide cuál instanciar es cada subclase en `makeReading()`, el
método fábrica.

`ingest()` es `final` y `makeReading()` es abstracto: el flujo lo fija la
superclase, la elección del producto la delega.

## ¿ Donde de usa ?

> **Implementación:** el patron factory method está implementado en la clase
> `DeviceReadingFactory` (`backend/app/Support/Iot/DeviceReadingFactory.php`),
> sus tres subclases (`GlucometerFactory`, `SphygmomanometerFactory`,
> `PulseOximeterFactory`) y el producto `ClinicalReading`
> (`backend/app/Support/Iot/Readings/ClinicalReading.php`). Se usa desde
> `DeviceReadingController`.

Extracto de `backend/app/Support/Iot/DeviceReadingFactory.php`:

```php
abstract class DeviceReadingFactory
{
    /** EL MÉTODO FÁBRICA: la superclase sabe *que* necesita una lectura, pero no *cuál*. */
    abstract protected function makeReading(array $payload): ClinicalReading;

    /** Identificador del dispositivo tal como llega en la petición. */
    abstract public function deviceType(): string;

    /** Reglas de validación del payload crudo, propias de cada dispositivo. */
    abstract public function payloadRules(): array;

    /** Plantilla del flujo: idéntica para todos los dispositivos, por eso es `final`. */
    final public function ingest(array $payload, ?int $patientId = null, ?Request $request = null): DeviceReading
    {
        $this->validate($payload);

        $reading = $this->makeReading($payload);   // ← delegación a la subclase

        $record = DeviceReading::create([
            'device_type' => $this->deviceType(),
            'loinc_code'  => $reading->loincCode(),
            'value'       => $reading->value(),
            'unit'        => $reading->unit(),
            'severity'    => $reading->severity(),
            'components'  => $reading->components(),
            'patient_id'  => $patientId,
        ]);

        // Reutiliza el Singleton de auditoría: la lectura entra en la historia clínica.
        AuditLogger::getInstance()->record(
            action: 'iot.reading.ingested',
            subjectType: DeviceReading::class,
            subjectId: $record->id,
            metadata: ['device_type' => $this->deviceType(), 'severity' => $reading->severity()->value],
            request: $request,
        );

        return $record;
    }
}
```

Cada creador concreto implementa sólo lo que le distingue:

```php
final class GlucometerFactory extends DeviceReadingFactory
{
    public function deviceType(): string { return 'glucometer'; }

    public function payloadRules(): array
    {
        return [
            'mg_dl'   => ['required', 'numeric', 'between:10,900'],
            'fasting' => ['sometimes', 'boolean'],
        ];
    }

    protected function makeReading(array $payload): ClinicalReading
    {
        return new GlucoseReading(
            mgPerDl: (float) $payload['mg_dl'],
            fasting: (bool) ($payload['fasting'] ?? false),
        );
    }
}
```

Y así lo consume `DeviceReadingController`, sin instanciar ninguna lectura ni
conocer un solo umbral clínico:

```php
$factory = $this->resolver->for($request->string('device_type')->toString());

$reading = $factory->ingest(
    payload: $request->array('payload'),
    patientId: $request->integer('patient_id') ?: $request->user()?->id,
    request: $request,
);
```

## ¿Para qué se usa?

Para convertir el payload crudo de cualquier dispositivo IoT en una observación
clínica normalizada —código LOINC, valor, unidad y severidad— que pueda guardarse
en una sola tabla (`device_readings`) y exportarse a HL7 FHIR, como exige la
Resolución 866 de 2021. Hoy atiende tres dispositivos (`glucometer`,
`sphygmomanometer`, `pulse_oximeter`) a través de los endpoints
`POST /api/device-readings`, `GET /api/device-readings` y `GET /api/devices`, y
cada ingesta queda auditada con la acción `iot.reading.ingested`.

## ¿Por qué tiene que ser Factory Method?

Porque el objeto a crear se decide con un dato que sólo existe en tiempo de
ejecución y cada variante trae consigo reglas que no deben mezclarse:

- `device_type` llega dentro del JSON del equipo, así que no hay forma de fijar
  un `new` en el código.
- Cada dispositivo valida distinto: que la diastólica no supere a la sistólica
  sólo aplica al tensiómetro; que 150 mg/dL sea normal tras comer pero elevado en
  ayunas sólo aplica a la glucemia —y en ese caso hasta el código LOINC cambia.

Sin el patrón, toda esa lógica sería un `match` gigante en el controlador que
crecería con cada equipo nuevo. Con él, añadir un termómetro es escribir
`ThermometerFactory` más `TemperatureReading` y registrar una línea en el
resolver: el controlador, la ruta, el modelo y la migración no se tocan
(principio abierto/cerrado).

Además, `ingest()` se declara `final` a propósito: si una subclase pudiera
reescribir el flujo, podría saltarse el registro de auditoría que exige la
trazabilidad de la HCEI (Ley 2015 de 2020).

## Pruebas del patrón Factory Method

```bash
cd backend
php artisan test --filter="DeviceReadingFactoryTest|DeviceReadingIngestionTest"
```

**`tests/Unit/DeviceReadingFactoryTest.php`** — la mecánica del patrón

| Prueba | Qué garantiza |
|---|---|
| El creador es abstracto y el método fábrica también | La superclase no puede instanciarse ni decidir el producto |
| El flujo de ingesta es `final` y no puede sobreescribirse | Ninguna subclase puede saltarse la auditoría obligatoria |
| Cada creador concreto devuelve su propio producto | `GlucometerFactory` → `GlucoseReading`, y así las tres |
| Todos los productos cumplen el mismo contrato | El creador puede tratarlos sin saber cuál es |
| El resolver entrega el creador que corresponde | La elección en runtime funciona |
| El resolver rechaza un dispositivo desconocido | Un equipo no soportado falla con error de validación |
| La glucemia interpreta el ayuno en sus umbrales | 150 mg/dL es normal tras comer y elevado en ayunas: la regla vive en el producto |
| Cada producto clasifica su criticidad (8 casos) | Normal, hipoglucemia severa, hiperglucemia, hipertensión, crisis, hipoxemia… |

**`tests/Feature/DeviceReadingIngestionTest.php`** — el patrón en uso real

| Prueba | Qué garantiza |
|---|---|
| Ingesta de glucómetro, tensiómetro y oxímetro | Los tres dispositivos entran por la misma ruta |
| Cada dispositivo produce una lectura distinta por la misma ruta | Un solo endpoint, tres productos distintos |
| Rechaza un dispositivo no soportado | Error 422 controlado |
| Cada fábrica valida el payload de su propio dispositivo | Las reglas no se mezclan entre equipos |
| Toda ingesta queda auditada por el Singleton | Los dos patrones trabajan juntos |
| Lista las lecturas y los dispositivos soportados | El catálogo sale del resolver |
| La ingesta exige autenticación | Sin sesión no se escribe en la historia |

**Resultado**

```
Tests:    24 passed (74 assertions)
```

---

## Semana 5 - Patrón de Diseño: Abstract Factory

## Link de video explicativo: https://drive.google.com/file/d/1jGST-W9NMR7NJD-gtrFAcefyexD3cucY/view?usp=sharing

### ¿Por qué Abstract Factory en este proyecto?

El objetivo central del sistema es la **interoperabilidad de la historia
clínica**: que un paciente atendido en otra ciudad, en otra EPS o en una
urgencia lejos de su médico habitual llegue con su historia completa. Eso
significa exportar la misma información en formatos distintos según quién la
reciba —HL7 FHIR R4 para el nodo nacional (Res. 866 de 2021), el Resumen Digital
de Atención para el MinSalud (Res. 1888 de 2025), un conjunto disociado para
investigación (Ley 1581 de 2012)—.

Y aquí aparece un problema que el Factory Method no resuelve: **un formato no es
un objeto, es una familia de objetos**. Exportar en FHIR no significa crear un
recurso `Patient`; significa crear un `Patient`, unas `Observation` que lo
referencien como FHIR espera y un `Bundle` que las envuelva. Los tres tienen que
venir del mismo estándar. Un `Patient` de FHIR dentro del envoltorio del RDA
produce un documento que el receptor rechaza; y un paciente identificado dentro
de un dataset que se declara anonimizado es, directamente, una violación del
tratamiento de datos sensibles.

Ése es exactamente el problema del Abstract Factory: no es "no sé qué objeto
crear", es **"no puedo permitir que se mezclen objetos de familias distintas"**.

### Casos de uso concretos

*1. Exportación de la historia clínica por estándar (implementado)*
Cada fábrica produce la terna completa —serializador de paciente, serializador
de observaciones y sobre del documento— del estándar que pide el receptor.
Añadir CDA o HL7 v2 es escribir una fábrica nueva con sus tres productos.

*2. Canales de notificación de alertas críticas*
Una institución que usa Twilio necesita a la vez el emisor SMS, la plantilla SMS
y el registro de entrega de Twilio; otra que usa el sistema de urgencias local
necesita los tres suyos. Mezclar la plantilla de un proveedor con el emisor de
otro no compila un mensaje válido.

*3. Perfiles de cifrado y custodia de datos sensibles*
El almacenamiento en producción, en el entorno de pruebas y en el nodo de
investigación exigen cada uno su propia terna de cifrador, gestor de llaves y
política de retención (ISO 27799). Una llave de producción con la retención de
pruebas borraría historias que la Res. 1995 de 1999 obliga a conservar.

### PATRON DE DISEÑO ABSTRACT FACTORY

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ClinicalExchangeFactory {
        <<interface>>
        +standard() ExchangeStandard
        +createPatientSerializer() PatientSerializer
        +createObservationSerializer() ObservationSerializer
        +createEnvelope() ExchangeEnvelope
    }

    class FhirR4ExchangeFactory
    class RdaExchangeFactory
    class AnonymizedExchangeFactory

    class PatientSerializer {
        <<interface>>
        +serialize(patient) array
        +reference(patient) string
    }
    class ObservationSerializer {
        <<interface>>
        +serialize(reading, patientReference) array
    }
    class ExchangeEnvelope {
        <<interface>>
        +assemble(patient, observations, generatedAt) array
        +mediaType() string
        +filename(generatedAt) string
    }

    class FhirPatientSerializer
    class FhirObservationSerializer
    class FhirBundleEnvelope

    class RdaPatientSerializer
    class RdaObservationSerializer
    class RdaDocumentEnvelope

    class AnonymizedPatientSerializer
    class AnonymizedObservationSerializer
    class AnonymizedDatasetEnvelope

    class ExchangeStandard {
        <<enumeration>>
        FhirR4
        Rda
        Anonymized
        +label() string
        +legalBasis() string
        +identifiesPatient() bool
    }

    class ClinicalExchangeFactoryResolver {
        +for(standard) ClinicalExchangeFactory
        +supportedStandards() array
        +catalog() array
    }

    class ClinicalRecordExporter {
        <<cliente>>
        -factory ClinicalExchangeFactory
        +export(patient, request, limit) array
    }

    ClinicalExchangeFactory <|.. FhirR4ExchangeFactory
    ClinicalExchangeFactory <|.. RdaExchangeFactory
    ClinicalExchangeFactory <|.. AnonymizedExchangeFactory

    PatientSerializer <|.. FhirPatientSerializer
    PatientSerializer <|.. RdaPatientSerializer
    PatientSerializer <|.. AnonymizedPatientSerializer

    ObservationSerializer <|.. FhirObservationSerializer
    ObservationSerializer <|.. RdaObservationSerializer
    ObservationSerializer <|.. AnonymizedObservationSerializer

    ExchangeEnvelope <|.. FhirBundleEnvelope
    ExchangeEnvelope <|.. RdaDocumentEnvelope
    ExchangeEnvelope <|.. AnonymizedDatasetEnvelope

    FhirR4ExchangeFactory ..> FhirPatientSerializer : crea
    FhirR4ExchangeFactory ..> FhirObservationSerializer : crea
    FhirR4ExchangeFactory ..> FhirBundleEnvelope : crea

    RdaExchangeFactory ..> RdaPatientSerializer : crea
    RdaExchangeFactory ..> RdaObservationSerializer : crea
    RdaExchangeFactory ..> RdaDocumentEnvelope : crea

    AnonymizedExchangeFactory ..> AnonymizedPatientSerializer : crea
    AnonymizedExchangeFactory ..> AnonymizedObservationSerializer : crea
    AnonymizedExchangeFactory ..> AnonymizedDatasetEnvelope : crea

    ClinicalExchangeFactory ..> ExchangeStandard : identifica familia
    ClinicalExchangeFactoryResolver ..> ClinicalExchangeFactory : elige en runtime
    ClinicalRecordExporter --> ClinicalExchangeFactory : usa
    ClinicalRecordExporter ..> PatientSerializer : usa
    ClinicalRecordExporter ..> ObservationSerializer : usa
    ClinicalRecordExporter ..> ExchangeEnvelope : usa
```

Se ven las **tres columnas de productos** —paciente, observaciones y sobre— y las
**tres filas de familias** —FHIR, RDA y anonimizada—. Cada fábrica concreta crea
exactamente una pieza de cada columna, y ésa es la garantía del patrón: al pedir
los tres productos a la misma fábrica, las piezas de dos familias distintas no
pueden mezclarse.

`ClinicalRecordExporter` sólo conoce las cuatro interfaces de la izquierda: no
nombra ni una sola clase concreta.

## ¿ Donde de usa ?

> **Implementación:** el patrón abstract factory está implementado en la interfaz
> `ClinicalExchangeFactory` (`backend/app/Support/Interop/Contracts/ClinicalExchangeFactory.php`),
> sus tres fábricas concretas (`FhirR4ExchangeFactory`, `RdaExchangeFactory`,
> `AnonymizedExchangeFactory`) y los tres productos abstractos
> (`PatientSerializer`, `ObservationSerializer`, `ExchangeEnvelope`). El cliente
> es `ClinicalRecordExporter` y se usa desde `ClinicalExportController`.

Extracto de `backend/app/Support/Interop/Contracts/ClinicalExchangeFactory.php`:

```php
interface ClinicalExchangeFactory
{
    /** Estándar que representa esta familia. */
    public function standard(): ExchangeStandard;

    /** Crea el producto A de la familia. */
    public function createPatientSerializer(): PatientSerializer;

    /** Crea el producto B de la familia. */
    public function createObservationSerializer(): ObservationSerializer;

    /** Crea el producto C de la familia. */
    public function createEnvelope(): ExchangeEnvelope;
}
```

Cada fábrica concreta se limita a declarar su familia completa:

```php
final class FhirR4ExchangeFactory implements ClinicalExchangeFactory
{
    public function standard(): ExchangeStandard
    {
        return ExchangeStandard::FhirR4;
    }

    public function createPatientSerializer(): PatientSerializer
    {
        return new FhirPatientSerializer;      // recurso Patient
    }

    public function createObservationSerializer(): ObservationSerializer
    {
        return new FhirObservationSerializer;  // recurso Observation
    }

    public function createEnvelope(): ExchangeEnvelope
    {
        return new FhirBundleEnvelope;         // Bundle type=document
    }
}
```

Y así lo consume el cliente `ClinicalRecordExporter`, que arma la historia
exportable sin nombrar ni una sola vez FHIR, RDA ni anonimización:

```php
// Los tres productos se piden a la MISMA fábrica: ahí está la garantía.
$patientSerializer     = $this->factory->createPatientSerializer();
$observationSerializer = $this->factory->createObservationSerializer();
$envelope              = $this->factory->createEnvelope();

$reference = $patientSerializer->reference($patient);

$observations = DeviceReading::where('patient_id', $patient->id)->get()
    ->map(fn (DeviceReading $r) => $observationSerializer->serialize($r, $reference))
    ->all();

$document = $envelope->assemble(
    patient: $patientSerializer->serialize($patient),
    observations: $observations,
    generatedAt: $generatedAt,
);
```

El controlador sólo elige la familia con el estándar que llega en la petición:

```php
$factory = $this->resolver->for($request->string('standard')->toString());

$export = (new ClinicalRecordExporter($factory))->export(
    patient: $patient,
    request: $request,
);
```

## ¿Para qué se usa?

Para exportar la historia clínica de un paciente —sus datos de identificación
más las lecturas IoT que normalizó el Factory Method— en el estándar que exija
el destinatario, garantizando que el documento resultante es internamente
coherente. Hoy produce tres familias completas a través de los endpoints
`POST /api/clinical-exports` y `GET /api/exchange-standards`:

| Estándar | Paciente | Observaciones | Sobre |
|---|---|---|---|
| `fhir_r4` (Res. 866 de 2021) | recurso `Patient` con `identifier` nacional | recurso `Observation` con LOINC, UCUM e `interpretation` HL7 | `Bundle` de tipo `document` |
| `rda` (Res. 1888 de 2025) | bloque `paciente` con tipo y número de documento | `hallazgos` en español con la severidad traducida | envoltorio con el prestador y su código de habilitación |
| `anonymized` (Ley 1581 de 2012) | seudónimo con sal y grupo etario en quinquenios | registros sin fecha exacta: sólo el mes | dataset que declara finalidad y base legal |

Cada exportación queda auditada por el Singleton con la acción
`hce.export.generated`, porque toda salida de información clínica debe poder
trazarse (Ley 2015 de 2020).

## ¿Por qué tiene que ser Abstract Factory?

Porque los productos **no son independientes entre sí**, y ésa es justo la
diferencia con el Factory Method que ya usa el módulo IoT:

- El Factory Method resuelve *un* producto: dado un `device_type`, qué
  `ClinicalReading` instanciar.
- El Abstract Factory resuelve *un conjunto*: dado un `standard`, qué tres
  serializadores usar **juntos**.

La consistencia de la familia no es un detalle estético, es un requisito legal y
funcional:

- La referencia con la que la observación apunta al paciente la produce el
  serializador de paciente de esa misma familia (`Patient/12` en FHIR,
  `CC-52847391` en el RDA, `SUJ-a3f9…` en el dataset). Cruzarlas rompe el
  documento.
- La anonimización es una propiedad del documento **entero**, no de una pieza:
  no basta con ocultar el nombre si las observaciones conservan la fecha exacta
  de medición, ni con agrupar la edad si el sobre no declara la base legal del
  tratamiento. Al venir los tres productos de `AnonymizedExchangeFactory`, esa
  garantía la sostiene el sistema de tipos y no la memoria del programador. La
  prueba `la_exportacion_anonimizada_no_publica_ningun_dato_identificable`
  verifica precisamente eso sobre el JSON completo.

Sin el patrón, el exportador tendría un `match` por estándar en cada uno de los
tres pasos —tres puntos distintos donde equivocarse— y nada impediría combinar
mal las piezas. Con él, añadir un formato nuevo (CDA, HL7 v2, PDF firmado) es
escribir una fábrica con sus tres productos y registrar una línea en
`ClinicalExchangeFactoryResolver`: el exportador, el controlador y la ruta no se
tocan (principio abierto/cerrado).

## Pruebas del patrón Abstract Factory

```bash
cd backend
php artisan test --filter="ClinicalExchangeFactoryTest|ClinicalExportTest"
```

**`tests/Unit/ClinicalExchangeFactoryTest.php`** — la mecánica del patrón

| Prueba | Qué garantiza |
|---|---|
| Cada fábrica concreta entrega la familia completa de su estándar | Las tres fábricas devuelven sus tres productos propios |
| Todas las familias cumplen los mismos contratos abstractos (3 casos) | El cliente puede usarlas sin conocerlas |
| Ninguna familia comparte productos con otra | Si dos familias compartieran un objeto, mezclarlas sería posible |
| El resolver entrega la fábrica del estándar pedido | La elección en runtime funciona |
| El resolver rechaza un estándar desconocido | Un formato no soportado falla controladamente |
| Cada sobre declara su propio media type | El `Bundle` de FHIR no se publica como JSON genérico |

**`tests/Feature/ClinicalExportTest.php`** — el patrón en uso real

| Prueba | Qué garantiza |
|---|---|
| Exporta la historia como `Bundle` de FHIR | Documento válido con LOINC, UCUM e interpretación HL7 |
| La observación de FHIR apunta al paciente de su misma familia | **Consistencia de familia**: la referencia la produce el serializador hermano |
| Exporta la historia como Resumen Digital de Atención | El RDA no usa recursos FHIR en ningún nivel |
| La exportación anonimizada no publica ningún dato identificable | Se verifica sobre el **JSON completo**, no sólo sobre el bloque del sujeto |
| El seudónimo es estable entre exportaciones | Permite estudios longitudinales sin ser reversible |
| El mismo paciente produce documentos distintos según la familia | Misma entrada, estructuras incompatibles entre sí |
| Rechaza un estándar no soportado | Error 422 controlado |
| Cada exportación queda auditada | Toda salida de información clínica se traza |
| Lista las familias disponibles | El catálogo sale del resolver |
| La exportación requiere sesión | Sin autenticación no se extrae la historia |

**Resultado**

```
Tests:    18 passed (76 assertions)
```

---

## Patrón de Diseño: Builder

### ¿Por qué Builder en este proyecto?

La **nota de atención clínica** es el artefacto central de todo el sistema: lo
que el médico escribe cada vez que atiende a alguien. Y es un objeto difícil de
construir por tres razones a la vez.

Primera, **tiene muchas partes**: identificación del paciente y del profesional,
fecha y hora, motivo de consulta, enfermedad actual, antecedentes, examen
físico, signos vitales, diagnósticos CIE-10, plan de manejo, prescripciones,
triaje, próxima cita. Un constructor con quince argumentos —la mitad `null`— es
inmanejable y nadie recuerda el orden.

Segunda, **no todas las partes aplican siempre**: una urgencia exige triaje y
signos vitales; un control ambulatorio exige antecedentes y próxima cita; una
teleconsulta no puede tener examen físico, porque el paciente no está presente y
consignar una exploración que no ocurrió es falsear la historia clínica.

Tercera, y la más importante, **una nota incompleta no puede existir**. La
Resolución 1995 de 1999 fija un contenido mínimo obligatorio, y la Ley 2015 de
2020 exige que la historia sea íntegra y no enmendable. Con setters públicos
tendríamos un objeto a medio llenar circulando por el sistema; con el Builder,
la nota o nace completa o no nace.

### Casos de uso concretos

*1. Nota de atención clínica (implementado)*
El builder acumula las secciones y `build()` verifica el contenido mínimo antes
de entregar una nota inmutable. Cada tipo de atención tiene su director.

*2. Consulta de búsqueda sobre la historia clínica*
Filtrar por paciente, rango de fechas, código CIE-10, profesional, servicio y
severidad son criterios opcionales y combinables: exactamente la forma de un
builder de consultas.

*3. Fórmula médica con verificación de interacciones*
Ir añadiendo medicamentos y que el `build()` final consulte el motor de
interacciones sobre el conjunto completo —no fármaco a fármaco— es el mismo
esquema: la validación pertenece al cierre, no a cada paso.

### PATRON DE DISEÑO BUILDER

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class EncounterDirector {
        <<abstract>>
        +construct(payload, patient, professional) ClinicalNote
        +type() EncounterType
        +payloadRules() array
        #assembleSpecificSections(builder, payload, patient) void
        #recentReadings(patient, limit) Collection
    }

    class EmergencyEncounterDirector {
        +type() EncounterType
        +payloadRules() array
        #assembleSpecificSections(builder, payload, patient) void
    }
    class OutpatientControlDirector {
        +type() EncounterType
        +payloadRules() array
        #assembleSpecificSections(builder, payload, patient) void
    }
    class TeleconsultationDirector {
        +type() EncounterType
        +payloadRules() array
        #assembleSpecificSections(builder, payload, patient) void
    }

    class ClinicalNoteBuilder {
        -type EncounterType
        -patientId int
        -diagnoses List~Diagnosis~
        -prescriptions List~Prescription~
        -vitalSigns array
        +ofType(type) self
        +forPatient(patient) self
        +attendedBy(professional, license) self
        +at(moment) self
        +withChiefComplaint(complaint) self
        +withPresentIllness(illness) self
        +withHistory(history) self
        +withPhysicalExam(findings) self
        +withDeviceReadings(readings) self
        +addDiagnosis(cie10, description, primary) self
        +withTreatmentPlan(plan) self
        +addPrescription(ingredient, dose, frequency, days) self
        +withTriage(level) self
        +withFollowUp(date) self
        +withMetadata(metadata) self
        +build() ClinicalNote
        -missingSections() array
    }

    class ClinicalNote {
        <<producto inmutable>>
        -__construct() void
        +type EncounterType
        +patientId int
        +diagnoses List~Diagnosis~
        +prescriptions List~Prescription~
        +triage TriageLevel
        +fromBuilder(parts) ClinicalNote
        +primaryDiagnosis() Diagnosis
        +toArray() array
    }

    class Diagnosis {
        +code string
        +description string
        +primary bool
    }
    class Prescription {
        +activeIngredient string
        +dose string
        +frequency string
        +durationDays int
    }

    class IncompleteClinicalNoteException {
        +missing array
        +render(request) JsonResponse
    }

    class EncounterDirectorResolver {
        +for(encounterType) EncounterDirector
        +supportedTypes() array
        +catalog() array
    }

    class ClinicalEncounterController {
        <<cliente>>
        +store(request) JsonResponse
    }

    EncounterDirector <|-- EmergencyEncounterDirector
    EncounterDirector <|-- OutpatientControlDirector
    EncounterDirector <|-- TeleconsultationDirector

    EncounterDirector ..> ClinicalNoteBuilder : dirige los pasos
    ClinicalNoteBuilder ..> ClinicalNote : build() entrega
    ClinicalNoteBuilder ..> IncompleteClinicalNoteException : build() aborta

    ClinicalNote "1" *-- "1..n" Diagnosis
    ClinicalNote "1" *-- "0..n" Prescription

    EncounterDirectorResolver ..> EncounterDirector : elige en runtime
    ClinicalEncounterController ..> EncounterDirectorResolver : for(encounter_type)
```

El reparto de responsabilidades se lee directo en el diagrama: el **director**
no toca el producto —sólo llama al builder—, el **builder** es el único que crea
la `ClinicalNote`, y el **producto** no conoce a ninguno de los dos.

`ClinicalNote` tiene el constructor **privado** y todas sus propiedades de sólo
lectura: la única salida del builder es `build()`, y de ahí sale una nota
completa o no sale nada (`IncompleteClinicalNoteException`).

## ¿ Donde de usa ?

> **Implementación:** el patrón builder está implementado en la clase
> `ClinicalNoteBuilder` (`backend/app/Support/Encounters/ClinicalNoteBuilder.php`),
> el producto inmutable `ClinicalNote`
> (`backend/app/Support/Encounters/ClinicalNote.php`) y los tres directores
> (`EmergencyEncounterDirector`, `OutpatientControlDirector`,
> `TeleconsultationDirector`). Se usa desde `ClinicalEncounterController`.

Extracto de `backend/app/Support/Encounters/ClinicalNoteBuilder.php`:

```php
final class ClinicalNoteBuilder
{
    /** Cada paso añade una parte y devuelve $this: interfaz fluida. */
    public function withChiefComplaint(string $complaint): self
    {
        $this->chiefComplaint = trim($complaint);

        return $this;
    }

    /** Regla de dominio, no de formato. */
    public function withPhysicalExam(string $findings): self
    {
        // En una teleconsulta el profesional no tiene al paciente delante:
        // documentar una exploración sería consignar algo que no ocurrió.
        if ($this->type !== null && ! $this->type->isInPerson()) {
            throw new LogicException(
                'No puede documentarse un examen físico en una atención no presencial.'
            );
        }

        $this->physicalExam = trim($findings);

        return $this;
    }

    /**
     * EL CIERRE: aquí está el valor real del patrón. Una nota a medio llenar
     * no llega a existir como objeto.
     */
    public function build(): ClinicalNote
    {
        $missing = $this->missingSections();

        if ($missing !== []) {
            throw new IncompleteClinicalNoteException($missing);
        }

        return ClinicalNote::fromBuilder([...]);
    }
}
```

El producto sólo se puede obtener por esa vía, porque su constructor es privado:

```php
final class ClinicalNote
{
    /** Nadie fuera de la clase puede hacer `new ClinicalNote(...)`. */
    private function __construct(
        public readonly EncounterType $type,
        public readonly int $patientId,
        // …quince partes, todas de sólo lectura
    ) {}
}
```

El director conoce la SECUENCIA; el builder, las reglas:

```php
abstract class EncounterDirector
{
    /** Pasos que sólo aplican a este tipo de atención. */
    abstract protected function assembleSpecificSections(
        ClinicalNoteBuilder $builder, array $payload, User $patient
    ): void;

    /** Secuencia común, `final` para que ninguna subclase se salte un paso. */
    final public function construct(array $payload, User $patient, User $professional): ClinicalNote
    {
        $builder = new ClinicalNoteBuilder;

        $builder->ofType($this->type())->forPatient($patient)->attendedBy(...);   // 1. encabezado
        $builder->withChiefComplaint(...)->withPresentIllness(...);               // 2. anamnesis

        $this->assembleSpecificSections($builder, $payload, $patient);            // 3. lo propio

        foreach ($payload['diagnoses'] ?? [] as $d) { $builder->addDiagnosis(...); } // 4. CIE-10
        $builder->withTreatmentPlan(...);                                         // 5. plan

        return $builder->build();                                                 // 6. cierre
    }
}
```

Y el director de teleconsulta demuestra para qué sirve tener directores: no sólo
añade secciones, también **omite** una.

```php
final class TeleconsultationDirector extends EncounterDirector
{
    protected function assembleSpecificSections(ClinicalNoteBuilder $builder, array $payload, User $patient): void
    {
        // Sin examen físico. Las cifras vienen de los dispositivos del paciente,
        // que es lo único que el profesional puede constatar a distancia.
        $builder
            ->withDeviceReadings($this->recentReadings($patient, limit: 10))
            ->withMetadata([
                'consent' => (bool) ($payload['consent'] ?? false),
                'legal_basis' => 'Resolución 2654 de 2019',
            ]);
    }
}
```

Así lo consume `ClinicalEncounterController`, sin conocer una sola sección
obligatoria:

```php
$director = $this->resolver->for($request->string('encounter_type')->toString());

$note = $director->construct(
    payload: $request->validated(),
    patient: $patient,
    professional: $request->user(),
);

$encounter = ClinicalEncounter::fromNote($note);
```

## ¿Para qué se usa?

Para armar la nota de atención paso a paso y entregarla sólo si cumple el
contenido mínimo de la historia clínica. Hoy atiende tres tipos de atención a
través de los endpoints `POST /api/clinical-encounters`,
`GET /api/clinical-encounters` y `GET /api/encounter-types`:

| Tipo | Secciones que añade su director | Qué exige el builder |
|---|---|---|
| `emergency` | triaje, examen físico, servicio, tiempo máximo de espera | triaje + signos vitales (Res. 5596 de 2015) |
| `outpatient_control` | antecedentes, próxima cita, programa | antecedentes (sin ellos no hay seguimiento) |
| `teleconsultation` | consentimiento, canal, modalidad — **nunca examen físico** | consentimiento informado (Res. 2654 de 2019) |

Los signos vitales no se transcriben a mano: el director los toma de las
lecturas que ya normalizó el Factory Method, de modo que la cifra que queda en la
historia es la que midió el equipo. Cada nota queda auditada por el Singleton con
la acción `hce.encounter.created`.

## ¿Por qué tiene que ser Builder?

Porque el problema no es *elegir* qué objeto crear —eso ya lo resuelven los dos
patrones anteriores— sino **construir uno solo que es complejo, condicional e
inmutable**:

- **Un constructor no sirve**: quince parámetros, la mayoría opcionales y
  dependientes del tipo de atención. Los constructores telescópicos son peores.
- **Los setters tampoco**: dejarían la nota mutable y permitirían que un objeto a
  medio llenar circule por el sistema. La historia clínica no se enmienda
  (Res. 1995 de 1999), así que el producto es `readonly` y su constructor
  `private`: el único camino es `build()`.
- **La validación pertenece al cierre, no a cada paso.** Sólo cuando la nota
  está completa se puede saber si falta algo, y `build()` informa de *todas* las
  secciones faltantes de una vez en lugar de morir en la primera.

La división de responsabilidades es lo que hace que esto escale:

| Pieza | Qué sabe |
|---|---|
| **Builder** | *cómo* se añade cada parte y qué es una nota válida |
| **Director** | *qué* partes lleva su tipo de atención y en qué orden |
| **Producto** | nada: sólo guarda el resultado, ya validado |

Añadir una nota de cirugía o de enfermería es escribir un director nuevo y
registrar una línea en `EncounterDirectorResolver`. El builder, el producto, el
controlador y la migración no se tocan. Y `construct()` es `final` a propósito:
si una subclase pudiera reescribir la secuencia, podría omitir los diagnósticos o
el encabezado y saltarse el contenido mínimo legal.

## Pruebas del patrón Builder

```bash
cd backend
php artisan test --filter="ClinicalNoteBuilderTest|ClinicalEncounterTest"
```

**`tests/Unit/ClinicalNoteBuilderTest.php`** — la mecánica del patrón

| Prueba | Qué garantiza |
|---|---|
| El producto sólo puede crearse desde el builder | El constructor de `ClinicalNote` es privado |
| El producto es inmutable | Todas las propiedades son `readonly` y no hay un solo *setter* |
| Cada paso devuelve el mismo builder | La interfaz fluida permite al director encadenar |
| Una nota sin contenido mínimo no llega a existir | `build()` aborta e informa de **todo** lo que falta |
| La urgencia exige triaje y signos vitales | Res. 5596 de 2015 |
| El control ambulatorio exige antecedentes | Sin ellos no hay seguimiento que auditar |
| La teleconsulta exige consentimiento | Res. 2654 de 2019 |
| No puede documentarse un examen físico en una teleconsulta | Consignar una exploración que no ocurrió falsea la historia |
| La nota completa se construye y conserva sus partes | El camino feliz entrega el producto íntegro |
| El diagnóstico principal es el marcado y no el primero | La regla vive en el producto |
| El director es abstracto y su secuencia es `final` | Ninguna subclase puede omitir un paso del esqueleto |
| El resolver entrega el director que corresponde | La elección en runtime funciona |
| El resolver rechaza un tipo de atención desconocido | Error de validación controlado |

**`tests/Feature/ClinicalEncounterTest.php`** — el patrón en uso real

| Prueba | Qué garantiza |
|---|---|
| Registra urgencias, control ambulatorio y teleconsulta | Los tres directores producen notas válidas |
| El control sin antecedentes se rechaza | El guardián actúa vía API |
| La teleconsulta rechaza el examen físico | No se ignora en silencio: quien lo envía se entera |
| La teleconsulta sin consentimiento se rechaza | Requisito legal verificado |
| Una nota sin diagnóstico se rechaza | Contenido mínimo Res. 1995 de 1999 |
| El diagnóstico debe usar un código CIE-10 válido | Vocabulario controlado |
| **Una urgencia sin signos vitales no llega a persistirse** | `build()` aborta **antes** de tocar la base de datos |
| El director no revienta ante un payload incompleto | Deja hablar a `build()` en lugar de morir en el primer hueco |
| Cada nota queda auditada | Integración con el Singleton |
| Sin `patient_id` la nota se atribuye al usuario autenticado | Comportamiento por defecto coherente con el resto |
| Lista los tipos de atención y las notas registradas | El catálogo sale del resolver |

**Resultado**

```
Tests:    28 passed (111 assertions)
```

---

## Patrón de Diseño: Prototype

### ¿Por qué Prototype en este proyecto?

Un médico de consulta externa documenta veinte o treinta controles de
hipertensión en una jornada. Todos comparten el diagnóstico (I10), el plan de
manejo, la medicación habitual y el intervalo de control; lo único que cambia es
el paciente. Rellenar los quince pasos del Builder cada vez no es sólo lento:
**es la causa principal de que las notas clínicas salgan incompletas**, porque
bajo presión asistencial se escribe lo mínimo.

La solución real que usan todas las HCE es la plantilla. Y una plantilla no es
una clase: es un **objeto ya configurado** del que se saca una copia y se ajusta.
Ése es exactamente el problema del Prototype —cuando crear el objeto desde cero
es caro o repetitivo, se clona uno existente— y trae dos consecuencias que en
una historia clínica no son teóricas:

1. **La copia tiene que ser profunda.** El `clone` de PHP es superficial: copiaría
   la plantilla pero los dos objetos seguirían compartiendo las mismas
   prescripciones. Ajustar la dosis de un paciente cambiaría entonces la
   plantilla institucional —y con ella la dosis del siguiente paciente—.
2. **La copia tiene que despersonalizarse.** Al crear una plantilla desde una
   nota real hay que descartar la anamnesis, los antecedentes y los hallazgos de
   ese paciente. Arrastrarlos es el error de *copy-forward*, una fuente
   documentada de daño al paciente y de historias que describen a quien no es.

Por eso `__clone()` se escribe a mano en lugar de dejar que PHP improvise.

### Casos de uso concretos

*1. Plantillas de atención clínica (implementado)*
El registro guarda una instancia configurada de cada motivo de consulta
frecuente y entrega copias. El médico carga una, la ajusta y el Builder sigue
validando el contenido mínimo igual que siempre.

*2. Protocolos institucionales de tratamiento*
Un protocolo de anticoagulación o de manejo de sepsis se define una vez y cada
paciente recibe una copia que se personaliza por peso, función renal o alergias,
sin que las modificaciones vuelvan al protocolo.

*3. Series de citas recurrentes*
Un paciente crónico con control trimestral durante dos años son ocho citas
idénticas salvo la fecha: se clona la cita prototipo y se desplaza el
calendario, en vez de construir ocho agendamientos desde cero.

### PATRON DE DISEÑO PROTOTYPE

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ClinicalPrototype {
        <<interface>>
        +copy() ClinicalPrototype
    }

    class EncounterTemplate {
        +SECCIONES_NO_HEREDABLES array
        -key string
        -name string
        -type EncounterType
        -chiefComplaint string
        -treatmentPlan string
        -followUpDays int
        -diagnoses List~DiagnosisDraft~
        -prescriptions List~PrescriptionDraft~
        +copy() EncounterTemplate
        +__clone() void
        +fromEncounter(encounter, key, name) EncounterTemplate
        +addDiagnosis(code, description, primary) self
        +addPrescription(ingredient, dose, frequency, days) self
        +toPayload() array
        +toArray() array
    }

    class DiagnosisDraft {
        +code string
        +description string
        +primary bool
        +toDiagnosis() Diagnosis
    }

    class PrescriptionDraft {
        +activeIngredient string
        +dose string
        +frequency string
        +durationDays int
        +adjustDose(dose) self
        +toPrescription() Prescription
    }

    class TemplateRegistry {
        -prototypes array
        +register(prototype) self
        +get(key) EncounterTemplate
        +has(key) bool
        +keys() array
        +catalog() array
        -registerBuiltIns() void
    }

    class TemplateLibrary {
        +registry() TemplateRegistry
    }

    class ClinicalTemplate {
        <<Eloquent>>
        +fromPrototype(prototype) ClinicalTemplate
        +toPrototype() EncounterTemplate
    }

    class ClinicalTemplateController {
        <<cliente>>
        +index() JsonResponse
        +draft(key) JsonResponse
        +store(request) JsonResponse
    }

    class StoreClinicalEncounterRequest {
        <<cliente>>
        #prepareForValidation() void
    }

    ClinicalPrototype <|.. EncounterTemplate : implementa

    EncounterTemplate "1" *-- "0..n" DiagnosisDraft : clonado en profundidad
    EncounterTemplate "1" *-- "0..n" PrescriptionDraft : clonado en profundidad

    TemplateRegistry "1" o-- "0..n" EncounterTemplate : guarda los originales
    TemplateLibrary ..> TemplateRegistry : compone el catalogo
    TemplateLibrary ..> ClinicalTemplate : carga las guardadas
    ClinicalTemplate ..> EncounterTemplate : rehidrata el prototipo

    ClinicalTemplateController ..> TemplateLibrary : pide copias
    StoreClinicalEncounterRequest ..> TemplateLibrary : rellena huecos
```

`SECCIONES_NO_HEREDABLES` es una constante de clase: la lista de secciones que
`fromEncounter()` descarta al clonar una nota real.

Las dos relaciones de **composición** (rombo lleno) son las que importan:
`DiagnosisDraft` y `PrescriptionDraft` pertenecen a la plantilla y mueren con
ella, por eso `__clone()` tiene que duplicarlas. La relación con
`TemplateRegistry` es en cambio una **agregación** (rombo hueco): el registro
guarda los prototipos pero no los posee en exclusiva —de hecho reparte copias—.

## ¿ Donde de usa ?

> **Implementación:** el patrón prototype está implementado en la interfaz
> `ClinicalPrototype` (`backend/app/Support/Templates/ClinicalPrototype.php`), el
> prototipo concreto `EncounterTemplate`
> (`backend/app/Support/Templates/EncounterTemplate.php`) y el registro de
> prototipos `TemplateRegistry`. Se usa desde `ClinicalTemplateController` y desde
> `StoreClinicalEncounterRequest`.

Extracto de `backend/app/Support/Templates/EncounterTemplate.php`:

```php
final class EncounterTemplate implements ClinicalPrototype
{
    /** @var list<DiagnosisDraft> */
    private array $diagnoses = [];

    /** @var list<PrescriptionDraft> */
    private array $prescriptions = [];

    /** LA OPERACIÓN DEL PATRÓN: `clone` dispara `__clone()`. */
    public function copy(): static
    {
        return clone $this;
    }

    /**
     * Gancho de copia de PHP: se ejecuta sobre el objeto YA duplicado.
     *
     * Sin este método la copia sería SUPERFICIAL y los arreglos de la copia
     * apuntarían a los MISMOS objetos que el original. Ajustar la dosis del
     * borrador cambiaría la plantilla institucional, y con ella la dosis de
     * todos los pacientes que se atiendan después.
     */
    public function __clone(): void
    {
        $this->diagnoses = array_map(
            fn (DiagnosisDraft $diagnostico) => clone $diagnostico,
            $this->diagnoses,
        );

        $this->prescriptions = array_map(
            fn (PrescriptionDraft $medicamento) => clone $medicamento,
            $this->prescriptions,
        );
    }
}
```

El registro de prototipos nunca entrega el original:

```php
final class TemplateRegistry
{
    /** @var array<string, EncounterTemplate> */
    private array $prototypes = [];

    public function get(string $key): EncounterTemplate
    {
        $prototype = $this->prototypes[$key] ?? null;

        if ($prototype === null) {
            throw ValidationException::withMessages([
                'template' => "La plantilla «{$key}» no existe.",
            ]);
        }

        // El copy() no es una optimización: es lo que impide que el catálogo
        // se corrompa la primera vez que alguien ajusta una dosis.
        return $prototype->copy();
    }
}
```

Al crear una plantilla desde una nota real, lo que **no** se copia es lo
importante:

```php
/** Secciones que NUNCA se heredan: son el relato de un paciente concreto. */
public const SECCIONES_NO_HEREDABLES = [
    'present_illness',   // la anamnesis de ESA consulta
    'history',           // los antecedentes de ESE paciente
    'physical_exam',     // los hallazgos de ESA exploración
    'vital_signs',       // las cifras de ESE momento
    'patient_id',
    'professional_license',
    'attended_at',
    'triage',            // la gravedad de ESE episodio
];
```

Y así se engancha con el Builder, sin que éste se entere de que existen
plantillas (`StoreClinicalEncounterRequest`):

```php
protected function prepareForValidation(): void
{
    $key = $this->input('template');

    if (! is_string($key) || ! $this->registry()->has($key)) {
        return;
    }

    // La copia rellena los huecos; lo que envía el profesional siempre gana.
    $this->merge([...$this->registry()->get($key)->toPayload(), ...$this->all()]);
}
```

## ¿Para qué se usa?

Para que el médico arranque la nota desde una plantilla en vez de desde una
página en blanco, sin que eso degrade ni la calidad ni la privacidad del
registro. Hoy funciona a través de los endpoints
`GET /api/encounter-templates`, `GET /api/encounter-templates/{key}/draft` y
`POST /api/encounter-templates`, más el campo opcional `template` en
`POST /api/clinical-encounters`.

El catálogo trae cuatro plantillas institucionales y admite las que guarde cada
profesional:

| Clave | Plantilla | Tipo | Diagnóstico |
|---|---|---|---|
| `hta_control` | Control de hipertensión arterial | Control ambulatorio | I10 |
| `dm2_control` | Control de diabetes mellitus tipo 2 | Control ambulatorio | E11.9 |
| `crisis_hipertensiva` | Urgencia hipertensiva | Urgencias | I16.0 |
| `tele_ira` | Teleorientación por infección respiratoria | Teleconsulta | J06.9 |

Aplicar y guardar plantillas queda auditado por el Singleton con las acciones
`hce.template.applied` y `hce.template.saved`; esta última deja constancia
explícita de qué secciones se omitieron al despersonalizar.

## ¿Por qué tiene que ser Prototype?

Porque el objeto que se necesita **ya existe configurado**, y ninguno de los
patrones creacionales anteriores resuelve eso:

- Una **fábrica** construye desde cero a partir de un tipo. Aquí no hay nada que
  decidir: la plantilla de hipertensión ya está escrita, con su diagnóstico y su
  medicación. Reconstruirla es trabajo repetido.
- El **Builder** sabe armar una nota paso a paso, pero seguiría necesitando que
  alguien le dicte los mismos quince pasos treinta veces al día.
- Sin Prototype haría falta **una subclase por motivo de consulta**:
  `ControlHipertensionFactory`, `ControlDiabetesFactory`,
  `CrisisHipertensivaFactory`… Con él, dar de alta una plantilla es registrar un
  objeto, no escribir código — y por eso el propio médico puede crear las suyas
  desde la interfaz, algo imposible si cada plantilla fuera una clase.




## Pruebas del patrón Prototype

```bash
cd backend
php artisan test --filter="EncounterTemplatePrototypeTest|ClinicalTemplateTest"
```

**`tests/Unit/EncounterTemplatePrototypeTest.php`** — la mecánica del patrón

| Prueba | Qué garantiza |
|---|---|
| La plantilla es un prototipo | Implementa `ClinicalPrototype` |
| La copia es un objeto distinto con el mismo contenido | `copy()` duplica, no devuelve la misma referencia |
| **Ajustar la dosis de la copia no toca la plantilla original** | La prueba de fuego: sin `__clone()` profundo, ajustar una dosis cambiaría la dosis del siguiente paciente |
| Cambiar el diagnóstico de la copia no toca el original | Lo mismo para los diagnósticos |
| Las partes de la copia son objetos independientes | Mismo contenido, distinta identidad: copia profunda real |
| Añadir un diagnóstico a la copia no alarga el original | Los arreglos también se copian, no se comparten |
| El registro nunca entrega el prototipo original | Dos médicos cargando la misma plantilla no se pisan |
| El registro trae las plantillas institucionales | Las cuatro del catálogo están disponibles |
| El registro rechaza una plantilla inexistente | Error de validación controlado |
| Se puede registrar una plantilla nueva sin escribir una clase | Lo que evita una subclase por motivo de consulta |
| El borrador sale listo para el endpoint de atenciones | El intervalo de control se resuelve a fecha al copiar |

**`tests/Feature/ClinicalTemplateTest.php`** — el patrón en uso real

| Prueba | Qué garantiza |
|---|---|
| Lista el catálogo de plantillas institucionales | Cuatro plantillas disponibles vía API |
| El borrador llega listo para registrar la atención | Diagnóstico, plan y medicación pre-cargados |
| **El borrador nunca trae datos de ningún paciente** | Una plantilla es estructura, no la historia de nadie |
| Pedir el borrador dos veces da copias independientes | La copia se verifica también de extremo a extremo |
| La plantilla rellena los huecos de la nota | Integración Prototype → Builder |
| Lo que envía el profesional gana sobre la plantilla | La plantilla propone, no impone |
| **Ajustar la dosis en una atención no contamina la siguiente** | Tras usarla, el catálogo sigue en 50 mg |
| **La plantilla de urgencias respeta lo que exige el builder** | El Prototype no debilita al Builder: sin triaje se rechaza igual |
| Guarda una plantilla nueva a partir de una nota existente | El «guardar como plantilla» del médico |
| **La plantilla guardada no arrastra la historia del paciente** | Verificado sobre el JSON completo: sin anamnesis, antecedentes ni hallazgos (*copy-forward*) |
| La plantilla guardada aparece en el catálogo y se puede usar | Ciclo completo: crear, listar, aplicar |
| No se admiten dos plantillas con la misma clave | Integridad del catálogo |
| Guardar y aplicar una plantilla quedan auditados | Integración con el Singleton |

**Resultado**

```
Tests:    25 passed (96 assertions)
```

---

# Validación de las pruebas

Las 110 pruebas del proyecto se ejecutan con un solo comando:

```bash
cd backend
composer install
php artisan test
```

**Resultado**

```
Tests:    110 passed (403 assertions)
```

| Patrón | Pruebas | Aserciones | Clases de prueba |
|---|---:|---:|---|
| Singleton | 9 | 28 | `AuditLoggerSingletonTest`, `AuthAuditTest` |
| Factory Method | 24 | 74 | `DeviceReadingFactoryTest`, `DeviceReadingIngestionTest` |
| Abstract Factory | 18 | 76 | `ClinicalExchangeFactoryTest`, `ClinicalExportTest` |
| Builder | 28 | 111 | `ClinicalNoteBuilderTest`, `ClinicalEncounterTest` |
| Prototype | 25 | 96 | `EncounterTemplatePrototypeTest`, `ClinicalTemplateTest` |
| **Subtotal patrones** | **104** | **385** | |
| Otras (panel, autenticación base) | 6 | 18 | `PanelTest`, `ExampleTest` |
| **Total** | **110** | **403** | |

Cada patrón se prueba en dos niveles: las **unitarias** verifican la mecánica
del patrón (que el constructor sea privado, que la copia sea profunda, que el
método fábrica sea abstracto) y las de **integración** verifican que funciona de
extremo a extremo a través de la API real, contra base de datos.

> **Nota sobre la ejecución:** la imagen de Docker se construye sin dependencias
> de desarrollo, así que PHPUnit no está dentro del contenedor. Para ejecutar las
> pruebas hace falta PHP 8.3 y Composer en la máquina. Las instrucciones
> completas de puesta en marcha están en `COMO_EJECUTAR_EL_PROYECTO.md`.

---

## Patrón de Diseño: Adapter

### ¿Por qué Adapter en este proyecto?

Los cinco patrones anteriores son **creacionales**: responden a *cómo se crea*
un objeto. El Adapter es **estructural**: responde a *cómo se conectan* objetos
que ya existen y no se hablan.

El **objetivo específico 3** del proyecto pide un motor de alertas de
interacciones medicamentosas. Y ahí aparece un problema que ningún patrón
creacional resuelve: **los datos de interacciones no son nuestros**. Vienen del
servicio de la National Library of Medicine, de un vademécum que entrega la
institución en CSV, o de la base de datos de un proveedor privado. Cada uno
tiene la interfaz que su autor decidió:

| | RxNav (NLM) | Vademécum institucional |
|---|---|---|
| Qué recibe | códigos **RxCUI numéricos** | **un nombre** de principio activo a la vez |
| Qué devuelve | JSON anidado en inglés | filas planas con encabezados en español |
| Escala de gravedad | `high` / `moderate` / `low` | `grave` / `moderada` / `leve` |
| Disponibilidad | depende de la red | archivo local |

Ninguna de las dos se puede cambiar: no son código nuestro. Y adaptar el
sistema para hablar como ellas significaría reescribirlo cada vez que la
institución cambie de proveedor —y dejar el nombre `RxNavClient` esparcido por
el builder, el controlador y la interfaz—.

El Adapter resuelve exactamente eso: una clase por fuente que traduce en ambos
sentidos, de modo que todas caben por la misma puerta.

### Casos de uso concretos

*1. Verificación de interacciones medicamentosas (implementado)*
Dos adaptadores hacen que RxNav y el vademécum en CSV cumplan el mismo contrato
`DrugInteractionChecker`. Cambiar de proveedor es escribir un adaptador nuevo.

*2. SDK de fabricantes de dispositivos médicos*
Un glucómetro con SDK propio (`AccuChekSdk::readMemory()`) puede hacerse pasar
por el producto `ClinicalReading` del Factory Method sin tocar el módulo IoT.

*3. Importación de historias clínicas de otro prestador*
El espejo del Abstract Factory: un `FhirBundleAdapter` haría que un documento
FHIR ajeno se comporte como las observaciones internas del sistema.

### PATRON DE DISEÑO ADAPTER

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class DrugInteractionChecker {
        <<interface Target>>
        +check(activeIngredients) InteractionReport
        +source() string
    }

    class VademecumInteractionAdapter {
        <<Adapter>>
        -vademecum VademecumNacionalReader
        +check(activeIngredients) InteractionReport
        +source() string
        -traducirGravedad(gravedad) InteractionSeverity
    }

    class RxNavInteractionAdapter {
        <<Adapter>>
        -rxnav RxNavClient
        +check(activeIngredients) InteractionReport
        +source() string
        -aRxcui(principio) int
        -aInteracciones(crudo, porCodigo) List~DrugInteraction~
        -nombreLocal(concepto, porCodigo) string
        -traducirGravedad(severity) InteractionSeverity
    }

    class VademecumNacionalReader {
        <<Adaptee — CSV local>>
        -rutaCsv string
        +buscarPorPrincipio(principio) array
        +principiosConocidos() array
        +normalizar(texto) string
    }

    class RxNavClient {
        <<Adaptee — API externo>>
        +findInteractionsFromList(rxcuis) array
    }

    class InteractionReport {
        +interactions List~DrugInteraction~
        +checkedDrugs array
        +source string
        +hasWarnings() bool
        +mostSevere() DrugInteraction
        +sorted() List~DrugInteraction~
        +toArray() array
    }

    class DrugInteraction {
        +drugA string
        +drugB string
        +severity InteractionSeverity
        +description string
        +source string
        +pairKey() string
    }

    class InteractionSeverity {
        <<enumeration>>
        Leve
        Moderada
        Grave
        Contraindicada
        +requiresAttention() bool
        +weight() int
    }

    class InteractionCheckerResolver {
        +for(source) DrugInteractionChecker
        +supportedSources() array
        +catalog() array
    }

    class InteractionCheckController {
        <<cliente>>
        +sources() JsonResponse
        +store(request) JsonResponse
    }

    DrugInteractionChecker <|.. VademecumInteractionAdapter : implementa
    DrugInteractionChecker <|.. RxNavInteractionAdapter : implementa

    VademecumInteractionAdapter o-- VademecumNacionalReader : envuelve
    RxNavInteractionAdapter o-- RxNavClient : envuelve

    VademecumInteractionAdapter ..> InteractionReport : traduce la salida
    RxNavInteractionAdapter ..> InteractionReport : traduce la salida

    InteractionReport "1" *-- "0..n" DrugInteraction
    DrugInteraction ..> InteractionSeverity : clasifica

    InteractionCheckerResolver ..> DrugInteractionChecker : elige la fuente
    InteractionCheckController ..> InteractionCheckerResolver : for(source)
```

Las dos relaciones que definen el patrón son las de **agregación** (rombo
hueco) entre cada adaptador y su adaptee: el adaptador **envuelve** al objeto
ajeno, no hereda de él. Es la variante de *adaptador de objeto*, la recomendada,
porque permite envolver clases `final`, sustituir el adaptee en pruebas y no
arrastrar la interfaz del proveedor.

Nótese también lo que **no** hay en el diagrama: ninguna flecha desde
`InteractionCheckController` hacia `RxNavClient` o `VademecumNacionalReader`. El
cliente sólo conoce la interfaz de la izquierda.

## ¿ Donde de usa ?

> **Implementación:** el patrón adapter está implementado en la interfaz
> `DrugInteractionChecker`
> (`backend/app/Support/Interactions/Contracts/DrugInteractionChecker.php`), los
> dos adaptadores (`VademecumInteractionAdapter`, `RxNavInteractionAdapter`) y
> los dos adaptees que envuelven (`VademecumNacionalReader`, `RxNavClient`). Se
> usa desde `InteractionCheckController`.

El **Target**: la interfaz que el sistema quiere usar.

```php
interface DrugInteractionChecker
{
    /** Recibe nombres de principio activo y devuelve el informe del sistema. */
    public function check(array $activeIngredients): InteractionReport;

    /** Identificador de la fuente, para poder trazar quién respondió qué. */
    public function source(): string;
}
```

El **Adaptee**: la clase ajena, con la firma que decidió su autor. No implementa
nada nuestro —si lo hiciera, no haría falta adaptador—.

```php
final class RxNavClient
{
    /** Pide códigos RxCUI numéricos, no nombres. */
    public function findInteractionsFromList(array $rxcuis): array
    {
        $response = Http::timeout(config('interactions.rxnav.timeout'))
            ->acceptJson()
            ->get(self::BASE_URL.'/interaction/list.json', [
                'rxcuis' => implode('+', $rxcuis),
            ]);

        return $response->successful() ? $response->json() ?? [] : [];
    }
}
```

El **Adapter**: salva los tres desajustes —argumentos, nombre de la llamada y
formato de la respuesta—.

```php
final class RxNavInteractionAdapter implements DrugInteractionChecker
{
    // COMPOSICIÓN, no herencia: envuelve al adaptee.
    public function __construct(private readonly RxNavClient $rxnav) {}

    public function check(array $activeIngredients): InteractionReport
    {
        // 1. Traducir la ENTRADA: «Losartán» -> 52175
        $porCodigo = [];

        foreach ($activeIngredients as $principio) {
            $codigo = $this->aRxcui($principio);

            if ($codigo !== null) {
                $porCodigo[$codigo] = $principio;
            }
        }

        // Un fármaco que la fuente no conoce no puede interactuar con nada:
        // se informa vacío en vez de fingir que no hay riesgo.
        if (count($porCodigo) < 2) {
            return InteractionReport::empty($activeIngredients, $this->source());
        }

        // 2. Llamar al adaptee con SU firma.
        $crudo = $this->rxnav->findInteractionsFromList(array_keys($porCodigo));

        // 3. Traducir la SALIDA a nuestro vocabulario.
        return new InteractionReport(
            interactions: $this->aInteracciones($crudo, $porCodigo),
            checkedDrugs: $activeIngredients,
            source: $this->source(),
            checkedAt: Carbon::now(),
        );
    }

    /** Escala del proveedor -> escala del sistema. */
    private function traducirGravedad(string $severity): InteractionSeverity
    {
        return match (mb_strtolower(trim($severity))) {
            'contraindicated' => InteractionSeverity::Contraindicada,
            'high' => InteractionSeverity::Grave,
            'moderate' => InteractionSeverity::Moderada,
            'low', 'minor' => InteractionSeverity::Leve,
            // Una gravedad que no sabemos leer se trata como moderada: en
            // seguridad del paciente, el silencio es peor que una alerta de más.
            default => InteractionSeverity::Moderada,
        };
    }
}
```

El segundo adaptador resuelve un desajuste **distinto**: el del flujo. El lector
del CSV sólo sabe buscar un fármaco a la vez y devuelve filas que pueden
referirse a medicamentos que el paciente no toma.

```php
final class VademecumInteractionAdapter implements DrugInteractionChecker
{
    public function check(array $activeIngredients): InteractionReport
    {
        $enFormula = array_map(fn ($p) => $this->vademecum->normalizar($p), $activeIngredients);
        $encontradas = [];

        foreach ($activeIngredients as $principio) {
            foreach ($this->vademecum->buscarPorPrincipio($principio) as $fila) {
                $a = $this->vademecum->normalizar($fila['principio_a']);
                $b = $this->vademecum->normalizar($fila['principio_b']);

                // El CSV conoce interacciones con medio mundo: sólo interesan
                // las que involucran a dos fármacos de ESTA fórmula.
                if (! in_array($a, $enFormula, true) || ! in_array($b, $enFormula, true)) {
                    continue;
                }

                $interaccion = new DrugInteraction(/* … */);

                // Cada par sale dos veces, una por cada extremo consultado.
                $encontradas[$interaccion->pairKey()] = $interaccion;
            }
        }

        return new InteractionReport(/* … */);
    }
}
```

Y así lo consume el controlador, sin saber que RxNav o el CSV existen:

```php
$checker = $this->resolver->for($request->input('source'));

$report = $checker->check($request->array('drugs'));
```

## ¿Para qué se usa?

Para verificar la fórmula de un paciente contra fuentes de datos externas sin
que el sistema quede atado a ninguna. Hoy funciona a través de los endpoints
`GET /api/interaction-sources` y `POST /api/interaction-checks`, con dos fuentes
intercambiables y 20 interacciones cargadas en el vademécum institucional
(`backend/database/data/vademecum-interacciones.csv`).

| Fuente | Origen | Requiere red |
|---|---|---|
| `vademecum` | CSV entregado por el prestador | No — es la fuente por defecto |
| `rxnav` | Servicio web de la National Library of Medicine | Sí |

Las interacciones se devuelven ordenadas de más grave a menos, con la escala
propia del sistema (leve, moderada, grave, contraindicada) y la fuente que
reportó cada hallazgo —dato exigible en una auditoría clínica—. Cada
verificación queda auditada por el Singleton con la acción
`hce.interaction.checked`.

## ¿Por qué tiene que ser Adapter?

Porque el problema no es crear un objeto, sino **conectar dos interfaces que no
encajan y que no se pueden modificar**:

- **El adaptee no es nuestro.** `RxNavClient` tiene la firma que la NLM
  publicó. No se puede añadirle `implements DrugInteractionChecker` — y si se
  pudiera, el adaptador no haría falta. La prueba
  `el_adaptee_no_implementa_el_contrato_del_sistema` verifica justamente esa
  premisa.
- **Aísla la dependencia externa.** El nombre `RxNavClient` aparece en un solo
  archivo. Cambiar de proveedor es escribir otro adaptador y registrar una línea
  en el resolver: el controlador, la ruta y la interfaz no se tocan.
- **Permite probar sin red.** Al depender de la interfaz y no del cliente HTTP,
  las pruebas sustituyen la fuente y corren sin salir a internet.
- **Contiene el fallo del tercero.** Si el servicio externo se cae, el
  adaptador devuelve un informe vacío en lugar de propagar la excepción: la
  atención clínica no puede detenerse porque un API ajeno no responda.

Y sobre todo, porque **el adaptador no añade funcionalidad, sólo traduce**. Ésa
es la diferencia con los otros dos patrones estructurales que se le parecen:

| Patrón | Qué hace con la interfaz |
|---|---|
| **Adapter** | La **cambia** — misma funcionalidad, otra forma |
| **Decorator** | La **mantiene** — añade comportamiento encima |
| **Facade** | La **simplifica** — una puerta sencilla a un subsistema complejo |

Frente al Factory Method que ya tiene el módulo IoT la distinción es igual de
clara: `DeviceReadingFactory` normaliza payloads que **nosotros** diseñamos
—nosotros decidimos que el glucómetro manda `mg_dl`—, mientras que el Adapter
trabaja con formatos que **vienen impuestos**. Por eso conviven sin solaparse.


## Patrón de Diseño: Composite

### ¿Por qué Composite en este proyecto?

Los objetivos del proyecto incluyen la gestión de **tratamientos**. Los
diagnósticos ya estaban estructurados con CIE-10, pero el tratamiento era un
campo de texto libre más una lista plana de prescripciones.

Un tratamiento real no es plano. Un protocolo de hipertensión resistente es
*fase de inducción* → *fase de ajuste* → *fase de mantenimiento*, y cada fase
contiene medicamentos, controles y educación al paciente. Fases que contienen
pasos, y fases que pueden contener otras fases.

Y las preguntas que importan son **agregadas**: ¿cuánto dura el tratamiento
completo? ¿cuántos pasos tiene? ¿qué medicamentos lleva en total? Sin una
interfaz común entre hojas y ramas, cada respuesta exigiría recorrer el árbol a
mano comprobando en cada nivel si lo que se tiene delante es un paso o un grupo
—y habría que escribir ese recorrido otra vez para cada operación nueva—.

### El problema que realmente resuelve

> **El riesgo de interacción no está en ningún paso individual. Está en el árbol
> completo.**

En el protocolo de HTA resistente el losartán está en la fase 1 y la
espironolactona en la fase 2. Juntos son riesgo de hiperpotasemia grave. Mirando
paso por paso no se ve; mirando fase por fase tampoco.

`medications()` sobre la raíz recorre todo el árbol y devuelve la lista completa,
y esa lista va al verificador de interacciones del patrón Adapter. El resultado
es un hallazgo clínico que el sistema **no podía producir** antes: *«este
protocolo tiene una interacción grave entre la fase 1 y la fase 2»*.

### Casos de uso concretos

*1. Protocolos de tratamiento (implementado)*
Fases y pasos componen un árbol que responde duración, pasos y medicamentos de
forma agregada, y que se verifica completo contra la fuente de interacciones.

*2. El expediente clínico como documento*
Historia → episodios → atenciones → secciones. Cada nodo sabe exportarse, y
exportar la raíz exporta el expediente entero.

*3. Catálogo CIE-10 jerárquico*
Capítulo → grupo → categoría → subcategoría. Contar diagnósticos en un capítulo
es sumar lo de sus descendientes, útil para el reporte de RIPS.

### SEMANA 8 - PATRON DE DISEÑO COMPOSITE

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class TreatmentComponent {
        <<interface Component>>
        +label() string
        +kind() string
        +durationDays() int
        +medications() List~string~
        +stepCount() int
        +toArray() array
    }

    class MedicationStep {
        <<Leaf>>
        -activeIngredient string
        -dose string
        -frequency string
        -durationDays int
        +medications() List~string~
    }

    class ProcedureStep {
        <<Leaf>>
        -description string
        -onDay int
        +medications() List~string~
    }

    class EducationStep {
        <<Leaf>>
        -topic string
        +durationDays() int
        +medications() List~string~
    }

    class TreatmentPhase {
        <<Composite — paralelo>>
        -children List~TreatmentComponent~
        +add(components) self
        +children() List~TreatmentComponent~
        +durationDays() int
        +medications() List~string~
        +stepCount() int
    }

    class TreatmentProtocol {
        <<Composite raíz — secuencial>>
        -key string
        -children List~TreatmentComponent~
        +add(components) self
        +durationDays() int
        +medications() List~string~
        +summary() array
    }

    class TreatmentProtocolCatalog {
        +get(key) TreatmentProtocol
        +has(key) bool
        +keys() array
        +summaries() array
    }

    class DrugInteractionChecker {
        <<Adapter — Target>>
        +check(activeIngredients) InteractionReport
    }

    class TreatmentProtocolController {
        <<cliente>>
        +index() JsonResponse
        +show(key) JsonResponse
        +safetyCheck(request, key) JsonResponse
    }

    TreatmentComponent <|.. MedicationStep
    TreatmentComponent <|.. ProcedureStep
    TreatmentComponent <|.. EducationStep
    TreatmentComponent <|.. TreatmentPhase
    TreatmentComponent <|.. TreatmentProtocol

    TreatmentPhase o-- "0..n" TreatmentComponent : contiene
    TreatmentProtocol o-- "0..n" TreatmentComponent : contiene

    TreatmentProtocolCatalog ..> TreatmentProtocol : compone el árbol
    TreatmentProtocolController ..> TreatmentProtocolCatalog
    TreatmentProtocolController ..> DrugInteractionChecker : verifica medications() del árbol
```

La relación que define el patrón es la **agregación recursiva**: los dos
compuestos contienen `TreatmentComponent`, que es la interfaz que ellos mismos
implementan. De ahí sale la profundidad arbitraria sin escribir una sola línea de
recursión explícita — y de ahí sale que un `TreatmentProtocol` entero pueda
colgarse como hijo de una fase de otro protocolo.

Nótese que `add()` **no** está en `TreatmentComponent`: es la variante *segura*
del patrón. Gestionar hijos sólo tiene sentido en un compuesto, y declararlo en
la interfaz común obligaría a cada hoja a implementar un método que no puede
cumplir salvo lanzando excepciones. Se pierde algo de transparencia y se gana que
el sistema de tipos impida el error.

## ¿ Donde de usa ?

> **Implementación:** el patrón composite está implementado en la interfaz
> `TreatmentComponent`
> (`backend/app/Support/Treatments/Contracts/TreatmentComponent.php`), las tres
> hojas (`MedicationStep`, `ProcedureStep`, `EducationStep`) y los dos compuestos
> (`TreatmentPhase`, `TreatmentProtocol`). Se usa desde
> `TreatmentProtocolController`.

El **Component** común a hojas y ramas:

```php
interface TreatmentComponent
{
    public function label(): string;
    public function kind(): string;
    public function durationDays(): int;

    /** @return list<string> */
    public function medications(): array;

    public function stepCount(): int;
}
```

Una **hoja** responde por sí misma, sin hijos que agregar:

```php
final class MedicationStep implements TreatmentComponent
{
    public function durationDays(): int
    {
        return $this->durationDays;
    }

    public function medications(): array
    {
        return [$this->activeIngredient];
    }

    public function stepCount(): int
    {
        return 1;
    }
}
```

El **compuesto** recolecta de su descendencia. La recursión no está escrita: sale
de que el hijo —sea hoja o subfase— responde al mismo método.

```php
final class TreatmentPhase implements TreatmentComponent
{
    /** @var list<TreatmentComponent> */
    private array $children = [];

    /** Acepta cualquier componente: un paso y una subfase entran por igual. */
    public function add(TreatmentComponent ...$components): self
    {
        foreach ($components as $component) {
            $this->children[] = $component;
        }

        return $this;
    }

    /** Agregación por MÁXIMO: los pasos de una fase corren en paralelo. */
    public function durationDays(): int
    {
        $duraciones = array_map(fn ($hijo) => $hijo->durationDays(), $this->children);

        return $duraciones === [] ? 0 : max($duraciones);
    }

    public function medications(): array
    {
        $principios = [];

        foreach ($this->children as $hijo) {
            $principios = [...$principios, ...$hijo->medications()];
        }

        return array_values(array_unique($principios));
    }
}
```

Y el **compuesto raíz** agrega distinto, porque sus fases van en secuencia:

```php
final class TreatmentProtocol implements TreatmentComponent
{
    /** Agregación por SUMA: primero inducir, después ajustar, después mantener. */
    public function durationDays(): int
    {
        return array_sum(array_map(fn ($hijo) => $hijo->durationDays(), $this->children));
    }
}
```

El árbol se arma componiendo objetos, y su estructura se lee en la indentación:

```php
(new TreatmentProtocol('hta_resistente', 'Hipertensión arterial resistente', '…'))->add(
    (new TreatmentPhase('Fase 1 · Inducción'))->add(
        new MedicationStep('Losartán', '50 mg', 'cada 24 horas', 30),
        new MedicationStep('Hidroclorotiazida', '25 mg', 'cada 24 horas', 30),
        new ProcedureStep('Control de presión arterial en consulta', onDay: 15),
        new EducationStep('Toma domiciliaria de presión arterial'),
    ),
    (new TreatmentPhase('Fase 2 · Ajuste'))->add(
        new MedicationStep('Espironolactona', '25 mg', 'cada 24 horas', 60),
        new ProcedureStep('Potasio sérico y creatinina', onDay: 10),
        new ProcedureStep('Control de presión arterial', onDay: 30),
    ),
    (new TreatmentPhase('Fase 3 · Mantenimiento'))->add(
        new ProcedureStep('Control trimestral de presión arterial', onDay: 90),
        new EducationStep('Dieta hiposódica y actividad física 150 min/semana'),
    ),
);
```

Y así lo consume el controlador, sin recorrer nada ni distinguir fases de pasos:

```php
$protocol = $this->catalog->get($key);

// El Composite recolecta de todo el árbol; el Adapter lo verifica.
$report = $this->interactions->for()->check($protocol->medications());
```

## ¿Para qué se usa?

Para estructurar los protocolos institucionales como árboles navegables y, sobre
todo, para poder preguntarle cosas al tratamiento completo. Funciona a través de
los endpoints `GET /api/treatment-protocols`,
`GET /api/treatment-protocols/{key}` y
`POST /api/treatment-protocols/{key}/safety-check`.

| Protocolo | Estructura | Hallazgo al verificar el árbol |
|---|---|---|
| `hta_resistente` | 3 fases · 9 pasos · 180 días | **Grave**: losartán (fase 1) + espironolactona (fase 2) |
| `dm2_inicial` | 2 fases · 7 pasos · 180 días | **Moderada**: metformina (fase 1) + glibenclamida (fase 2) |
| `ira_ambulatoria` | 1 fase · 4 pasos · 5 días | Leve, sin alerta |

Los 180 días y los 9 pasos **no están digitados en ningún campo**: los calcula el
árbol. Fase 1 = máx(30, 30, 15, 0) = 30; fase 2 = máx(60, 10, 30) = 60; fase 3 =
máx(90, 0) = 90; protocolo = 30 + 60 + 90 = 180.

Cada verificación queda auditada por el Singleton con la acción
`hce.protocol.safety_checked`, incluyendo la gravedad máxima encontrada.

## ¿Por qué tiene que ser Composite?

1. **Las hojas y las ramas se tratan igual.** El controlador, la serialización y
   la vista no preguntan nunca «¿esto es un paso o una fase?». Sin el patrón,
   cada operación llevaría un `if (es_fase) { recorrer hijos } else { … }`, y
   habría que escribirlo de nuevo para cada operación y cada tipo de paso nuevo.
2. **La profundidad es arbitraria.** Una fase dentro de una fase dentro de otra
   funciona sin tocar nada, porque la recursión sale del contrato y no de un
   recorrido escrito a mano. Hay prueba de tres niveles anidados.
3. **La raíz también es un componente.** Un protocolo completo puede colgarse
   dentro de una fase de otro protocolo —anticoagulación insertada en el manejo
   de una arritmia—. Hay prueba de eso.
4. **Cada compuesto decide cómo agrega.** `TreatmentPhase` usa máximo porque sus
   pasos son concurrentes; `TreatmentProtocol` usa suma porque sus fases son
   secuenciales. Misma interfaz, reglas opuestas, y el cliente no se entera.
5. **Habilita la pregunta que no se podía hacer.** Recolectar los medicamentos de
   todo el árbol es lo que destapa la interacción repartida entre fases. Es el
   caso en que el patrón no sólo ordena el código: produce información clínica
   nueva.

Frente a los patrones anteriores, la diferencia es la **forma del problema**: los
creacionales resuelven cómo nace un objeto, el Adapter cómo se conecta con uno
ajeno, y el Composite cómo se trata **un conjunto como si fuera uno solo**.


## Patrón de Diseño: Decorator

### ¿Por qué Decorator en este proyecto?

El módulo de interoperabilidad ya exportaba la historia clínica en tres
estándares, pero el documento salía como **JSON plano**. A un expediente que
viaja a otro prestador le faltaban tres cosas que la norma exige:

| Qué faltaba | Por qué |
|---|---|
| **Firma** | Integridad y no repudio: el receptor debe poder probar que nadie alteró la historia (Ley 2015 de 2020) |
| **Cifrado** | Confidencialidad de datos sensibles en tránsito (Ley 1581 de 2012, ISO 27799) |
| **Compresión** | Un expediente con años de lecturas IoT no viaja crudo |

Y aquí aparece el problema, con números de este mismo código: hay **3 familias**
de exportación. Añadir esas 3 opciones por herencia significa escribir
`FhirFirmado`, `FhirCifrado`, `FhirFirmadoCifrado`,
`FhirFirmadoCifradoComprimido`, y lo mismo para RDA y para el conjunto
anonimizado.

> **3 familias × 2³ combinaciones = 24 clases.**
> Con decoradores: **3 sobres + 3 sellos = 6**.

Ésa es la explosión combinatoria que el patrón existe para evitar. Y no es sólo
cuestión de cantidad: con herencia, añadir un cuarto sello duplicaría el número
de clases otra vez.

### El detalle que lo hace algo más que ahorro de clases

**El orden importa**, y con herencia quedaría congelado en el nombre de la clase:

- **Firmar y luego cifrar**: la firma cubre el contenido clínico y viaja
  protegida dentro del bloque cifrado. El receptor descifra y verifica quién
  redactó la historia.
- **Cifrar y luego firmar**: la firma queda fuera y sólo cubre el bloque cifrado.
  Prueba quién envió el paquete, pero no ata a nadie al contenido que hay dentro.

Con decoradores esa decisión se compone en tiempo de ejecución, y el prestador
que envía elige según lo que necesite acreditar.

### Casos de uso concretos

*1. Sellos del documento de intercambio (implementado)*
Firma, cifrado y compresión se apilan sobre cualquiera de las tres familias sin
que ninguna se entere.

*2. Decorar el verificador de interacciones*
`DrugInteractionChecker` admitiría una caché en Redis, un respaldo automático
cuando RxNav no responde y un registro de auditoría, todos conservando la
interfaz. Sería Adapter y Decorator sobre el mismo contrato.

*3. Decorar nodos del árbol de tratamiento*
Un `TreatmentComponent` envuelto en «requiere autorización de la EPS» o
«medicamento de alto costo» — y como el decorador implementa la misma interfaz,
puede vivir dentro del árbol del Composite.

### SEMANA 8 - PATRON DE DISEÑO DECORATOR

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ExchangeEnvelope {
        <<interface Component>>
        +assemble(patient, observations, generatedAt) array
        +mediaType() string
        +filename(generatedAt) string
    }

    class FhirBundleEnvelope {
        <<ConcreteComponent>>
    }
    class RdaDocumentEnvelope {
        <<ConcreteComponent>>
    }
    class AnonymizedDatasetEnvelope {
        <<ConcreteComponent>>
    }

    class EnvelopeDecorator {
        <<abstract Decorator>>
        #inner ExchangeEnvelope
        +seal() string
        +mediaType() string
        +filename(generatedAt) string
        #suffixFilename(generatedAt, suffix) string
    }

    class SignedEnvelope {
        <<ConcreteDecorator>>
        +assemble(...) array
        +filename(generatedAt) string
        +sign(payload)$ string
        +verify(payload, signature)$ bool
    }

    class EncryptedEnvelope {
        <<ConcreteDecorator>>
        +assemble(...) array
        +mediaType() string
        +filename(generatedAt) string
        +decrypt(ciphertext)$ array
    }

    class CompressedEnvelope {
        <<ConcreteDecorator>>
        +assemble(...) array
        +filename(generatedAt) string
        +decompress(data)$ array
    }

    class EnvelopeSealer {
        +seal(envelope, seals) ExchangeEnvelope
        +supported() array
        +catalog() array
    }

    class SealedDocumentReader {
        +open(document) array
    }

    class ClinicalRecordExporter {
        <<cliente>>
        -seals array
        +export(patient, request, limit) array
    }

    ExchangeEnvelope <|.. FhirBundleEnvelope
    ExchangeEnvelope <|.. RdaDocumentEnvelope
    ExchangeEnvelope <|.. AnonymizedDatasetEnvelope
    ExchangeEnvelope <|.. EnvelopeDecorator

    EnvelopeDecorator <|-- SignedEnvelope
    EnvelopeDecorator <|-- EncryptedEnvelope
    EnvelopeDecorator <|-- CompressedEnvelope

    EnvelopeDecorator o-- ExchangeEnvelope : envuelve y delega

    EnvelopeSealer ..> EnvelopeDecorator : arma la pila
    ClinicalRecordExporter ..> EnvelopeSealer : sella el sobre
    ClinicalRecordExporter --> ExchangeEnvelope : sólo ve la interfaz
    SealedDocumentReader ..> SignedEnvelope : verifica
    SealedDocumentReader ..> EncryptedEnvelope : descifra
    SealedDocumentReader ..> CompressedEnvelope : descomprime
```

La figura clave es la doble relación de `EnvelopeDecorator` con
`ExchangeEnvelope`: **la implementa** (línea punteada de realización) y **la
contiene** (rombo de agregación). De la primera sale que el exportador no
cambie; de la segunda, que los sellos se apilen unos sobre otros.

Nótese que las tres familias concretas y los tres decoradores cuelgan de la
misma interfaz, pero **no se conocen entre sí**. Por eso el mismo sello sirve
para FHIR, para el RDA y para el conjunto anonimizado.

## ¿ Donde de usa ?

> **Implementación:** el patrón decorator está implementado en la clase abstracta
> `EnvelopeDecorator`
> (`backend/app/Support/Interop/Decorators/EnvelopeDecorator.php`) y sus tres
> decoradores concretos (`SignedEnvelope`, `EncryptedEnvelope`,
> `CompressedEnvelope`). La pila la arma `EnvelopeSealer` y el documento se abre
> con `SealedDocumentReader`. Se usa desde `ClinicalRecordExporter`.

El **decorador base** hace las dos cosas que definen el patrón: implementa la
interfaz y contiene un objeto de esa misma interfaz, al que delega por omisión.

```php
abstract class EnvelopeDecorator implements ExchangeEnvelope
{
    public function __construct(
        protected readonly ExchangeEnvelope $inner,
    ) {}

    abstract public function seal(): string;

    /** Por omisión se delega: sólo redefine quien de verdad cambia algo. */
    public function mediaType(): string
    {
        return $this->inner->mediaType();
    }

    public function filename(Carbon $generatedAt): string
    {
        return $this->inner->filename($generatedAt);
    }
}
```

Un **decorador concreto** deja trabajar primero al sobre interior y después
añade lo suyo. Nunca reimplementa lo que envuelve:

```php
final class SignedEnvelope extends EnvelopeDecorator
{
    public function assemble(array $patient, array $observations, Carbon $generatedAt): array
    {
        $payload = $this->inner->assemble($patient, $observations, $generatedAt);

        return [
            'payload' => $payload,
            'signature' => [
                'algorithm' => 'HMAC-SHA256',
                'value' => $this->sign($payload),
                'signed_at' => $generatedAt->toIso8601String(),
                'signer' => config('app.name'),
            ],
        ];
    }

    public function filename(Carbon $generatedAt): string
    {
        return $this->suffixFilename($generatedAt, 'firmado');
    }
}
```

La pila se compone en runtime, y el exportador sigue viendo un `ExchangeEnvelope`:

```php
$envelope = new FhirBundleEnvelope;
$envelope = new SignedEnvelope($envelope);
$envelope = new EncryptedEnvelope($envelope);
$envelope = new CompressedEnvelope($envelope);

// Ni una línea de este método distingue un sobre pelado de uno sellado.
$document = $envelope->assemble($patient, $observations, $generatedAt);
```

El nombre del archivo resultante deja ver la pila completa:

```
hce-fhir-20261002-013458-firmado-cifrado.json.gz
```

## ¿Para qué se usa?

Para que la historia clínica pueda viajar a otro prestador con las garantías que
exige la norma, sin tocar las tres familias de exportación. Funciona con el campo
opcional `seals` de `POST /api/clinical-exports`, más
`GET /api/exchange-seals` y `POST /api/clinical-exports/open`.

| Sello | Qué aporta | Media type resultante |
|---|---|---|
| `sign` | Firma HMAC-SHA256 sobre el JSON canónico | el del sobre interior |
| `encrypt` | Cifrador de Laravel (AES-256-CBC con MAC) | `application/jose+json` |
| `compress` | gzip nivel 9 en base64 | el del sobre interior, con `.gz` |

Sin sellos, la exportación es **exactamente** la de siempre: el campo es
opcional y por omisión va vacío.

`POST /api/clinical-exports/open` hace el camino inverso, como el prestador que
recibe: retira las capas en orden inverso, verifica la firma y devuelve el
documento original. Si alguien alteró una cifra clínica después de firmada, la
verificación responde `signature_valid: false`.

Los sellos aplicados quedan auditados por el Singleton dentro de la acción
`hce.export.generated`.

> **Alcance de la criptografía.** La firma es un esquema demostrativo con
> HMAC-SHA256 y clave compartida, no una firma digital con certificado emitido
> por una entidad de certificación — que es lo que exigiría un despliegue real
> contra el nodo nacional. Sirve para demostrar el patrón y la cadena de
> custodia, no para acreditar validez jurídica. Está dicho así en el código y en
> la propia respuesta del API.

## ¿Por qué tiene que ser Decorator?

1. **Evita la explosión combinatoria.** 3 familias × 3 sellos opcionales serían
   24 clases por herencia; con decoradores son 6. Un cuarto sello volvería a
   duplicar el número de subclases, y aquí sólo añade una clase.
2. **Las responsabilidades son ortogonales a lo clínico.** Firmar, cifrar y
   comprimir no tienen nada que ver con FHIR ni con el RDA. Meterlas en los
   sobres mezclaría transporte y seguridad con el formato clínico.
3. **La composición es de ejecución, no de compilación.** Quien exporta decide
   qué sellos y en qué orden. Con herencia el orden quedaría fijado en el nombre
   de una clase.
4. **El cliente no se entera.** `ClinicalRecordExporter` no tiene un solo `if`
   sobre sellos: recibe un `ExchangeEnvelope` y lo usa.
5. **Son reversibles y verificables.** El lector retira las capas y recupera el
   documento idéntico. Hay prueba del viaje de ida y vuelta.

La diferencia con los dos patrones estructurales que se le parecen, y que este
proyecto ya usa o describe:

| Patrón | Qué hace con la interfaz |
|---|---|
| **Adapter** | La **cambia** — misma funcionalidad, otra forma |
| **Decorator** | La **conserva** — añade comportamiento encima |
| **Facade** | La **simplifica** — una puerta sencilla a un subsistema complejo |

El contraste con el Adapter del módulo de interacciones es directo:
`RxNavInteractionAdapter` existe porque la interfaz de la NLM **no encaja**;
`SignedEnvelope` existe porque la interfaz del sobre **encaja perfectamente** y
lo que se quiere es añadirle algo sin romperla.


## Patrón de Diseño: Facade

### ¿Por qué Facade en este proyecto?

A estas alturas el sistema tiene ocho módulos de dominio, cada uno con su
patrón. Funcionan bien por separado, y ése era justamente el problema:
**atender a un paciente exigía coordinarlos a mano**.

El recorrido real de una consulta eran hasta cinco peticiones encadenadas, y
había que saber el orden:

```
GET  /encounter-templates/hta_control/draft   ← copiar la plantilla
GET  /treatment-protocols/hta_resistente      ← consultar el protocolo
POST /clinical-encounters                     ← documentar la consulta
POST /interaction-checks                      ← revisar la fórmula
POST /clinical-exports                        ← generar el documento
```

Esa secuencia no vivía en ninguna clase: estaba repartida entre el controlador
y el frontend. Cualquier cliente nuevo —una aplicación móvil, un proceso por
lotes, otra institución— tenía que volver a aprendérsela entera, y si el orden
cambiaba había que tocarlos todos.

El síntoma se veía en el código: `ClinicalEncounterController` importaba
**cinco subsistemas** en 145 líneas. Los controladores se habían convertido en
orquestadores.

### Casos de uso concretos

*1. Atención clínica completa (implementado)*
Un método coordina plantilla, protocolo, nota, verificación de la fórmula,
exportación y auditoría.

*2. Arranque de la aplicación*
El frontend hace cinco peticiones al cargar sólo para llenar catálogos. Una
fachada devolvería todo de una vez.

*3. Admisión y egreso hospitalario*
Admitir a un paciente toca agendamiento, camas, autorización de la EPS y
apertura de historia; darle salida toca epicrisis, fórmula, incapacidad y
facturación. Dos fachadas naturales.

### SEMANA 9 - PATRON DE DISEÑO FACADE

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ClinicalCareController {
        <<cliente>>
        +store(request) JsonResponse
    }

    class ClinicalCareFacade {
        <<Facade>>
        -directors EncounterDirectorResolver
        -templates TemplateLibrary
        -protocols TreatmentProtocolCatalog
        -interactions InteractionCheckerResolver
        -exchange ClinicalExchangeFactoryResolver
        +attend(patient, professional, data, template, protocol, exportAs, seals) CareResult
    }

    class CareResult {
        +encounter ClinicalEncounter
        +interactions InteractionReport
        +protocol array
        +export array
        +steps array
        +hasWarnings() bool
        +toArray() array
    }

    class TemplateLibrary {
        <<subsistema · Prototype>>
        +registry() TemplateRegistry
    }
    class TreatmentProtocolCatalog {
        <<subsistema · Composite>>
        +get(key) TreatmentProtocol
    }
    class EncounterDirectorResolver {
        <<subsistema · Builder>>
        +for(encounterType) EncounterDirector
    }
    class InteractionCheckerResolver {
        <<subsistema · Adapter>>
        +for(source) DrugInteractionChecker
    }
    class ClinicalExchangeFactoryResolver {
        <<subsistema · Abstract Factory>>
        +for(standard) ClinicalExchangeFactory
    }
    class ClinicalRecordExporter {
        <<subsistema · Decorator>>
        +export(patient, request, limit) array
    }
    class AuditLogger {
        <<subsistema · Singleton>>
        +getInstance() AuditLogger
    }

    ClinicalCareController ..> ClinicalCareFacade : única dependencia
    ClinicalCareFacade ..> CareResult : devuelve

    ClinicalCareFacade ..> TemplateLibrary
    ClinicalCareFacade ..> TreatmentProtocolCatalog
    ClinicalCareFacade ..> EncounterDirectorResolver
    ClinicalCareFacade ..> InteractionCheckerResolver
    ClinicalCareFacade ..> ClinicalExchangeFactoryResolver
    ClinicalCareFacade ..> ClinicalRecordExporter
    ClinicalCareFacade ..> AuditLogger
```

Lo que define el patrón se lee en el número de flechas: el cliente tiene
**una**, la fachada tiene **siete**. Toda la complejidad quedó de un solo lado.

Y obsérvese lo que **no** hay: ninguna flecha de `ClinicalCareController` hacia
un subsistema. El controlador no sabe que existen plantillas, protocolos ni
exportadores.

## ¿ Donde de usa ?

> **Implementación:** el patrón facade está implementado en la clase
> `ClinicalCareFacade` (`backend/app/Support/Care/ClinicalCareFacade.php`), que
> devuelve un `CareResult`. Se usa desde `ClinicalCareController` a través del
> endpoint `POST /api/clinical-care`.

La fachada recibe los subsistemas por el constructor y expone **un solo**
método:

```php
final class ClinicalCareFacade
{
    public function __construct(
        private readonly EncounterDirectorResolver $directors,
        private readonly TemplateLibrary $templates,
        private readonly TreatmentProtocolCatalog $protocols,
        private readonly InteractionCheckerResolver $interactions,
        private readonly ClinicalExchangeFactoryResolver $exchange,
    ) {}

    public function attend(
        User $patient,
        User $professional,
        array $data,
        ?string $template = null,
        ?string $protocol = null,
        ?string $exportAs = null,
        array $seals = [],
        ?Request $request = null,
    ): CareResult {
        // 1. PROTOTYPE — partir de una copia de la plantilla.
        if ($template !== null) {
            $copia = $this->templates->registry()->get($template)->toPayload();
            $data = [...$copia, ...$data];   // lo escrito por el profesional gana
        }

        // 2. COMPOSITE — volcar la fase inicial del protocolo en la fórmula.
        if ($protocol !== null) {
            $arbol = $this->protocols->get($protocol);
            $fase = $arbol->initialPhase();
            $data['prescriptions'] = [...($data['prescriptions'] ?? []), ...$fase->prescriptions()];
        }

        // 3. BUILDER — armar la nota y validar el contenido mínimo legal.
        $note = $this->directors->for($data['encounter_type'])
            ->construct($data, $patient, $professional);

        $encounter = ClinicalEncounter::fromNote($note);

        // 4. ADAPTER — verificar la receta de hoy JUNTO CON el protocolo entero.
        $report = $this->interactions->for()->check($principios);

        // 5. ABSTRACT FACTORY + DECORATOR — generar el documento sellado.
        $export = (new ClinicalRecordExporter($this->exchange->for($exportAs), $seals))
            ->export($patient, $request);

        // 6. SINGLETON — un evento que resume el acto asistencial completo.
        AuditLogger::getInstance()->record(action: 'hce.care.completed', /* … */);

        return new CareResult(/* … */);
    }
}
```

Y el controlador queda así de delgado, con **una sola** dependencia de dominio:

```php
class ClinicalCareController extends Controller
{
    public function __construct(
        private readonly ClinicalCareFacade $care,
    ) {}

    public function store(StoreClinicalCareRequest $request): JsonResponse
    {
        $result = $this->care->attend(
            patient: $patient,
            professional: $request->user(),
            data: $request->validated(),
            template: $request->input('template'),
            protocol: $request->input('protocol'),
            exportAs: $request->input('export_as'),
            seals: $request->array('seals'),
            request: $request,
        );

        return response()->json(['data' => $result->toArray()], 201);
    }
}
```

## ¿Para qué se usa?

Para atender a un paciente de principio a fin en una sola petición.
`POST /api/clinical-care` acepta los datos de la consulta más tres opciones:

| Campo | Qué dispara |
|---|---|
| `template` | Copia la plantilla y rellena lo que falte |
| `protocol` | Receta la fase inicial y revisa el plan completo |
| `export_as` + `seals` | Genera el documento de intercambio, sellado |

La respuesta trae la nota, el informe de interacciones, el protocolo aplicado,
el documento y —esto importa— **la lista de lo que se hizo**:

```json
{
  "encounter_id": 4,
  "has_warnings": true,
  "steps": [
    "plantilla «hta_control» aplicada",
    "protocolo «hta_resistente» aplicado desde su fase inicial",
    "nota de atención construida y validada",
    "fórmula verificada contra la fuente de interacciones",
    "historia exportada en «fhir_r4» con sellos: sign, compress"
  ]
}
```

Ese `steps` convierte la fachada en algo auditable: quien recibe la respuesta ve
qué subsistemas se coordinaron y en qué orden, sin tener que leer el código.

**El hallazgo que sólo aparece coordinando:** se receta la fase 1 del protocolo
—losartán e hidroclorotiazida—, pero la verificación cubre el árbol completo, así
que avisa *hoy* de que la espironolactona de la fase 2 será un riesgo grave con
lo que se acaba de entregar. Ni el Builder ni el Composite ni el Adapter llegan
solos a esa conclusión: hace falta que alguien los ponga a hablar.

## ¿Por qué tiene que ser Facade?

1. **El cliente pasó de cinco subsistemas a uno.** `ClinicalEncounterController`
   importa cinco clases de `App\Support`; `ClinicalCareController` importa una.
   Hay una prueba que lo verifica leyendo el propio archivo.
2. **El orden de la secuencia ahora vive en una clase.** Antes estaba repartido
   entre el controlador y el frontend, y cambiarlo obligaba a tocar ambos.
3. **No esconde nada que no se pueda seguir usando.** Los endpoints y las
   secciones individuales siguen funcionando igual. Una fachada es un atajo
   cómodo, no un muro — y hay prueba de que la vía larga sigue viva.
4. **No duplica ni debilita nada.** La fachada no valida el contenido mínimo:
   si falta algo, el Builder sigue rechazando la nota exactamente igual que por
   la vía larga. Hay dos pruebas de eso.

**El riesgo del patrón, y cómo se contiene.** Una fachada mal llevada degenera
en objeto-Dios: el cajón donde acaba toda la lógica. La regla aquí es que
**sólo coordina y nunca decide nada clínico**: no valida contenido mínimo (del
Builder), no interpreta cifras (del Factory Method), no sabe qué es una
interacción grave (del Adapter) ni cuál es la primera fase de un protocolo —eso
se lo pregunta al propio protocolo con `initialPhase()`, porque es conocimiento
suyo—.

Para que no se degrade con el tiempo hay una prueba de guardia: comprueba que la
fachada expone **un solo método público** y que no supera las 140 líneas. Si
alguien le mete reglas de negocio, la prueba falla y avisa.

Con esto se cierra el trío de patrones estructurales del proyecto:

| Patrón | Qué hace con la interfaz |
|---|---|
| **Adapter** | La **cambia** — misma funcionalidad, otra forma |
| **Decorator** | La **conserva** — añade comportamiento encima |
| **Facade** | La **simplifica** — una puerta sencilla a un subsistema complejo |


## Patrón de Diseño: Flyweight

### ¿Por qué Flyweight en este proyecto?

El punto de partida no fue teórico: fue una consulta a la base de datos del
propio sistema.

```
4 diagnósticos guardados, 1 código distinto
  2x  I10 — Hipertensión esencial
  2x  I10 — Hipertensión esencial (primaria)
```

**El mismo código CIE-10 tenía dos descripciones diferentes.** Con cuatro
registros.

La causa estaba en cómo se guardaba un diagnóstico: cada uno llevaba su propia
copia del texto, y la validación lo permitía
(`'diagnoses.*.description' => ['required', 'string', 'max:250']`). El médico
escribía el código **y** la descripción a mano, y nada comprobaba que I10
significara lo que decía.

Las consecuencias no son de memoria, son de datos: no se puede agregar por
diagnóstico, ni reportar al RIPS, ni fiarse de una estadística.

### El reparto que propone el patrón

| | Qué es | Dónde vive |
|---|---|---|
| **Intrínseco** (compartido) | El código, su descripción oficial, su capítulo | Una instancia única en la fábrica |
| **Extrínseco** (de cada uso) | Si es principal, en qué consulta, de qué paciente | Se queda en `Diagnosis` |

La descripción **no es un dato de la consulta: es un dato del código**. Por eso
debe existir una sola vez.

### Lo que lo hace valer más que ahorrar memoria

> Como todos comparten el mismo objeto, **nadie puede tener su propia versión de
> lo que significa I10**. El flyweight no sólo ahorra memoria: convierte el
> vocabulario en canónico.

Es exactamente el problema que la base de datos ya tenía, resuelto por
construcción y no por disciplina.

### Casos de uso concretos

*1. Vocabularios clínicos controlados (implementado)*
CIE-10 para diagnósticos y LOINC para observables, con la misma fábrica.

*2. Principios activos y presentaciones*
Cada prescripción guarda hoy el nombre del fármaco; su código ATC, sus
presentaciones y si es de alto costo son del medicamento, no de la receta.

*3. Catálogo de dispositivos y sus rangos de referencia*
Los umbrales de normalidad de un glucómetro son del modelo de equipo, no de
cada lectura.

### SEMANA 10 - PATRON DE DISEÑO FLYWEIGHT

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ClinicalConcept {
        <<interface Flyweight>>
        +code() string
        +display() string
        +system() string
        +isCatalogued() bool
        +toArray() array
    }

    class Cie10Concept {
        <<ConcreteFlyweight>>
        -code string
        -description string
        -chapter string
        -catalogued bool
        +make(code, description, chapter, catalogued) Cie10Concept
        +chapter() string
    }

    class LoincConcept {
        <<ConcreteFlyweight>>
        -code string
        -display string
        -unit string
        -category string
        +make(code, display, unit, category, catalogued) LoincConcept
        +unit() string
    }

    class ConceptFactory {
        <<abstract FlyweightFactory>>
        -pool array
        -catalogo array
        +get(code, display) ClinicalConcept
        +has(code) bool
        +search(term, limit) array
        +pooled() int
        +poolBreakdown() array
        #source() string
        #fromRow(row) ClinicalConcept
        #fromUnknown(code, display) ClinicalConcept
    }

    class Cie10Catalog {
        #source() string
        #fromRow(row) ClinicalConcept
    }
    class LoincCatalog {
        #source() string
        #fromRow(row) ClinicalConcept
    }

    class Diagnosis {
        <<cliente>>
        +concept ClinicalConcept
        +primary bool
        +of(code, description, primary) Diagnosis
        +code() string
        +description() string
    }

    class VocabularyController {
        <<cliente>>
        +cie10(request) JsonResponse
        +loinc(request) JsonResponse
        +stats() JsonResponse
    }

    ClinicalConcept <|.. Cie10Concept
    ClinicalConcept <|.. LoincConcept

    ConceptFactory <|-- Cie10Catalog
    ConceptFactory <|-- LoincCatalog

    ConceptFactory o-- "0..n" ClinicalConcept : pool compartido
    Cie10Catalog ..> Cie10Concept : única que los crea
    LoincCatalog ..> LoincConcept : única que los crea

    Diagnosis --> ClinicalConcept : referencia, no copia
    VocabularyController ..> Cie10Catalog
    VocabularyController ..> LoincCatalog
```

La relación que define el patrón es la de `Diagnosis` hacia `ClinicalConcept`:
una **referencia**, no una copia. Mil diagnósticos de hipertensión apuntan al
mismo objeto, y cada uno sólo guarda lo suyo —el booleano `primary`—.

Obsérvese también que los constructores de los conceptos son **privados** y las
clases `final`: la única puerta por la que nace un concepto es su catálogo, y
por eso el catálogo puede garantizar que no haya dos `I10` distintos.

## ¿ Donde de usa ?

> **Implementación:** el patrón flyweight está implementado en la interfaz
> `ClinicalConcept`
> (`backend/app/Support/Vocabulary/Contracts/ClinicalConcept.php`), los
> conceptos concretos `Cie10Concept` y `LoincConcept`, y la fábrica abstracta
> `ConceptFactory` con sus dos catálogos. El cliente principal es
> `Diagnosis`.

El método que sostiene el patrón: el pool devuelve lo que ya existe y sólo crea
lo que falta.

```php
abstract class ConceptFactory
{
    /** @var array<class-string, array<string, ClinicalConcept>> */
    private static array $pool = [];

    public function get(string $code, ?string $display = null): ClinicalConcept
    {
        $code = $this->normalize($code);
        $clase = static::class;

        if (isset(self::$pool[$clase][$code])) {
            return self::$pool[$clase][$code];   // ← siempre el mismo objeto
        }

        $fila = $this->catalog()[$code] ?? null;

        $concepto = $fila !== null
            ? $this->fromRow($fila)              // descripción OFICIAL
            : $this->fromUnknown($code, $display);

        return self::$pool[$clase][$code] = $concepto;
    }
}
```

El pool es **estático** a propósito: si cada instancia del catálogo tuviera el
suyo, dos partes del sistema podrían acabar con dos `I10` y se perdería justo lo
que el patrón aporta.

Y el cliente guarda una referencia, no el texto:

```php
final class Diagnosis
{
    public function __construct(
        public readonly ClinicalConcept $concept,   // intrínseco: compartido
        public readonly bool $primary = false,      // extrínseco: de este uso
    ) {}

    public static function of(string $code, ?string $description = null, bool $primary = false): self
    {
        return new self((new Cie10Catalog)->get($code, $description), $primary);
    }

    public function description(): string
    {
        return $this->concept->display();   // no hay copia que pueda divergir
    }
}
```

Nótese que `$description` sólo se usa si el código **no** está catalogado. Si lo
está, manda la descripción oficial y se ignora lo que venga de fuera: ahí es
donde el patrón vuelve canónico el vocabulario.

## ¿Para qué se usa?

Para que el vocabulario clínico sea único y para que el profesional deje de
escribir descripciones a mano. El formulario de consultas ya no tiene dos campos
de texto: tiene un buscador que consulta el catálogo oficial.

| Endpoint | Para qué |
|---|---|
| `GET /api/vocabulary/cie10?q=hipertensi` | Autocompletado de diagnósticos |
| `GET /api/vocabulary/loinc?q=glucosa` | Autocompletado de observables |
| `GET /api/vocabulary/stats` | Mide referencias contra objetos compartidos |

El catálogo trae 30 diagnósticos CIE-10 y 26 observables LOINC, en
`backend/database/data/`. Un código fuera del catálogo **no se rechaza** —un
vocabulario real nunca está completo y frenar la atención sería peor—: se acepta,
se comparte igual y se marca como `catalogued: false` para que la auditoría lo
detecte.

**Medición real sobre la base de datos del proyecto:**

```
referencias a diagnósticos: 4
objetos compartidos:        1
objetos ahorrados:          3
```

> **Una honestidad sobre el alcance.** En PHP cada petición es un proceso nuevo,
> así que el pool vive lo que dura la petición, no indefinidamente. El ahorro es
> dentro de ella — y ahí sí importa: exportar la historia completa de un paciente
> crónico resuelve cientos de diagnósticos, y la prueba
> `mil_diagnosticos_comparten_un_solo_concepto` mide ese caso. Con un servidor
> persistente (Octane, Swoole) el pool duraría lo que el proceso trabajador.

## ¿Por qué tiene que ser Flyweight?

1. **El problema era real y medible.** El mismo I10 con dos descripciones, en la
   base de datos, con cuatro registros. No es un caso hipotético.
2. **La identidad compartida es la garantía.** No basta con que dos diagnósticos
   sean *iguales*: tienen que ser *el mismo objeto*, porque es lo único que
   impide que diverjan. La prueba central compara con `assertSame`, no con
   `assertEquals`.
3. **Separa lo que cambia de lo que no.** La descripción de I10 es la misma
   siempre; que sea el diagnóstico principal es cierto en una consulta y falso en
   otra. Guardarlos juntos era el error de origen.
4. **Escala con el catálogo, no con el uso.** Mil consultas de hipertensión
   crean mil `Diagnosis` pero **un** concepto. El coste depende de cuántos
   códigos distintos existan, no de cuántas veces se usen.
5. **Hace imposible la contradicción.** No por convención ni por revisión de
   código: porque sólo hay un objeto y su constructor es privado.

### Un apunte que conviene saber

**El proyecto ya usaba flyweights sin declararlo.** Los `enum` de PHP
—`ReadingSeverity`, `EncounterType`, `TriageLevel`, `InteractionSeverity`— son
flyweights puros: existe una sola instancia de cada caso, compartida por todo el
sistema, y `ReadingSeverity::Critical === ReadingSeverity::Critical` es siempre
cierto. Lo que aporta esta semana es implementarlo **explícitamente** para un
catálogo grande que viene de datos y no de código, donde el lenguaje no puede
hacerlo por nosotros.


## Patrón de Diseño: Proxy

### ¿Por qué Proxy en este proyecto?

El **objetivo específico 3** pedía dos cosas: un motor de alertas de
interacciones medicamentosas y fármaco-alergia, y la **autorización por rol**
(médico, enfermero, administrativo). Lo primero se resolvió con el Adapter; lo
segundo seguía sin existir: la tabla `users` no tenía columna de rol y cualquiera
que iniciara sesión podía leer la historia clínica completa de cualquier
paciente.

Había una pista de que faltaba, puesta desde la semana 3. El enum
`AuditOutcome` declara un caso **`Denied`** —«bloqueo preventivo: límite de
intentos, permisos insuficientes»— y en todo el sistema se usaba **una sola
vez**, para el bloqueo por intentos de login. Nunca por permisos, porque no
había permisos que negar.

### El problema, y por qué no se resuelve con un `if`

La tentación es poner la comprobación dentro de cada método del expediente. Eso
tiene tres defectos:

1. **Mezcla responsabilidades.** Reunir la historia clínica y decidir quién
   puede verla son cosas distintas. Juntarlas llena cada método de
   condicionales sobre roles.
2. **La regla acaba duplicada.** Si el controlador también comprueba —por
   prudencia— la misma regla vive en dos sitios y tarde o temprano discrepan.
3. **El dato se lee igual.** Aunque luego se descarte, la consulta a la base de
   datos ya se hizo. En datos de salud, leer de más es exactamente lo que la
   norma intenta evitar.

El Proxy resuelve los tres: se interpone con **la misma interfaz**, decide
antes de delegar, y si niega el acceso el expediente **nunca llega a
construirse**.

### Casos de uso concretos

*1. Acceso al expediente por rol (implementado)*
Mínimo necesario según Ley 1581 de 2012 e ISO 27799, con auditoría de los
accesos concedidos y de los denegados.

*2. Carga diferida de estudios de imagen*
Un proxy virtual que no descargue la radiografía hasta que alguien la abra de
verdad.

*3. Representación local del nodo nacional*
Un proxy remoto que se comporte como el servidor FHIR del MinSalud y gestione
reintentos y tiempos de espera.

### SEMANA 10 - PATRON DE DISEÑO PROXY

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ClinicalRecord {
        <<interface Subject>>
        +patient() array
        +summary() array
        +encounters() array
        +vitals() array
        +export(standard, seals) array
    }

    class RealClinicalRecord {
        <<RealSubject>>
        -patient User
        +patient() array
        +summary() array
        +encounters() array
        +vitals() array
        +export(standard, seals) array
    }

    class ProtectedClinicalRecord {
        <<Proxy>>
        -patient User
        -requester User
        -real ClinicalRecord
        +patient() array
        +summary() array
        +encounters() array
        +vitals() array
        +export(standard, seals) array
        +permissions() array
        -subject() ClinicalRecord
        -authorize(permitido, operation, motivo) void
        -audit(operation, outcome, metadata) void
    }

    class UserRole {
        <<enumeration>>
        Medico
        Enfermero
        Administrativo
        +canReadClinicalNotes() bool
        +canReadVitals() bool
        +canExport() bool
        +scope() string
    }

    class AccessDeniedException {
        +role UserRole
        +operation string
        +render(request) JsonResponse
    }

    class AuditLogger {
        <<Singleton>>
        +record(action, outcome, actorId, subjectId, metadata) AuditLog
    }

    class ClinicalRecordController {
        <<cliente>>
        +show(request, patient) JsonResponse
        +encounters(request, patient) JsonResponse
        +export(request, patient) JsonResponse
    }

    ClinicalRecord <|.. RealClinicalRecord
    ClinicalRecord <|.. ProtectedClinicalRecord

    ProtectedClinicalRecord o-- RealClinicalRecord : crea sólo si hay permiso
    ProtectedClinicalRecord ..> UserRole : consulta los permisos
    ProtectedClinicalRecord ..> AccessDeniedException : lanza al negar
    ProtectedClinicalRecord ..> AuditLogger : traza concedidos y denegados

    ClinicalRecordController ..> ProtectedClinicalRecord : única vía
```

Lo que define el patrón se lee en dos sitios del diagrama.

El primero: proxy y sujeto real **implementan la misma interfaz**, así que el
cliente no puede notar con cuál habla — y por tanto no puede pedir «el de
verdad».

El segundo: **no hay ninguna flecha** de `ClinicalRecordController` hacia
`RealClinicalRecord`. El controlador no conoce esa clase. Si la conociera,
existiría una puerta trasera y el control sería decorativo.

## ¿ Donde de usa ?

> **Implementación:** el patrón proxy está implementado en la interfaz
> `ClinicalRecord` (`backend/app/Support/Records/Contracts/ClinicalRecord.php`),
> el sujeto real `RealClinicalRecord` y el proxy `ProtectedClinicalRecord`. Se
> usa desde `ClinicalRecordController`.

El **sujeto real** no comprueba nada. Que no tenga ni un condicional sobre roles
es deliberado:

```php
final class RealClinicalRecord implements ClinicalRecord
{
    public function __construct(
        private readonly User $patient,
    ) {}

    public function encounters(): array
    {
        return ClinicalEncounter::where('patient_id', $this->patient->id)
            ->latest('attended_at')
            ->limit(25)
            ->get()
            ->map(/* … */)
            ->all();
    }
}
```

El **proxy** comparte la interfaz y añade las tres cosas que el sujeto real no
debería hacer: decidir, auditar y diferir.

```php
final class ProtectedClinicalRecord implements ClinicalRecord
{
    private ?ClinicalRecord $real = null;

    public function encounters(): array
    {
        $this->authorize(
            $this->requester->role->canReadClinicalNotes(),
            'encounters',
            'Las notas de atención sólo las consulta el profesional tratante.',
        );

        $notas = $this->subject()->encounters();
        $this->audit('encounters', AuditOutcome::Success, ['count' => count($notas)]);

        return $notas;
    }

    /** Carga diferida: si no hay permiso, el expediente no llega a existir. */
    private function subject(): ClinicalRecord
    {
        return $this->real ??= new RealClinicalRecord($this->patient);
    }

    private function authorize(bool $permitido, string $operation, string $motivo): void
    {
        if ($permitido) {
            return;
        }

        // El intento denegado se traza ANTES de abortar: es el registro que
        // busca un auditor cuando investiga quién quiso ver qué.
        $this->audit($operation, AuditOutcome::Denied, ['reason' => $motivo]);

        throw new AccessDeniedException($this->requester->role, $operation, $motivo);
    }
}
```

Y el controlador **nunca** construye el registro real:

```php
private function recordFor(Request $request, int $patient): ProtectedClinicalRecord
{
    return new ProtectedClinicalRecord(
        patient: User::findOrFail($patient),
        requester: $request->user(),
        request: $request,
    );
}
```

## ¿Para qué se usa?

Para que cada rol vea únicamente lo que su función necesita, y para que todo
acceso —concedido o no— quede trazado.

| Rol | Identificación | Fechas y conteos | Signos vitales | Notas y diagnósticos | Exportar |
|---|:---:|:---:|:---:|:---:|:---:|
| **Médico** | sí | sí | sí | sí | sí |
| **Enfermero** | sí | sí | sí | — | — |
| **Administrativo** | sí | sí | — | — | — |

Funciona a través de `GET /api/clinical-records/{patient}`,
`GET /api/clinical-records/{patient}/encounters` y
`POST /api/clinical-records/{patient}/export`. La sección **Expediente** de la
interfaz muestra qué puede ver el rol conectado e incluye un botón para pedir
las notas por la puerta directa, de modo que se compruebe que el control no
depende de que la pantalla esconda el botón.

Comprobado contra el sistema en marcha:

```
medico@hce.test       ve: notas signos exportar   | pedir notas directo -> 200
enfermero@hce.test    ve: signos                  | pedir notas directo -> 403
admin@hce.test        ve: —                       | pedir notas directo -> 403
```

Y lo que queda en la auditoría:

```
hce.record.encounters   denied    rol=administrativo
hce.record.summary      success   rol=administrativo
hce.record.encounters   denied    rol=enfermero
hce.record.vitals       success   rol=enfermero
```

Ese `denied` es el que el enum llevaba siete semanas esperando.

### Fármaco-alergia

El mismo objetivo pedía también la verificación fármaco-alergia, y queda
cerrada: `AllergyChecker` contrasta la fórmula con las alergias declaradas del
paciente y reutiliza `DrugInteraction` y su escala en lugar de inventar un
vocabulario paralelo. Una alergia declarada es siempre **contraindicada** —no es
un riesgo a vigilar, es un fármaco que no debe administrarse— y por eso encabeza
sobre cualquier interacción. La fachada la ejecuta en cada atención.

## ¿Por qué tiene que ser Proxy?

1. **Misma interfaz, sin puerta trasera.** El cliente recibe siempre el proxy.
   No existe una forma de pedir «el registro sin filtrar», y hay una prueba que
   lee el archivo del controlador para verificar que no aparezca
   `new RealClinicalRecord`.
2. **La regla vive en un solo sitio.** Otra prueba comprueba que
   `RealClinicalRecord` no mencione `UserRole` ni `canRead`: si tuviera sus
   propias comprobaciones, acabarían discrepando con las del proxy.
3. **Lo negado no se lee.** La prueba
   `el_proxy_no_toca_la_base_de_datos_si_niega_el_acceso` cuenta las consultas
   SQL: con acceso denegado sólo se ejecuta la de auditoría.
4. **Audita lo que no ocurrió.** Un auditor que investiga una filtración
   necesita saber qué intentó alguien, no sólo qué consiguió.

### La pregunta que conviene tener contestada

**«¿Y esto no es un Decorator?»** Estructuralmente son casi idénticos: los dos
envuelven un objeto y comparten su interfaz. La diferencia es la intención, y
hay una señal práctica que la delata:

| | Qué hace | Señal |
|---|---|---|
| **Decorator** | **Añade** algo que el cliente quiere (firma, cifrado) | Recibe el objeto ya construido |
| **Proxy** | **Controla** el acceso a algo que el cliente alcanzaría de otro modo | Gobierna si el objeto llega a existir |

En este proyecto se ve en el código: `SignedEnvelope` recibe un
`ExchangeEnvelope` por constructor; `ProtectedClinicalRecord` recibe el
**paciente** y decide si construye el expediente.

Con esto se cierran los cuatro patrones envolventes del proyecto:

| Patrón | Qué hace con la interfaz |
|---|---|
| **Adapter** | La **cambia** — misma funcionalidad, otra forma |
| **Decorator** | La **conserva** — añade comportamiento encima |
| **Facade** | La **simplifica** — una puerta sencilla a un subsistema complejo |
| **Proxy** | La **mantiene y controla** — decide quién pasa |


# Semana 13 — Patrones de comportamiento: Iterator, Mediator y Memento

Los once patrones anteriores eran creacionales o estructurales: decidían
**cómo se crean** los objetos y **cómo se componen**. Los tres de esta semana
son de **comportamiento**: deciden **cómo se reparten el trabajo** los objetos
y **cómo se comunican**. Los tres se apoyan en lo que ya existía:

| Patrón | Módulo nuevo | Se apoya en |
|---|---|---|
| **Iterator** | Plan día a día del protocolo (`Support/Treatments/Iterators`) | Composite (semana 8) |
| **Mediator** | Alertas clínicas (`Support/Alerts`) | Factory Method (IoT), Adapter (interacciones), Facade, Singleton (auditoría) |
| **Memento** | Borradores de nota con versiones (`Support/Drafts`) | Prototype (plantillas), Facade → Builder (registro final) |

Suite tras la semana 13: **312 pruebas, 1138 aserciones**.

## Patrón de Diseño: Iterator

### ¿Por qué Iterator en este proyecto?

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

### Casos de uso concretos

*1. Plan día a día del protocolo (implementado)*
`GET /api/treatment-protocols/{key}/steps?kind=medication&day=40`: lista plana
de pasos con su fase y su día de inicio y fin.

*2. Agenda de controles de un paciente*
Recorrer sólo los `procedure` de su protocolo activo para proponer las citas.

*3. Dispensación por farmacia*
Recorrer sólo los `medication` hasta un día dado para saber cuánto entregar.

### SEMANA 13 - PATRON DE DISEÑO ITERATOR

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

## ¿ Donde de usa ?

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

## Pruebas del patrón Iterator

| Prueba | Qué verifica |
|---|---|
| `TreatmentIteratorTest` (unitaria, 14) | Agregado con `foreach`, orden clínico, días calculados, subfases anidadas, filtros encadenables, iteradores independientes, recorrido reanudable, que no use recursión |
| `TreatmentStepsTest` (integración, 6) | Endpoint completo, filtros por tipo y por día, validación de rangos, que el controlador no recorra el árbol a mano |


## Patrón de Diseño: Mediator

### ¿Por qué Mediator en este proyecto?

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

### Casos de uso concretos

*1. Coordinación de alertas clínicas (implementado)*
Lecturas críticas, interacciones graves, escalamiento por fármaco relacionado
y marca de revisión del expediente.

*2. Coordinación de un turno de urgencias*
Triaje, camas y especialistas notificándose a través de un coordinador.

*3. Formularios con campos interdependientes*
Tipo de atención, triaje y consentimiento habilitándose entre sí sin
referencias cruzadas.

### SEMANA 13 - PATRON DE DISEÑO MEDIATOR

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

## ¿ Donde de usa ?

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

## Pruebas del patrón Mediator

| Prueba | Qué verifica |
|---|---|
| `ClinicalAlertMediatorTest` (integración, 18) | Que los colegas no se mencionen entre sí, un mediador por petición, escalamiento sólo con fármaco vigente y relacionado, sin alertas para lecturas no críticas ni interacciones leves, alertas por rol, que la marca se retire sólo con la última alerta, 403/409 al atender, auditoría, y que la atención completa (fachada) también informe |


## Patrón de Diseño: Memento

### ¿Por qué Memento en este proyecto?

El Builder de la semana 6 arma la nota de atención y **sólo la deja existir si
está completa**. Eso es correcto, pero en la práctica deja un vacío: la nota se
construye en una sola petición, y el médico la escribe durante quince o veinte
minutos. En ese tiempo cambia el diagnóstico, borra un párrafo, se arrepiente y
quiere volver a lo de hace cinco minutos. Si se le cae la sesión, lo pierde
todo.

Hacía falta un **borrador** con **deshacer**, **rehacer** y **volver a una
versión anterior**. Había además una exigencia normativa: la **Res. 1995 de
1999** no permite que lo registrado desaparezca sin rastro. Deshacer no puede
ser «borrar».

La tentación es que el controlador guarde copias del contenido en una tabla y
las vuelva a escribir al deshacer. Eso rompe el encapsulamiento: cualquiera
que lea la tabla de versiones lee la nota, y cualquiera que la escriba puede
fabricar un estado que nunca existió. El patrón Memento separa las tres
responsabilidades: **quién sabe fotografiarse**, **qué es una fotografía** y
**quién las guarda**.

### Casos de uso concretos

*1. Borradores de nota con historial de versiones (implementado)*
Deshacer, rehacer, volver a cualquier versión (incluso descartada) y
registrar en la historia cuando esté completa.

*2. Recuperación tras cierre inesperado*
La última versión guardada sobrevive a una sesión caída.

*3. Simulación de ajustes de dosis*
Fotografiar la fórmula, probar cambios y volver al estado anterior.

### SEMANA 13 - PATRON DE DISEÑO MEMENTO

## Diagrama UML

```mermaid
classDiagram
    direction LR

    class EncounterDraft {
        <<Originator>>
        -content array
        +edit(changes) list
        +content() array
        +save(label, changedFields) DraftMemento
        +restore(memento) void
    }

    class DraftMemento {
        <<Memento>>
        -sealedState string
        -label string
        -changedFields list
        -takenAt Carbon
        +label() string
        +changedFields() list
        +takenAt() Carbon
        +sealed() string
    }

    class DraftHistory {
        <<Caretaker>>
        -draft ClinicalDraft
        +push(memento) ClinicalDraftVersion
        +undo() DraftMemento
        +redo() DraftMemento
        +version(number) DraftMemento
        +versions() list
        +canUndo() bool
        +canRedo() bool
    }

    class ClinicalDraftController {
        <<cliente>>
        +update(request, draft) JsonResponse
        +undo(request, draft) JsonResponse
        +redo(request, draft) JsonResponse
        +restore(request, draft, version) JsonResponse
        +finalize(request, draft) JsonResponse
    }

    class ClinicalDraftVersion {
        <<Eloquent>>
        +number int
        +label string
        +sealed_state text
        +changed_fields json
        +status string
    }

    class ClinicalCareFacade {
        <<Facade>>
        +attend(...) CareResult
    }

    EncounterDraft ..> DraftMemento : crea y sella / abre y restaura
    DraftHistory o-- DraftMemento : guarda sin leer
    DraftHistory --> ClinicalDraftVersion : persiste
    ClinicalDraftController ..> EncounterDraft : save / restore
    ClinicalDraftController ..> DraftHistory : push / undo / redo
    ClinicalDraftController ..> ClinicalCareFacade : finalize()
```

La clave está en las **dos interfaces del memento**:

- La **estrecha** (`label`, `changedFields`, `takenAt`) es la que usa el
  cuidador. Le basta para listar, ordenar y guardar versiones.
- La **amplia** (el estado completo) sólo la entiende el originador. En C++
  el libro usa clases amigas para lograrlo; PHP no las tiene, así que el
  estado viaja **sellado** (cifrado con la clave de la aplicación) y sólo
  `EncounterDraft` sabe abrirlo.

## ¿ Donde de usa ?

> **Implementación:** el patrón Memento está implementado en
> `backend/app/Support/Drafts/`: el originador `EncounterDraft`, el memento
> `DraftMemento` y el cuidador `DraftHistory`. Lo usa
> `ClinicalDraftController`, y se persiste en `clinical_drafts` y
> `clinical_draft_versions`.

El **originador** es el único que sabe fotografiarse y restaurarse:

```php
final class EncounterDraft
{
    public function save(string $label, array $changedFields = []): DraftMemento
    {
        return new DraftMemento(
            sealedState: Crypt::encryptString(json_encode($this->content)),
            label: $label,
            changedFields: $changedFields,
            takenAt: Carbon::now(),
        );
    }

    public function restore(DraftMemento $memento): void
    {
        $estado = json_decode(Crypt::decryptString($memento->sealed()), true);
        $this->content = $this->only($estado);    // el estado COMPLETO, no una diferencia
    }
}
```

El **memento** es inmutable, `final`, con todas sus propiedades `private
readonly`, y no tiene un solo getter del contenido:

```php
final class DraftMemento
{
    public function __construct(
        private readonly string $sealedState,
        private readonly string $label,
        private readonly array $changedFields,
        private readonly Carbon $takenAt,
    ) {}

    public function label(): string { return $this->label; }
    public function changedFields(): array { return $this->changedFields; }
    public function takenAt(): Carbon { return $this->takenAt->copy(); }
    public function sealed(): string { return $this->sealedState; }   // opaco
}
```

El **cuidador** gestiona la pila sin leer nada ni borrar nada:

```php
final class DraftHistory
{
    public function push(DraftMemento $memento): ClinicalDraftVersion
    {
        // Lo deshecho deja de poder rehacerse: se escribió encima. Pero NO se borra.
        $this->draft->versions()->where('status', 'undone')->update(['status' => 'discarded']);

        return $this->draft->versions()->create([/* número, etiqueta, sellado, campos */]);
    }

    public function undo(): DraftMemento
    {
        $activas = $this->active();
        $activas->last()->update(['status' => 'undone']);

        return $this->toMemento($activas->get($activas->count() - 2));
    }
}
```

Y el **cliente** sólo combina las dos piezas:

```php
$originador = new EncounterDraft($borrador->content);
$originador->restore((new DraftHistory($borrador))->undo());
```

## ¿Para qué se usa?

Para escribir la nota con calma, con un historial seguro:

| Acción | Endpoint | Qué pasa con las versiones |
|---|---|---|
| Crear borrador (opcionalmente desde una plantilla) | `POST /api/clinical-drafts` | v1 «Borrador creado» |
| Guardar cambios | `PATCH /api/clinical-drafts/{id}` | Nueva versión: «Editó diagnósticos, plan de manejo» |
| Deshacer | `POST …/undo` | La última pasa a `undone` |
| Rehacer | `POST …/redo` | La deshecha vuelve a `active` |
| Editar después de deshacer | `PATCH …` | Las `undone` pasan a `discarded`, **no se borran** |
| Volver a la versión N | `POST …/versions/{n}/restore` | Se crea una versión **nueva**: «Restaurada desde la versión N» |
| Registrar en la historia | `POST …/finalize` | Se valida con las **mismas reglas** que una atención normal y pasa por la **fachada → director → builder** |

Ejemplo real del historial de un borrador:

```
v4  actual      Restaurada desde la versión 2
v3  vigente     Editó plan de manejo
v2  descartada  Editó plan de manejo
v1  vigente     Borrador creado
```

Y lo que hay en la base de datos en la columna `sealed_state`:
`eyJpdiI6IkV3a2...` (ni una palabra de la nota en claro).

En la interfaz, la sección **Borradores** tiene el editor, los botones de
deshacer y rehacer, y la lista de versiones con «Volver a esta versión».

## ¿Por qué tiene que ser Memento?

1. **Encapsulamiento.** El estado del borrador sólo lo lee y lo escribe el
   borrador. Una prueba verifica que el controlador no use `->sealed()`, `Crypt`
   ni `sealed_state`.
2. **El cuidador no puede fabricar estados.** Un memento falsificado (sin el
   sellado del originador) se rechaza al restaurar.
3. **Restauración completa.** Volver a una versión devuelve el estado entero,
   incluido que un campo **no existía** todavía.
4. **Cumplimiento normativo.** Ninguna versión se borra: deshacer marca,
   descartar marca y restaurar crea una versión nueva. Todo queda en
   `audit_logs` (`hce.draft.*`).

### La pregunta que conviene tener contestada

**«¿No es lo mismo que el Prototype de la semana 7?»** Los dos copian estado,
pero para cosas distintas:

| | Prototype | Memento |
|---|---|---|
| Para qué copia | Para crear un objeto **nuevo** parecido a otro | Para que **el mismo** objeto vuelva atrás |
| ¿Quién ve la copia? | Cualquiera: el clon es un objeto normal | Nadie salvo el originador: es opaca |
| En este proyecto | `EncounterTemplate::copy()` da un punto de partida | `EncounterDraft::save()` da un punto de retorno |

Y se encadenan: un borrador creado desde una plantilla usa la **copia del
Prototype como versión 1**.

## Pruebas del patrón Memento

| Prueba | Qué verifica |
|---|---|
| `EncounterDraftMementoTest` (unitaria, 7) | Restauración completa, memento inmutable y `final`, interfaz estrecha sin contenido, sellado opaco, rechazo de mementos falsificados, edición que sólo informa cambios reales |
| `ClinicalDraftTest` (integración, 13) | Versión inicial, etiquetas legibles, deshacer y rehacer en orden, límites, que nada se borre, volver a una versión descartada, sellado en BD, plantilla como v1, finalizar por el flujo normal, borrador incompleto rechazado, privacidad por autor, que el controlador no lea mementos |


# Semana 14 — Patrones de comportamiento: Observer, State y Visitor

La semana 13 abrió los patrones de comportamiento; esta semana los completa con
tres que vuelven a apoyarse en lo construido:

| Patrón | Módulo | Se apoya en |
|---|---|---|
| **Observer** | Canal de lecturas IoT con suscriptores (`Support/Iot/Observers`) | Factory Method (publica), Singleton (auditoría), Mediator (alertas) |
| **State** | Ciclo de vida del tratamiento de un paciente (`Support/Treatments/States`) | Composite (fases), Iterator (agenda del día) |
| **Visitor** | Costo, CarePlan FHIR y checklist del protocolo (`Support/Treatments/Visitors`) | Composite (el árbol que se visita), Abstract Factory (FHIR) |

Suite tras la semana 14: **356 pruebas, 1311 aserciones**.

## Patrón de Diseño: Observer

### ¿Por qué Observer en este proyecto?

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

### Casos de uso concretos

*1. Difusión de lecturas IoT (implementado)*
Auditoría, alertas clínicas y tendencias reciben cada lectura sin que la
fábrica sepa que existen.

*2. Notificación al paciente*
Un observador que envíe un SMS al paciente cuando su lectura sale de rango.

*3. Panel en tiempo real*
Un observador que publique la lectura por WebSocket para el tablero de
enfermería.

### SEMANA 14 - PATRON DE DISEÑO OBSERVER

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

## ¿ Donde de usa ?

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

## Pruebas del patrón Observer

| Prueba | Qué verifica |
|---|---|
| `ReadingObserverTest` (integración, 12) | Interfaces nativas `SplSubject`/`SplObserver`, que fábrica y controlador no conozcan observadores, difusión a los tres suscriptores, `attach`/`detach` en caliente, observador añadido al vuelo, tendencia en subida, cálculo de dirección (5 series), lecturas sin paciente |
| `DeviceReadingIngestionTest` y `ClinicalAlertMediatorTest` (existentes) | Que la auditoría y las alertas sigan funcionando igual, ahora como observadores |


## Patrón de Diseño: State

### ¿Por qué State en este proyecto?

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

### Casos de uso concretos

*1. Ciclo de vida del tratamiento de un paciente (implementado)*
Programado → Activo (fase N) → Suspendido / Completado / Cancelado.

*2. Ciclo de vida de una cita*
Solicitada → Confirmada → Atendida / No asistió / Cancelada.

*3. Ciclo de vida de una orden de laboratorio*
Ordenada → Muestra tomada → En proceso → Resultado disponible.

### SEMANA 14 - PATRON DE DISEÑO STATE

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

## ¿ Donde de usa ?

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

## Pruebas del patrón State

| Prueba | Qué verifica |
|---|---|
| `PatientTreatmentStateTest` (integración, 21) | Acciones admitidas por cada estado (5 estados), contexto sin condicionales, estados finales sin sobreescrituras, ciclo completo, agenda que avanza con los días (Iterator), avanzar en la última fase completa, suspender y reanudar, 409 en 5 transiciones inválidas, motivo obligatorio, bitácora y auditoría, permisos por rol |


## Patrón de Diseño: Visitor

### ¿Por qué Visitor en este proyecto?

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

### Casos de uso concretos

*1. Costo, CarePlan FHIR y checklist del protocolo (implementado)*
Tres visitantes sobre el mismo árbol, sin tocar sus clases.

*2. Validación clínica del protocolo*
Un visitante que compruebe dosis máximas por principio activo.

*3. Exportación a PDF*
Un visitante que dibuje cada tipo de nodo con su propio formato.

### SEMANA 14 - PATRON DE DISEÑO VISITOR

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

## ¿ Donde de usa ?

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

## Pruebas del patrón Visitor

| Prueba | Qué verifica |
|---|---|
| `TreatmentVisitorTest` (unitaria, 10) | Doble despacho en los 5 nodos, `accept` en el contrato, costo por fase y total, tomas leídas de la frecuencia, medicamento sin tarifa, CarePlan FHIR por tipo de actividad, checklist por fase, subfases anidadas, visitante nuevo sin tocar el árbol, ningún `instanceof` |
| `TreatmentStepsTest` (integración) | Los tres reportes por la API y el rechazo de un reporte inexistente |


# Semana 15 — Patrones de comportamiento: Command, Strategy y Template Method

| Patrón | Módulo | Se apoya en |
|---|---|---|
| **Command** | Órdenes clínicas con anulación y ejecución diferida (`Support/Orders`) | State (receptor), Mediator (receptor), la cola de Redis |
| **Strategy** | Interpretación de signos vitales según el paciente (`Support/Iot/Interpretation`) | Factory Method (contexto), Observer y Mediator (reciben la severidad) |
| **Template Method** | Reportes institucionales (`Support/Reports`) | Flyweight (CIE-10), State, Singleton; antecedentes en el Factory Method y el Builder |

Strategy y Template Method se presentan juntos porque resuelven lo mismo —«una
parte del algoritmo cambia»— de formas opuestas: composición frente a herencia.
Al final de la sección de Template Method está la comparación.

Suite completa tras la semana 15: **405 pruebas, 1506 aserciones**.

## Patrón de Diseño: Command

### ¿Por qué Command en este proyecto?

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

### Casos de uso concretos

*1. Órdenes clínicas con anulación y ejecución diferida (implementado)*
Iniciar protocolo, suspender tratamiento y tarea para enfermería.

*2. Órdenes de laboratorio e imágenes*
Un `OrderLabTestCommand` que cree la solicitud en el sistema del laboratorio y
la anule si se ordenó por error.

*3. Macros de atención*
Un comando compuesto («ingreso de paciente diabético») que ejecute varias
órdenes y las deshaga todas juntas.

### SEMANA 15 - PATRON DE DISEÑO COMMAND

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

## ¿ Donde de usa ?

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

## Pruebas del patrón Command

| Prueba | Qué verifica |
|---|---|
| `ClinicalOrderCommandTest` (integración, 16) | Contrato `execute`/`undo`, invocador y controlador sin comandos concretos, ejecución sobre el receptor, validación por comando, anulación de cada tipo, respeto de las reglas del State al deshacer, ventana de 24 h, doble anulación, cola (encolar → ejecutar job), cancelar una orden programada, orden fallida, auditoría y permisos |


## Patrón de Diseño: Strategy

### ¿Por qué Strategy en este proyecto?

Desde la semana 4, cada producto del Factory Method decide si una lectura es
normal, de alerta o crítica, con **umbrales fijos de adulto**. Pero el mismo
valor no significa lo mismo en todos los pacientes:

| Lectura | Adulto | Otro paciente |
|---|---|---|
| Glucosa en ayunas 100 mg/dL | Normal | **Alerta en una gestante** (meta < 95) |
| Glucosa 65 mg/dL | Alerta | **Crítica en un adulto mayor** (la hipoglucemia es más peligrosa) |
| Presión 145/85 | Alerta | **Normal en un adulto mayor** (meta < 150) |
| Presión 165/100 | Alerta | **Crítica en una gestante** (rango de preeclampsia severa) |
| Presión 132/82 | Normal | **Alerta en un adolescente** (meta < 130/80) |

Meter eso dentro de cada producto sería un
`if ($gestante) … elseif ($mayor) … elseif ($adolescente)` en tres clases, y
cada perfil nuevo obligaría a tocar las tres. El patrón Strategy saca cada
**criterio completo** a su propia clase, intercambiable, y se elige uno según
el paciente en el momento de registrar la lectura.

### Casos de uso concretos

*1. Interpretación de signos vitales según el paciente (implementado)*
Adulto, gestante, adulto mayor y adolescente.

*2. Cálculo de dosis*
Dosis fija de adulto, por peso en pediatría (mg/kg) o ajustada por función
renal (Cockcroft-Gault).

*3. Priorización del triaje*
Manchester, ESI o el triaje colombiano de la Res. 5596 de 2015, según la
institución.

### SEMANA 15 - PATRON DE DISEÑO STRATEGY

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ReadingInterpretation {
        <<interface Strategy>>
        +key() string
        +label() string
        +glucose(mgPerDl, fasting) ReadingSeverity
        +bloodPressure(systolic, diastolic) ReadingSeverity
        +oxygenSaturation(percentage) ReadingSeverity
        +targets() array
    }

    class AdultInterpretation {
        <<ConcreteStrategy>>
    }
    class PregnancyInterpretation {
        <<ConcreteStrategy>>
    }
    class ElderlyInterpretation {
        <<ConcreteStrategy>>
    }
    class PediatricInterpretation {
        <<ConcreteStrategy>>
    }

    class ClinicalReading {
        <<Context · producto del Factory Method>>
        +severity() ReadingSeverity
        +interpretWith(strategy) ReadingSeverity
    }
    class GlucoseReading
    class BloodPressureReading
    class OxygenSaturationReading

    class InterpretationResolver {
        +for(patient) ReadingInterpretation
        +catalog()$ array
    }

    class DeviceReadingFactory {
        <<Client · Factory Method>>
        +ingest(payload, patientId, request) DeviceReading
    }

    ReadingInterpretation <|.. AdultInterpretation
    ReadingInterpretation <|.. PregnancyInterpretation
    ReadingInterpretation <|.. ElderlyInterpretation
    ReadingInterpretation <|.. PediatricInterpretation

    ClinicalReading <|.. GlucoseReading
    ClinicalReading <|.. BloodPressureReading
    ClinicalReading <|.. OxygenSaturationReading
    ClinicalReading ..> ReadingInterpretation : delega el juicio

    InterpretationResolver ..> ReadingInterpretation : elige según el paciente
    DeviceReadingFactory ..> InterpretationResolver : for(paciente)
    DeviceReadingFactory ..> ClinicalReading : interpretWith(estrategia)
```

Lo que define el patrón está en una sola flecha: **el producto delega el
juicio en la estrategia**, y la estrategia es la interfaz, no ninguna clase
concreta. La fábrica tampoco conoce las cuatro estrategias: pide «la que toca»
al resolver y se la pasa al producto.

## ¿ Donde de usa ?

> **Implementación:** el patrón Strategy está implementado en
> `backend/app/Support/Iot/Interpretation/`: la interfaz
> `ReadingInterpretation`, las cuatro estrategias concretas y el
> `InterpretationResolver`. Los contextos son los productos del Factory Method
> (`GlucoseReading`, `BloodPressureReading`, `OxygenSaturationReading`), y la
> estrategia se elige en `DeviceReadingFactory::ingest()`.

El **producto** sabe qué medir; la **estrategia** sabe cómo juzgarlo:

```php
final class GlucoseReading implements ClinicalReading
{
    /** Criterio por defecto: el del adulto, el mismo que hubo siempre. */
    public function severity(): ReadingSeverity
    {
        return $this->interpretWith(new AdultInterpretation);
    }

    public function interpretWith(ReadingInterpretation $strategy): ReadingSeverity
    {
        return $strategy->glucose($this->mgPerDl, $this->fasting);
    }
}
```

Cada **estrategia** es un algoritmo completo:

```php
final class PregnancyInterpretation implements ReadingInterpretation
{
    public function glucose(float $mgPerDl, bool $fasting): ReadingSeverity
    {
        if ($mgPerDl < 54 || $mgPerDl > 250) {
            return ReadingSeverity::Critical;
        }

        if ($mgPerDl < 70) {
            return ReadingSeverity::Warning;
        }

        // Diabetes gestacional: meta en ayunas < 95, no < 126.
        return $mgPerDl >= ($fasting ? 95.0 : 140.0) ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }
}
```

El **resolver** es el único sitio donde se decide qué tipo de paciente es:

```php
public function for(?User $patient): ReadingInterpretation
{
    $edad = $patient?->age();

    return match (true) {
        (bool) $patient?->is_pregnant => new PregnancyInterpretation,   // primero: metas más estrictas
        $edad !== null && $edad < 18 => new PediatricInterpretation,
        $edad !== null && $edad >= 65 => new ElderlyInterpretation,
        default => new AdultInterpretation,
    };
}
```

Y la **fábrica** (el Factory Method de la semana 4) sólo cambia en dos líneas:

```php
$criterio = app(InterpretationResolver::class)->for($patientId ? User::find($patientId) : null);

$record = DeviceReading::create([
    'severity' => $reading->interpretWith($criterio),
    'interpretation' => $criterio->key(),   // con qué criterio se juzgó
    // …
]);
```

## ¿Para qué se usa?

Para que la criticidad de una lectura dependa del paciente al que se le tomó.
Como la severidad es la que reciben las alertas (Mediator) y las tendencias
(Observer), el cambio se propaga solo: **la misma presión de 165/100 no genera
alerta en un adulto y sí en una gestante**.

| Estrategia | Se elige si… | Diferencia principal con el adulto |
|---|---|---|
| `adult` | 18 a 64 años | — (los umbrales de siempre) |
| `pregnancy` | `is_pregnant` | Glucosa en ayunas < 95; ≥ 160/110 es crítica; SpO₂ < 94 crítica |
| `elderly` | 65 años o más | Meta de presión < 150; glucosa < 70 ya es crítica |
| `pediatric` | Menor de 18 años | Presión ≥ 130/80 es alerta; glucosa en ayunas ≥ 100 es alerta |

> Los umbrales son de **referencia y están simplificados** con fines
> académicos. La estrategia pediátrica sólo cubre adolescentes, porque en niños
> pequeños la presión se interpreta por percentiles de talla y edad.

Cada lectura guarda **con qué criterio se juzgó**
(`device_readings.interpretation`). Si mañana la paciente deja de estar
embarazada, la lectura de hoy se sigue explicando por el criterio de hoy.

| Endpoint | Para qué |
|---|---|
| `GET /api/reading-interpretations?patient_id=` | Las cuatro estrategias con sus metas, y cuál aplica al paciente |
| `PATCH /api/patients/{id}/profile` | Marcar o desmarcar la gestación (sólo el médico) |

En la interfaz, **Signos vitales** muestra, al elegir el paciente, con qué
criterio se juzgará la lectura y sus metas, con la casilla **Gestante** para el
médico. La tabla de lecturas tiene una columna nueva, **Criterio**.

## ¿Por qué tiene que ser Strategy?

1. **El algoritmo completo es intercambiable.** No es un parámetro (un umbral
   distinto): cada perfil cambia la regla entera, incluso en qué dirección es
   más estricto. El adulto mayor es más permisivo con la presión y más estricto
   con la hipoglucemia.
2. **Ningún condicional por perfil.** Una prueba verifica que la fábrica no
   mencione ninguna estrategia concreta ni `is_pregnant`.
3. **Se elige en tiempo de ejecución**, con datos del paciente que cambian (la
   gestación).
4. **No rompió nada.** La estrategia de adulto tiene exactamente los umbrales
   de la semana 4; todas las pruebas de criticidad anteriores siguen pasando
   sin cambios.

## Pruebas del patrón Strategy

| Prueba | Qué verifica |
|---|---|
| `ReadingInterpretationStrategyTest` (integración, 23) | Contrato común de las 4 estrategias, el mismo producto juzgado distinto, umbrales de adulto conservados, elección por perfil (5 perfiles, incluida gestante adolescente), sin paciente = adulto, la misma lectura en distintos pacientes (9 casos), propagación al Mediator, cambio de perfil sin reescribir lecturas pasadas, catálogo, permisos y que la fábrica no conozca estrategias concretas |


## Patrón de Diseño: Template Method

### ¿Por qué Template Method en este proyecto?

**Una aclaración honesta primero:** este patrón ya estaba en el proyecto, aunque
nunca se documentó con su nombre.

- `DeviceReadingFactory::ingest()` (semana 4) es `final` y fija los pasos:
  validar → crear el producto → guardar → publicar. Las subclases sólo rellenan
  `makeReading()` y `payloadRules()`.
- `EncounterDirector::construct()` (semana 6) es `final` y fija la secuencia de
  la nota: encabezado → anamnesis → secciones propias → diagnósticos → plan →
  cierre. Cada director rellena `assembleSpecificSections()`.

Los dos son métodos plantilla. Esta semana se aplica el patrón **de forma
explícita y completa**, incluidos los **ganchos**, en un módulo nuevo:
**reportes institucionales**.

Todo reporte de una institución de salud sigue los mismos pasos. Si cada uno
los escribe a su manera, tarde o temprano alguien olvida uno: un reporte que no
verifica el rol, otro que no queda auditado, otro que expone nombres al personal
administrativo. El patrón fija **el orden de los pasos en un método que nadie
puede redefinir**, y deja variar sólo lo que de verdad cambia entre reportes.

### Casos de uso concretos

*1. Reportes institucionales (implementado)*
RIPS por diagnóstico, seguimiento de tratamientos y lecturas críticas por mes.

*2. Importación de datos de otro prestador*
Leer → validar → mapear al modelo propio → guardar → auditar, con un paso de
mapeo distinto para FHIR, RDA o CSV.

*3. Cierre de turno*
Recoger pendientes → asignar al turno siguiente → notificar → firmar, con
variantes por servicio.

### SEMANA 15 - PATRON DE DISEÑO TEMPLATE METHOD

## Diagrama UML

```mermaid
classDiagram
    direction TB

    class ClinicalReport {
        <<AbstractClass>>
        +generate(requester, filters) array
        +toCsv(report)$ string
        +key() string*
        +title() string*
        +description() string*
        +columns() array*
        #collect(filters) array*
        +allowedRoles() list
        #requiresAnonymization(requester) bool
        #summarize(rows) array
        -authorize(requester) void
        -anonymize(rows) array
    }

    class RipsDiagnosisReport {
        <<ConcreteClass>>
        #collect(filters) array
        +allowedRoles() list
        #summarize(rows) array
    }

    class TreatmentAdherenceReport {
        <<ConcreteClass>>
        #collect(filters) array
        #requiresAnonymization(requester) bool
        #summarize(rows) array
    }

    class CriticalReadingsReport {
        <<ConcreteClass>>
        #collect(filters) array
        +allowedRoles() list
        #summarize(rows) array
    }

    class Cie10Catalog {
        <<Flyweight>>
    }
    class PatientTreatment {
        <<State>>
    }
    class AuditLogger {
        <<Singleton>>
    }

    class ReportController {
        <<cliente>>
        +show(request, key) JsonResponse
    }

    ClinicalReport <|-- RipsDiagnosisReport
    ClinicalReport <|-- TreatmentAdherenceReport
    ClinicalReport <|-- CriticalReadingsReport

    ClinicalReport ..> AuditLogger : paso 5, siempre
    RipsDiagnosisReport ..> Cie10Catalog : descripción oficial
    TreatmentAdherenceReport ..> PatientTreatment
    ReportController ..> ClinicalReport : generate()
```

En el diagrama hay tres clases de métodos, y esa distinción es el patrón:

| Tipo | Métodos | ¿La subclase…? |
|---|---|---|
| **Método plantilla** | `generate()` (`final`) | **No puede** redefinirlo |
| **Operaciones abstractas** (`*`) | `collect`, `columns`, `title`, `key`, `description` | **Debe** implementarlas |
| **Ganchos** | `allowedRoles`, `requiresAnonymization`, `summarize` | **Puede** redefinirlos; tienen un valor por defecto |

## ¿ Donde de usa ?

> **Implementación:** el patrón Template Method está implementado en
> `backend/app/Support/Reports/`: la clase abstracta `ClinicalReport` y sus
> tres subclases. Lo usa `ReportController`. Antecedentes en el proyecto:
> `DeviceReadingFactory::ingest()` y `EncounterDirector::construct()`.

El **método plantilla**:

```php
abstract class ClinicalReport
{
    final public function generate(User $requester, array $filters = []): array
    {
        $this->authorize($requester);                                   // 1. siempre

        $filas = $this->collect($filters);                              // 2. ABSTRACTO

        $anonimizado = $this->requiresAnonymization($requester);        // 3. GANCHO
        if ($anonimizado) {
            $filas = $this->anonymize($filas);
        }

        $resumen = $this->summarize($filas);                            // 4. GANCHO

        AuditLogger::getInstance()->record(action: 'hce.report.generated', /* … */);   // 5. siempre

        return ['title' => $this->title(), 'columns' => $this->columns(), 'rows' => $filas, /* … */];
    }

    // Ganchos con comportamiento por defecto:
    public function allowedRoles(): array { return UserRole::cases(); }
    protected function requiresAnonymization(User $requester): bool { return false; }
    protected function summarize(array $rows): array { return ['total' => count($rows)]; }
}
```

Una **subclase** sólo escribe lo suyo. El seguimiento de tratamientos redefine
el gancho de anonimización: el médico ve nombres, el administrativo ve
seudónimos. El paso de anonimizar lo ejecuta la plantilla; el reporte sólo dice
**cuándo** hace falta:

```php
final class TreatmentAdherenceReport extends ClinicalReport
{
    protected function requiresAnonymization(User $requester): bool
    {
        return $requester->role !== UserRole::Medico;
    }

    protected function collect(array $filters): array
    {
        return PatientTreatment::query()->get()->map(fn ($t) => [
            'patient' => $t->patient?->name,
            'state' => $t->state()->label(),
            // …
        ])->all();
    }
}
```

## ¿Para qué se usa?

Para generar los reportes de la institución, todos con las mismas garantías.

| Reporte | Lo ven | Anonimiza | Fuente |
|---|---|---|---|
| **Diagnósticos por CIE-10 (RIPS)** | Médico, administrativo | No (filas agregadas) | Notas de atención + Flyweight CIE-10 |
| **Seguimiento de tratamientos** | Todos | **Sí, salvo para el médico** | Tratamientos (State) |
| **Lecturas críticas por mes** | Médico, enfermero | No (filas agregadas) | Lecturas IoT, con el criterio de la Strategy |

El RIPS aprovecha el Flyweight de la semana 10: si dos médicos escribieron `I10`
con textos distintos («Hipertensión esencial», «HTA»), el reporte los cuenta
juntos con la **descripción oficial** del catálogo.

| Endpoint | Para qué |
|---|---|
| `GET /api/reports` | Catálogo, con qué reportes puede ver el rol conectado |
| `GET /api/reports/{key}` | El reporte en JSON (filtros `from`/`to` en el RIPS) |
| `GET /api/reports/{key}?format=csv` | El mismo reporte en CSV: `toCsv()` también es `final` |

En la interfaz, la sección nueva **Reportes** lista los reportes (los no
disponibles para el rol salen deshabilitados), los muestra en una tabla y los
descarga en CSV.

## ¿Por qué tiene que ser Template Method?

1. **Ningún reporte se salta un paso.** `generate()` es `final`: no existe un
   reporte sin autorización o sin auditoría. Una prueba lo verifica por
   reflexión en las tres subclases.
2. **El orden es parte de la regla.** Anonimizar **antes** de resumir y de
   auditar asegura que el nombre nunca llega al resumen ni al registro.
3. **Las subclases son pequeñas.** Cada una escribe su consulta y sus columnas,
   y redefine sólo los ganchos que necesita (otra prueba verifica cuáles).
4. **Un reporte nuevo hereda gratis** la autorización, la anonimización, la
   auditoría y la exportación CSV.

### La pregunta que conviene tener contestada

**«¿Por qué aquí herencia y en las lecturas Strategy?»** Los dos patrones
resuelven «una parte del algoritmo cambia», y esta semana conviven a propósito:

| | Template Method (reportes) | Strategy (lecturas) |
|---|---|---|
| Mecanismo | **Herencia**: la subclase rellena pasos | **Composición**: se inyecta un objeto |
| Qué varía | **Algunos pasos** de un algoritmo fijo | **El algoritmo completo** |
| Cuándo se elige | Al **escribir** la clase | En **tiempo de ejecución**, según el paciente |
| Por qué aquí | El esqueleto (autorizar, auditar…) **no debe** cambiar nunca | El mismo paciente cambia de criterio (embarazo) |

## Pruebas del patrón Template Method

| Prueba | Qué verifica |
|---|---|
| `ClinicalReportTemplateTest` (integración, 10) | Clase abstracta con `generate()` y `toCsv()` `final`, operaciones abstractas frente a ganchos, qué ganchos redefine cada reporte, RIPS con descripción oficial (Flyweight), anonimización según quién pide, agrupación de lecturas críticas, roles aplicados por la plantilla, auditoría de todo reporte, CSV común, reporte inexistente |


# UML global del proyecto

## Arquitectura por capas y módulos

```mermaid
flowchart TB
    subgraph FE["Frontend · Vue 3 + Vite"]
        direction TB
        Shell["AppShell<br/>navegación por secciones"]
        Vistas["OverviewView · DeviceReadingsView · EncountersView<br/>InteractionsView · InteroperabilityView · SessionsView · AuditView"]
        ApiJs["services/api.js<br/>Sanctum (cookie de sesión + CSRF)"]
        Shell --> Vistas --> ApiJs
    end

    subgraph API["API REST · Laravel 12 (routes/api.php)"]
        direction TB
        AuthC["AuthController<br/>SessionController"]
        DevC["DeviceReadingController"]
        EncC["ClinicalEncounterController"]
        TplC["ClinicalTemplateController"]
        IntC["InteractionCheckController"]
        ExpC["ClinicalExportController"]
        AudC["AuditLogController"]
    end

    subgraph DOM["Dominio · backend/app/Support"]
        direction TB
        S1["Audit/ — SINGLETON<br/>AuditLogger"]
        S2["Iot/ — FACTORY METHOD<br/>DeviceReadingFactory + ClinicalReading"]
        S3["Encounters/ — BUILDER<br/>ClinicalNoteBuilder + Directores"]
        S4["Templates/ — PROTOTYPE<br/>EncounterTemplate + TemplateRegistry"]
        S5["Interop/ — ABSTRACT FACTORY<br/>ClinicalExchangeFactory + 3 familias"]
        S6["Interactions/ — ADAPTER<br/>DrugInteractionChecker + 2 adaptadores"]
    end

    subgraph EXT["Fuentes externas — código que no controlamos"]
        direction LR
        X1["RxNav · National Library of Medicine<br/>códigos RxCUI, respuesta en inglés"]
        X2["Vademécum institucional<br/>archivo CSV local"]
    end

    subgraph DB["Persistencia · MySQL 8.4"]
        direction LR
        T1[(users)]
        T2[(audit_logs)]
        T3[(device_readings)]
        T4[(clinical_encounters)]
        T5[(clinical_templates)]
    end

    ApiJs -->|HTTP JSON| API

    AuthC --> S1
    AudC --> S1
    DevC --> S2
    EncC --> S3
    TplC --> S4
    IntC --> S6
    ExpC --> S5

    S2 -.audita.-> S1
    S3 -.signos vitales.-> S2
    S4 -.rellena el payload.-> S3
    S5 -.observaciones.-> S2
    EncC -.verifica la fórmula.-> S6

    S6 -->|adaptador| X1
    S6 -->|adaptador| X2

    S1 --> T2
    S2 --> T3
    S3 --> T4
    S4 --> T5
    S1 --> T1
```

Las flechas punteadas entre módulos son las que importan: **ningún patrón vive
aislado**. El Builder toma del Factory Method los signos vitales ya
normalizados, el Prototype alimenta al Builder con una copia de la plantilla, el
Abstract Factory exporta esas mismas lecturas, el Adapter verifica la fórmula que
queda en la nota recién registrada, y todos escriben en el Singleton de
auditoría.

El subgrafo de la derecha es lo que distingue al Adapter de los cinco
creacionales: es el único módulo que se comunica con **código que no es
nuestro**, y por eso es el único que necesita traductores.

## Cómo se encadenan los seis patrones

```mermaid
classDiagram
    direction LR

    class AuditLogger {
        <<Singleton>>
        +getInstance() AuditLogger
        +record(action, actorId, subjectType, subjectId, metadata) AuditLog
    }

    class DeviceReadingFactory {
        <<Factory Method>>
        +ingest(payload, patientId, request) DeviceReading
        #makeReading(payload) ClinicalReading
    }

    class EncounterDirector {
        <<Director>>
        +construct(payload, patient, professional) ClinicalNote
    }

    class ClinicalNoteBuilder {
        <<Builder>>
        +withDeviceReadings(readings) self
        +build() ClinicalNote
    }

    class EncounterTemplate {
        <<Prototype>>
        +copy() EncounterTemplate
        +fromEncounter(encounter, key, name) EncounterTemplate
        +toPayload() array
    }

    class ClinicalExchangeFactory {
        <<Abstract Factory>>
        +createPatientSerializer() PatientSerializer
        +createObservationSerializer() ObservationSerializer
        +createEnvelope() ExchangeEnvelope
    }

    class ClinicalRecordExporter {
        +export(patient, request, limit) array
    }

    class DrugInteractionChecker {
        <<Adapter — Target>>
        +check(activeIngredients) InteractionReport
        +source() string
    }

    class RxNavClient {
        <<Adaptee externo>>
        +findInteractionsFromList(rxcuis) array
    }

    class VademecumNacionalReader {
        <<Adaptee externo>>
        +buscarPorPrincipio(principio) array
    }

    class User {
        <<Eloquent>>
    }
    class DeviceReading {
        <<Eloquent>>
    }
    class ClinicalEncounter {
        <<Eloquent>>
    }
    class ClinicalTemplate {
        <<Eloquent>>
    }
    class AuditLog {
        <<Eloquent>>
    }

    class DeviceReadingController {
        <<API>>
    }
    class ClinicalEncounterController {
        <<API>>
    }
    class ClinicalTemplateController {
        <<API>>
    }
    class ClinicalExportController {
        <<API>>
    }
    class InteractionCheckController {
        <<API>>
    }
    class AuthController {
        <<API>>
    }

    DeviceReadingController ..> DeviceReadingFactory
    ClinicalEncounterController ..> EncounterDirector
    ClinicalTemplateController ..> EncounterTemplate
    ClinicalExportController ..> ClinicalRecordExporter

    DeviceReadingFactory --> DeviceReading : normaliza y persiste
    EncounterDirector --> ClinicalNoteBuilder : dirige los pasos
    ClinicalNoteBuilder ..> DeviceReading : incorpora signos vitales
    ClinicalNoteBuilder --> ClinicalEncounter : nota validada
    EncounterTemplate ..> ClinicalEncounter : fromEncounter() despersonaliza
    EncounterTemplate --> ClinicalTemplate : se guarda el prototipo
    EncounterTemplate ..> EncounterDirector : toPayload() rellena huecos
    ClinicalRecordExporter --> ClinicalExchangeFactory : familia del estandar
    ClinicalRecordExporter ..> DeviceReading : observaciones
    ClinicalRecordExporter ..> User : paciente

    DeviceReadingFactory ..> AuditLogger : iot.reading.ingested
    ClinicalEncounterController ..> AuditLogger : hce.encounter.created
    ClinicalTemplateController ..> AuditLogger : hce.template.saved
    ClinicalRecordExporter ..> AuditLogger : hce.export.generated
    InteractionCheckController ..> AuditLogger : hce.interaction.checked
    AuthController ..> AuditLogger : auth.login.succeeded
    AuditLogger --> AuditLog : persiste el evento

    InteractionCheckController ..> DrugInteractionChecker : verifica una fórmula
    ClinicalEncounterController ..> DrugInteractionChecker : verifica la fórmula de la nota
    DrugInteractionChecker ..> RxNavClient : un adaptador lo envuelve
    DrugInteractionChecker ..> VademecumNacionalReader : el otro adaptador lo envuelve
```
