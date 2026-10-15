# Patrón Proxy en el código

## ¿Dónde se usa?

En el módulo de **acceso al expediente por rol** (`backend/app/Support/Records`).

| Rol GoF | Archivo |
|---|---|
| **Subject** | `backend/app/Support/Records/Contracts/ClinicalRecord.php` |
| **RealSubject** | `RealClinicalRecord.php` |
| **Proxy** | `ProtectedClinicalRecord.php` |
| Roles y permisos | `UserRole.php` |
| Excepción de acceso denegado | `Exceptions/AccessDeniedException.php` |
| Verificación fármaco-alergia | `Support/Interactions/AllergyChecker.php` |
| Quién lo usa | `backend/app/Http/Controllers/Api/ClinicalRecordController.php` |
| Vista | `frontend/src/components/views/RecordView.vue` |
| Pruebas del patrón | `tests/Feature/ClinicalRecordProxyTest.php`, `tests/Feature/AllergyCheckTest.php` |

## ¿Por qué Proxy en este proyecto?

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

## Casos de uso concretos

*1. Acceso al expediente por rol (implementado)*
Mínimo necesario según Ley 1581 de 2012 e ISO 27799, con auditoría de los
accesos concedidos y de los denegados.

*2. Carga diferida de estudios de imagen*
Un proxy virtual que no descargue la radiografía hasta que alguien la abra de
verdad.

*3. Representación local del nodo nacional*
Un proxy remoto que se comporte como el servidor FHIR del MinSalud y gestione
reintentos y tiempos de espera.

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

## El código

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

## Pruebas

```bash
cd backend && php artisan test --filter="ClinicalRecordProxyTest|AllergyCheckTest"
```
