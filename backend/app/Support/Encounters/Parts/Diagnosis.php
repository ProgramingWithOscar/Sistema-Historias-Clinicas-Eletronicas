<?php

namespace App\Support\Encounters\Parts;

use App\Support\Vocabulary\Cie10Catalog;
use App\Support\Vocabulary\Contracts\ClinicalConcept;

/**
 * Diagnóstico consignado en una nota de atención.
 *
 * Aquí se ve el reparto que propone el patrón Flyweight:
 *
 * - `concept` es el estado **intrínseco**: el código y su descripción oficial,
 *   compartidos con todos los demás diagnósticos que usen ese mismo código. No
 *   se guarda una copia, se guarda una referencia.
 * - `primary` es el estado **extrínseco**: que este diagnóstico sea el
 *   principal es cierto en ESTA consulta y en ninguna otra, así que vive aquí.
 *
 * Antes de separarlos, cada diagnóstico cargaba su propio texto y el mismo
 * código acababa con descripciones distintas según quién lo escribiera. Ahora
 * la descripción no se puede contradecir: sólo hay una.
 */
final class Diagnosis
{
    public function __construct(
        public readonly ClinicalConcept $concept,
        public readonly bool $primary = false,
    ) {}

    /**
     * Construye el diagnóstico resolviendo el código contra el catálogo.
     *
     * Si el código está catalogado manda la descripción oficial y se ignora la
     * que venga de fuera; si no lo está, se registra como no catalogado para
     * que la auditoría pueda detectarlo.
     */
    public static function of(string $code, ?string $description = null, bool $primary = false): self
    {
        return new self((new Cie10Catalog)->get($code, $description), $primary);
    }

    public function code(): string
    {
        return $this->concept->code();
    }

    public function description(): string
    {
        return $this->concept->display();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code(),
            'description' => $this->description(),
            'primary' => $this->primary,
            'catalogued' => $this->concept->isCatalogued(),
        ];
    }
}
