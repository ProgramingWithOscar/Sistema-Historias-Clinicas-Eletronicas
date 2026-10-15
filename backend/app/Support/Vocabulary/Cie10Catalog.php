<?php

namespace App\Support\Vocabulary;

use App\Support\Vocabulary\Concepts\Cie10Concept;
use App\Support\Vocabulary\Contracts\ClinicalConcept;

/**
 * Catálogo de diagnósticos CIE-10.
 *
 * Es la única puerta por la que nace un `Cie10Concept`, y por eso puede
 * garantizar que el código `I10` signifique lo mismo en todo el sistema.
 */
final class Cie10Catalog extends ConceptFactory
{
    protected function source(): string
    {
        return database_path('data/cie10.csv');
    }

    protected function fromRow(array $row): ClinicalConcept
    {
        return Cie10Concept::make(
            code: strtoupper($row['code']),
            description: $row['description'],
            chapter: $row['chapter'] ?: null,
            catalogued: true,
        );
    }

    protected function fromUnknown(string $code, ?string $display): ClinicalConcept
    {
        return Cie10Concept::make(
            code: strtoupper($code),
            description: $display ?: 'Diagnóstico no catalogado',
            chapter: null,
            catalogued: false,
        );
    }

    protected function searchableFields(): array
    {
        return ['code', 'description'];
    }
}
