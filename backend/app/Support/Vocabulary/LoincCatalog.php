<?php

namespace App\Support\Vocabulary;

use App\Support\Vocabulary\Concepts\LoincConcept;
use App\Support\Vocabulary\Contracts\ClinicalConcept;

/**
 * Catálogo de observables LOINC.
 *
 * Mismo patrón que el CIE-10 reutilizando la misma fábrica: el pool, la carga
 * del archivo y la búsqueda están en la clase base, y aquí sólo vive lo propio
 * de este vocabulario.
 */
final class LoincCatalog extends ConceptFactory
{
    protected function source(): string
    {
        return database_path('data/loinc.csv');
    }

    protected function fromRow(array $row): ClinicalConcept
    {
        return LoincConcept::make(
            code: $row['code'],
            display: $row['display'],
            unit: $row['unit'] ?: null,
            category: $row['category'] ?: null,
            catalogued: true,
        );
    }

    protected function fromUnknown(string $code, ?string $display): ClinicalConcept
    {
        return LoincConcept::make(
            code: $code,
            display: $display ?: 'Observable no catalogado',
            unit: null,
            category: null,
            catalogued: false,
        );
    }

    protected function searchableFields(): array
    {
        return ['code', 'display', 'category'];
    }
}
