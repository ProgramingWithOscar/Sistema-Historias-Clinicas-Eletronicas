# Patrón Composite en el código

## ¿Dónde se usa?

En el módulo de **protocolos de tratamiento**
(`backend/app/Support/Treatments`), que estructura los planes clínicos como
árboles de fases y pasos.

| Rol GoF | Archivo |
|---|---|
| **Component** | `backend/app/Support/Treatments/Contracts/TreatmentComponent.php` |
| **Leaf** 1 — medicamento | `Steps/MedicationStep.php` |
| **Leaf** 2 — control o laboratorio | `Steps/ProcedureStep.php` |
| **Leaf** 3 — educación al paciente | `Steps/EducationStep.php` |
| **Composite** — fase (agrega por máximo) | `TreatmentPhase.php` |
| **Composite raíz** — protocolo (agrega por suma) | `TreatmentProtocol.php` |
| Catálogo institucional en código | `TreatmentProtocolCatalog.php` |
| Quién lo usa | `Api/TreatmentProtocolController.php` |
| Vista recursiva | `frontend/src/components/ui/TreeNode.vue` |
| Pruebas del patrón | `backend/tests/Unit/TreatmentCompositeTest.php`, `backend/tests/Feature/TreatmentProtocolTest.php` |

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

## El núcleo del patrón

Lo que hace funcionar todo es que el compuesto contiene **la misma interfaz que
él implementa**:

```php
final class TreatmentPhase implements TreatmentComponent
{
    /** @var list<TreatmentComponent> */
    private array $children = [];

    public function add(TreatmentComponent ...$components): self { /* … */ }

    public function medications(): array
    {
        $principios = [];

        foreach ($this->children as $hijo) {
            // El hijo puede ser una hoja o una subfase: da igual, responde igual.
            $principios = [...$principios, ...$hijo->medications()];
        }

        return array_values(array_unique($principios));
    }
}
```

No hay una sola línea de recursión explícita. Sale del contrato.

## ¿Para qué se usa?

| Protocolo | Estructura | Hallazgo al verificar el árbol completo |
|---|---|---|
| `hta_resistente` | 3 fases · 9 pasos · 180 días | **Grave**: losartán (fase 1) + espironolactona (fase 2) |
| `dm2_inicial` | 2 fases · 7 pasos · 180 días | **Moderada**: metformina (fase 1) + glibenclamida (fase 2) |
| `ira_ambulatoria` | 1 fase · 4 pasos · 5 días | Leve, sin alerta |

Los indicadores los calcula el árbol, no están digitados: fase 1 = máx(30, 30,
15, 0) = 30; fase 2 = máx(60, 10, 30) = 60; fase 3 = máx(90, 0) = 90; protocolo =
30 + 60 + 90 = **180**.

## ¿Por qué tiene que ser Composite?

1. **Hojas y ramas se tratan igual.** Sin el patrón, cada operación llevaría un
   `if (es_fase) { recorrer } else { … }`, repetido por operación y por tipo de
   paso nuevo.
2. **Profundidad arbitraria.** Una fase dentro de otra dentro de otra funciona sin
   tocar nada; hay prueba de tres niveles anidados.
3. **La raíz también es componente.** Un protocolo completo cuelga dentro de una
   fase de otro protocolo; hay prueba de eso.
4. **Cada compuesto decide cómo agrega.** Fase por máximo (concurrente),
   protocolo por suma (secuencial). Misma interfaz, reglas opuestas.
5. **Habilita la pregunta que no se podía hacer:** recolectar los medicamentos de
   todo el árbol destapa la interacción repartida entre fases.

Sobre `add()`: vive sólo en los compuestos, no en `TreatmentComponent`. Es la
variante **segura** del patrón —una hoja no puede recibir hijos ni por error—, a
cambio de algo de transparencia. La prueba
`la_interfaz_comun_no_expone_gestion_de_hijos` lo verifica.

## Relación con los otros seis patrones

| | Familia | Qué resuelve |
|---|---|---|
| Singleton | Creacional | Unicidad global |
| Factory Method | Creacional | Diferir **una** clase |
| Abstract Factory | Creacional | Coherencia de **una familia** |
| Builder | Creacional | Construir un objeto complejo |
| Prototype | Creacional | **Copiar** uno ya configurado |
| Adapter | Estructural | **Conectar** interfaces incompatibles |
| **Composite** | **Estructural** | Tratar **un conjunto como uno solo** |

La integración más visible es con el **Adapter**: el Composite recolecta los
principios activos de todo el árbol y el Adapter los verifica contra la fuente de
interacciones. Ninguno de los dos por separado produce el hallazgo cruzado entre
fases.

## Endpoints

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/treatment-protocols` | Catálogo con indicadores agregados |
| `GET` | `/api/treatment-protocols/{key}` | El árbol completo |
| `POST` | `/api/treatment-protocols/{key}/safety-check` | Verifica los medicamentos de todo el árbol |

```http
POST /api/treatment-protocols/hta_resistente/safety-check
```

```json
{
  "data": {
    "protocol": {
      "key": "hta_resistente",
      "duration_days": 180,
      "step_count": 9,
      "phase_count": 3,
      "medications": ["Losartán", "Hidroclorotiazida", "Espironolactona"]
    },
    "interactions": {
      "has_warnings": true,
      "most_severe": "grave",
      "interactions": [
        {
          "drug_a": "Losartán",
          "drug_b": "Espironolactona",
          "severity": "grave",
          "description": "Riesgo de hiperpotasemia grave por doble bloqueo del sistema renina-angiotensina-aldosterona. Control estrecho de potasio sérico."
        }
      ]
    }
  }
}
```

## Pruebas

```bash
cd backend && php artisan test --filter="TreatmentCompositeTest|TreatmentProtocolTest"
```

Cubren que hojas y ramas cumplen el mismo contrato, que la interfaz común no
expone gestión de hijos, que una fase agrega por máximo y el protocolo por suma,
que dos compuestos con la misma interfaz agregan distinto, que los medicamentos se
recolectan de todo el árbol incluidas subfases de tres niveles, que un protocolo
puede colgarse dentro de otro, que un compuesto vacío no revienta, que los
indicadores salen del árbol y no de campos digitados, y que **la verificación
detecta la interacción grave repartida entre dos fases distintas**.
