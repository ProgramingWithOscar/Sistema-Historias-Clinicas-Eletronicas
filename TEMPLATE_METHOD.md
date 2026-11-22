# Patrón Template Method en el código

## ¿Dónde se usa?

En los **reportes institucionales** (`backend/app/Support/Reports`).

| Rol GoF | Archivo |
|---|---|
| **AbstractClass** | `backend/app/Support/Reports/ClinicalReport.php` (`generate()` es `final`) |
| **ConcreteClass** | `RipsDiagnosisReport.php`, `TreatmentAdherenceReport.php`, `CriticalReadingsReport.php` |
| Quién lo usa | `backend/app/Http/Controllers/Api/ReportController.php` |
| Antecedentes en el proyecto | `Support/Iot/DeviceReadingFactory.php` (`ingest`), `Support/Encounters/Directors/EncounterDirector.php` (`construct`) |
| Vista | `frontend/src/components/views/ReportsView.vue` |
| Pruebas del patrón | `tests/Feature/ClinicalReportTemplateTest.php` |

## ¿Por qué Template Method en este proyecto?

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

## Casos de uso concretos

*1. Reportes institucionales (implementado)*
RIPS por diagnóstico, seguimiento de tratamientos y lecturas críticas por mes.

*2. Importación de datos de otro prestador*
Leer → validar → mapear al modelo propio → guardar → auditar, con un paso de
mapeo distinto para FHIR, RDA o CSV.

*3. Cierre de turno*
Recoger pendientes → asignar al turno siguiente → notificar → firmar, con
variantes por servicio.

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

## El código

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

## Pruebas

| Prueba | Qué verifica |
|---|---|
| `ClinicalReportTemplateTest` (integración, 10) | Clase abstracta con `generate()` y `toCsv()` `final`, operaciones abstractas frente a ganchos, qué ganchos redefine cada reporte, RIPS con descripción oficial (Flyweight), anonimización según quién pide, agrupación de lecturas críticas, roles aplicados por la plantilla, auditoría de todo reporte, CSV común, reporte inexistente |
