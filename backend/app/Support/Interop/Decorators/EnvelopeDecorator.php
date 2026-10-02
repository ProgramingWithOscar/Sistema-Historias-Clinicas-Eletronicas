<?php

namespace App\Support\Interop\Decorators;

use App\Support\Interop\Contracts\ExchangeEnvelope;
use Illuminate\Support\Carbon;

/**
 * DECORATOR del patrón Decorator (GoF).
 *
 * Es la clase base de los sellos que se le pueden poner a un documento de
 * intercambio. Hace dos cosas, y las dos son el patrón:
 *
 * 1. **Implementa** `ExchangeEnvelope`, así que un sobre decorado sigue siendo
 *    un sobre. Por eso el exportador no cambia una línea y por eso los sellos
 *    se pueden apilar unos sobre otros.
 * 2. **Contiene** un `ExchangeEnvelope` y le delega todo por omisión. Cada
 *    decorador concreto redefine sólo lo que de verdad modifica.
 *
 * Sin el patrón haría falta una subclase por combinación: con tres familias de
 * exportación (FHIR, RDA, anonimizada) y tres sellos opcionales serían
 * 3 × 2³ = 24 clases. Con decoradores son 3 sobres + 3 sellos = 6.
 *
 * Nótese la diferencia con el Adapter que ya usa el módulo de interacciones: el
 * Adapter CAMBIA la interfaz de una clase ajena para que quepa; el Decorator la
 * CONSERVA y le añade comportamiento.
 */
abstract class EnvelopeDecorator implements ExchangeEnvelope
{
    public function __construct(
        protected readonly ExchangeEnvelope $inner,
    ) {}

    /** Identificador del sello, para dejar constancia de qué se aplicó. */
    abstract public function seal(): string;

    /**
     * Por omisión se delega: un sello que no toca el media type no tiene por
     * qué declararlo.
     */
    public function mediaType(): string
    {
        return $this->inner->mediaType();
    }

    public function filename(Carbon $generatedAt): string
    {
        return $this->inner->filename($generatedAt);
    }

    /**
     * Añade un sufijo al nombre que venga de dentro, conservando la extensión.
     *
     * Así el nombre final deja ver la pila completa:
     * `hce-fhir-20261001-120000-firmado-cifrado.json`.
     */
    protected function suffixFilename(Carbon $generatedAt, string $suffix): string
    {
        $nombre = $this->inner->filename($generatedAt);
        $extension = pathinfo($nombre, PATHINFO_EXTENSION);

        if ($extension === '') {
            return "{$nombre}-{$suffix}";
        }

        $base = substr($nombre, 0, -(strlen($extension) + 1));

        return "{$base}-{$suffix}.{$extension}";
    }
}
