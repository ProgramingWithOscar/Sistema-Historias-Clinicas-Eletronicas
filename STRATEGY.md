# Patrón Strategy en el código

## ¿Dónde se usa?

En la **interpretación de signos vitales** (`backend/app/Support/Iot/Interpretation`).

| Rol GoF | Archivo |
|---|---|
| **Strategy** | `backend/app/Support/Iot/Interpretation/ReadingInterpretation.php` |
| **ConcreteStrategy** | `AdultInterpretation.php`, `PregnancyInterpretation.php`, `ElderlyInterpretation.php`, `PediatricInterpretation.php` |
| **Context** | `Support/Iot/Readings/GlucoseReading.php`, `BloodPressureReading.php`, `OxygenSaturationReading.php` (`interpretWith`) |
| Elección de la estrategia | `InterpretationResolver.php` |
| Quién la usa | `backend/app/Support/Iot/DeviceReadingFactory.php` (`ingest`) |
| Migración | `2026_12_04_090000_add_interpretation_profile.php` (`users.is_pregnant`, `device_readings.interpretation`) |
| Vista | `frontend/src/components/views/DeviceReadingsView.vue` (criterio del paciente y columna «Criterio») |
| Pruebas del patrón | `tests/Feature/ReadingInterpretationStrategyTest.php` |

## ¿Por qué Strategy en este proyecto?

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

## Casos de uso concretos

*1. Interpretación de signos vitales según el paciente (implementado)*
Adulto, gestante, adulto mayor y adolescente.

*2. Cálculo de dosis*
Dosis fija de adulto, por peso en pediatría (mg/kg) o ajustada por función
renal (Cockcroft-Gault).

*3. Priorización del triaje*
Manchester, ESI o el triaje colombiano de la Res. 5596 de 2015, según la
institución.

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

## El código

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

## Pruebas

| Prueba | Qué verifica |
|---|---|
| `ReadingInterpretationStrategyTest` (integración, 23) | Contrato común de las 4 estrategias, el mismo producto juzgado distinto, umbrales de adulto conservados, elección por perfil (5 perfiles, incluida gestante adolescente), sin paciente = adulto, la misma lectura en distintos pacientes (9 casos), propagación al Mediator, cambio de perfil sin reescribir lecturas pasadas, catálogo, permisos y que la fábrica no conozca estrategias concretas |
