<?php

namespace App\Support\Treatments\Visitors;

use Illuminate\Validation\ValidationException;

/**
 * Elige el visitante a partir del nombre del reporte que pide la API.
 *
 * Añadir un reporte nuevo es añadir una línea aquí y una clase visitante; el
 * árbol del protocolo no se entera.
 */
final class TreatmentReportResolver
{
    private const VISITORS = [
        'cost' => [CostEstimateVisitor::class, 'Costo estimado'],
        'fhir' => [FhirCarePlanVisitor::class, 'CarePlan FHIR R4'],
        'checklist' => [NursingChecklistVisitor::class, 'Checklist de enfermería'],
    ];

    public function for(string $report): TreeWalkingVisitor
    {
        $clase = self::VISITORS[$report][0] ?? null;

        if ($clase === null) {
            throw ValidationException::withMessages([
                'report' => "El reporte «{$report}» no existe. Opciones: ".implode(', ', array_keys(self::VISITORS)).'.',
            ]);
        }

        return new $clase;
    }

    /** @return list<array{key: string, label: string}> */
    public static function catalog(): array
    {
        return array_map(
            fn (string $key, array $v) => ['key' => $key, 'label' => $v[1]],
            array_keys(self::VISITORS),
            array_values(self::VISITORS),
        );
    }
}
