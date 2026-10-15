<?php

namespace App\Support\Vocabulary\Concepts;

use App\Support\Vocabulary\Contracts\ClinicalConcept;

/**
 * FLYWEIGHT CONCRETO: un diagnóstico del CIE-10.
 *
 * Todo lo que guarda es compartido por cualquiera que use este código. El
 * constructor es privado y `final` la clase: sólo el catálogo crea conceptos, y
 * nadie puede fabricarse un `I10` alternativo por su cuenta.
 */
final class Cie10Concept implements ClinicalConcept
{
    private function __construct(
        private readonly string $code,
        private readonly string $description,
        private readonly ?string $chapter,
        private readonly bool $catalogued,
    ) {}

    /**
     * Fábrica interna, reservada al catálogo.
     *
     * @internal
     */
    public static function make(string $code, string $description, ?string $chapter, bool $catalogued): self
    {
        return new self($code, $description, $chapter, $catalogued);
    }

    public function code(): string
    {
        return $this->code;
    }

    public function display(): string
    {
        return $this->description;
    }

    public function system(): string
    {
        return 'CIE-10';
    }

    public function chapter(): ?string
    {
        return $this->chapter;
    }

    public function isCatalogued(): bool
    {
        return $this->catalogued;
    }

    public function toArray(): array
    {
        return array_filter([
            'code' => $this->code,
            'description' => $this->description,
            'chapter' => $this->chapter,
            'system' => $this->system(),
            'catalogued' => $this->catalogued,
        ], fn ($valor) => $valor !== null);
    }
}
