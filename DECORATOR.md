# Patrón Decorator en el código

## ¿Dónde se usa?

En el módulo de **sellos del documento de intercambio** (`backend/app/Support/Interop/Decorators`).

| Rol GoF | Archivo |
|---|---|
| **Component** | `backend/app/Support/Interop/Contracts/ExchangeEnvelope.php` |
| **ConcreteComponent** | `FhirBundleEnvelope.php`, `RdaDocumentEnvelope.php`, `AnonymizedDatasetEnvelope.php` |
| **Decorator** (abstracto) | `Decorators/EnvelopeDecorator.php` |
| **ConcreteDecorator** | `SignedEnvelope.php`, `EncryptedEnvelope.php`, `CompressedEnvelope.php` |
| Composición de la pila | `Decorators/EnvelopeSealer.php` |
| Lectura del documento sellado | `Decorators/SealedDocumentReader.php` |
| Quién lo usa | `backend/app/Support/Interop/ClinicalRecordExporter.php` |
| Pruebas del patrón | `tests/Unit/EnvelopeDecoratorTest.php`, `tests/Feature/SealedExportTest.php` |

## ¿Por qué Decorator en este proyecto?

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

## Casos de uso concretos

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

## El código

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

## Pruebas

```bash
cd backend && php artisan test --filter="EnvelopeDecoratorTest|SealedExportTest"
```
