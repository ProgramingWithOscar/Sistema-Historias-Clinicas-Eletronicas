# Patrón Memento en el código

## ¿Dónde se usa?

En el módulo de **borradores de nota** (`backend/app/Support/Drafts`).

| Rol GoF | Archivo |
|---|---|
| **Originator** | `backend/app/Support/Drafts/EncounterDraft.php` |
| **Memento** | `DraftMemento.php` |
| **Caretaker** | `DraftHistory.php` |
| Modelos y migración | `ClinicalDraft.php`, `ClinicalDraftVersion.php`, `2026_11_20_100000_create_clinical_drafts_tables.php` |
| Quién lo usa | `backend/app/Http/Controllers/Api/ClinicalDraftController.php` |
| Vista | `frontend/src/components/views/DraftsView.vue` |
| Pruebas del patrón | `tests/Unit/EncounterDraftMementoTest.php`, `tests/Feature/ClinicalDraftTest.php` |

## ¿Por qué Memento en este proyecto?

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

## Casos de uso concretos

*1. Borradores de nota con historial de versiones (implementado)*
Deshacer, rehacer, volver a cualquier versión (incluso descartada) y
registrar en la historia cuando esté completa.

*2. Recuperación tras cierre inesperado*
La última versión guardada sobrevive a una sesión caída.

*3. Simulación de ajustes de dosis*
Fotografiar la fórmula, probar cambios y volver al estado anterior.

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

## El código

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

## Pruebas

| Prueba | Qué verifica |
|---|---|
| `EncounterDraftMementoTest` (unitaria, 7) | Restauración completa, memento inmutable y `final`, interfaz estrecha sin contenido, sellado opaco, rechazo de mementos falsificados, edición que sólo informa cambios reales |
| `ClinicalDraftTest` (integración, 13) | Versión inicial, etiquetas legibles, deshacer y rehacer en orden, límites, que nada se borre, volver a una versión descartada, sellado en BD, plantilla como v1, finalizar por el flujo normal, borrador incompleto rechazado, privacidad por autor, que el controlador no lea mementos |
