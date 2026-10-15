# Patrón Facade en el código

## ¿Dónde se usa?

En el módulo de **atención clínica completa** (`backend/app/Support/Care`).

| Rol GoF | Archivo |
|---|---|
| **Facade** | `backend/app/Support/Care/ClinicalCareFacade.php` |
| Resultado | `backend/app/Support/Care/CareResult.php` |
| Subsistema · Prototype | `Support/Templates/TemplateLibrary.php` |
| Subsistema · Composite | `Support/Treatments/TreatmentProtocolCatalog.php` |
| Subsistema · Builder | `Support/Encounters/EncounterDirectorResolver.php` |
| Subsistema · Adapter | `Support/Interactions/InteractionCheckerResolver.php` |
| Subsistema · Abstract Factory + Decorator | `Support/Interop/ClinicalRecordExporter.php` |
| Subsistema · Singleton | `Support/Audit/AuditLogger.php` |
| Quién lo usa | `backend/app/Http/Controllers/Api/ClinicalCareController.php` |
| Pruebas del patrón | `tests/Feature/ClinicalCareFacadeTest.php` |

## ¿Por qué Facade en este proyecto?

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

## Casos de uso concretos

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

## El código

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

## Pruebas

```bash
cd backend && php artisan test --filter="ClinicalCareFacadeTest"
```
