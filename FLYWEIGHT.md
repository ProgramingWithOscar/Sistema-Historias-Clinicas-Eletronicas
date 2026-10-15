# Patrón Flyweight en el código

## ¿Dónde se usa?

En el módulo de **vocabularios clínicos controlados** (`backend/app/Support/Vocabulary`).

| Rol GoF | Archivo |
|---|---|
| **Flyweight** | `backend/app/Support/Vocabulary/Contracts/ClinicalConcept.php` |
| **ConcreteFlyweight** | `Concepts/Cie10Concept.php`, `Concepts/LoincConcept.php` |
| **FlyweightFactory** (abstracta, con el pool) | `ConceptFactory.php` |
| Fábricas concretas | `Cie10Catalog.php`, `LoincCatalog.php` |
| Cliente | `Support/Encounters/Parts/Diagnosis.php` |
| Datos del vocabulario | `database/data/cie10.csv`, `database/data/loinc.csv` |
| Quién lo expone | `backend/app/Http/Controllers/Api/VocabularyController.php` |
| Autocompletado | `frontend/src/components/ui/Cie10Picker.vue` |
| Pruebas del patrón | `tests/Unit/ClinicalVocabularyFlyweightTest.php`, `tests/Feature/VocabularyTest.php` |

## ¿Por qué Flyweight en este proyecto?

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

## Casos de uso concretos

*1. Vocabularios clínicos controlados (implementado)*
CIE-10 para diagnósticos y LOINC para observables, con la misma fábrica.

*2. Principios activos y presentaciones*
Cada prescripción guarda hoy el nombre del fármaco; su código ATC, sus
presentaciones y si es de alto costo son del medicamento, no de la receta.

*3. Catálogo de dispositivos y sus rangos de referencia*
Los umbrales de normalidad de un glucómetro son del modelo de equipo, no de
cada lectura.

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

## El código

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

## Pruebas

```bash
cd backend && php artisan test --filter="ClinicalVocabularyFlyweightTest|VocabularyTest"
```
