<?php

namespace App\Support\Reports;

use App\Models\ClinicalEncounter;
use App\Support\Records\UserRole;
use App\Support\Vocabulary\Cie10Catalog;
use Illuminate\Support\Carbon;

/**
 * CONCRETE CLASS: diagnósticos por código CIE-10, para el reporte RIPS.
 *
 * Sólo implementa lo que lo distingue: qué consulta y qué columnas. Usa el
 * Flyweight de la semana 10 para que la descripción sea siempre la oficial,
 * no la que escribió cada médico.
 *
 * Redefine un gancho: lo ven médico y administrativo (es un reporte de
 * facturación), pero no enfermería.
 */
final class RipsDiagnosisReport extends ClinicalReport
{
    public function key(): string
    {
        return 'rips_diagnoses';
    }

    public function title(): string
    {
        return 'Diagnósticos por código CIE-10 (RIPS)';
    }

    public function description(): string
    {
        return 'Cuántas veces se registró cada diagnóstico, con la descripción oficial del catálogo.';
    }

    public function columns(): array
    {
        return [
            'code' => 'Código',
            'description' => 'Descripción oficial',
            'chapter' => 'Capítulo',
            'total' => 'Registros',
            'as_primary' => 'Como principal',
        ];
    }

    public function allowedRoles(): array
    {
        return [UserRole::Medico, UserRole::Administrativo];
    }

    protected function collect(array $filters): array
    {
        $catalogo = new Cie10Catalog;
        $conteo = [];

        $atenciones = ClinicalEncounter::query()
            ->when($filters['from'] ?? null, fn ($q, $desde) => $q->where('attended_at', '>=', Carbon::parse($desde)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $hasta) => $q->where('attended_at', '<=', Carbon::parse($hasta)->endOfDay()))
            ->get(['diagnoses']);

        foreach ($atenciones as $atencion) {
            foreach ($atencion->diagnoses ?? [] as $diagnostico) {
                $concepto = $catalogo->get((string) $diagnostico['code'], $diagnostico['description'] ?? null);
                $codigo = $concepto->code();

                $conteo[$codigo] ??= [
                    'code' => $codigo,
                    'description' => $concepto->display(),
                    'chapter' => method_exists($concepto, 'chapter') ? $concepto->chapter() : null,
                    'total' => 0,
                    'as_primary' => 0,
                ];

                $conteo[$codigo]['total']++;
                $conteo[$codigo]['as_primary'] += ($diagnostico['primary'] ?? false) ? 1 : 0;
            }
        }

        usort($conteo, fn ($a, $b) => [$b['total'], $a['code']] <=> [$a['total'], $b['code']]);

        return array_values($conteo);
    }

    protected function summarize(array $rows): array
    {
        return [
            'codes' => count($rows),
            'diagnoses' => array_sum(array_column($rows, 'total')),
        ];
    }
}
