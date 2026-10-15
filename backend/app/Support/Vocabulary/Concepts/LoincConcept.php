<?php

namespace App\Support\Vocabulary\Concepts;

use App\Support\Vocabulary\Contracts\ClinicalConcept;

/**
 * FLYWEIGHT CONCRETO: un observable del vocabulario LOINC.
 *
 * Mismo reparto que el CIE-10: el código, su nombre y su unidad son del
 * concepto; el valor medido, el paciente y la hora son de cada lectura y viven
 * fuera.
 */
final class LoincConcept implements ClinicalConcept
{
    private function __construct(
        private readonly string $code,
        private readonly string $display,
        private readonly ?string $unit,
        private readonly ?string $category,
        private readonly bool $catalogued,
    ) {}

    /**
     * @internal
     */
    public static function make(
        string $code,
        string $display,
        ?string $unit,
        ?string $category,
        bool $catalogued,
    ): self {
        return new self($code, $display, $unit, $category, $catalogued);
    }

    public function code(): string
    {
        return $this->code;
    }

    public function display(): string
    {
        return $this->display;
    }

    public function system(): string
    {
        return 'LOINC';
    }

    /** Unidad UCUM en la que se expresa el observable. */
    public function unit(): ?string
    {
        return $this->unit;
    }

    public function category(): ?string
    {
        return $this->category;
    }

    public function isCatalogued(): bool
    {
        return $this->catalogued;
    }

    public function toArray(): array
    {
        return array_filter([
            'code' => $this->code,
            'display' => $this->display,
            'unit' => $this->unit,
            'category' => $this->category,
            'system' => $this->system(),
            'catalogued' => $this->catalogued,
        ], fn ($valor) => $valor !== null);
    }
}
