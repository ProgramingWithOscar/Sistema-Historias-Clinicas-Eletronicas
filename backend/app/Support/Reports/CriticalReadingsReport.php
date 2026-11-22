<?php

namespace App\Support\Reports;

use App\Models\DeviceReading;
use App\Support\Iot\Readings\ReadingSeverity;
use App\Support\Records\UserRole;

/**
 * CONCRETE CLASS: lecturas críticas por mes y por dispositivo.
 *
 * Redefine el gancho de roles (no lo ve el administrativo: son datos clínicos)
 * y el de resumen. No anonimiza porque las filas ya son agregadas: no hay
 * pacientes en ellas.
 */
final class CriticalReadingsReport extends ClinicalReport
{
    private const DEVICES = [
        'glucometer' => 'Glucómetro',
        'sphygmomanometer' => 'Tensiómetro',
        'pulse_oximeter' => 'Oxímetro',
    ];

    public function key(): string
    {
        return 'critical_readings';
    }

    public function title(): string
    {
        return 'Lecturas críticas por mes';
    }

    public function description(): string
    {
        return 'Cuántas lecturas críticas llegaron de cada dispositivo, y con qué criterio de paciente se juzgaron.';
    }

    public function columns(): array
    {
        return [
            'month' => 'Mes',
            'device' => 'Dispositivo',
            'interpretation' => 'Criterio',
            'total' => 'Lecturas críticas',
            'patients' => 'Pacientes distintos',
        ];
    }

    public function allowedRoles(): array
    {
        return [UserRole::Medico, UserRole::Enfermero];
    }

    protected function collect(array $filters): array
    {
        $grupos = [];

        $lecturas = DeviceReading::query()
            ->where('severity', ReadingSeverity::Critical->value)
            ->whereNotNull('measured_at')
            ->get(['device_type', 'interpretation', 'patient_id', 'measured_at']);

        foreach ($lecturas as $lectura) {
            $clave = $lectura->measured_at->format('Y-m').'|'.$lectura->device_type.'|'.$lectura->interpretation;

            $grupos[$clave] ??= [
                'month' => $lectura->measured_at->format('Y-m'),
                'device' => self::DEVICES[$lectura->device_type] ?? $lectura->device_type,
                'interpretation' => $lectura->interpretation,
                'total' => 0,
                'patients' => [],
            ];

            $grupos[$clave]['total']++;
            $grupos[$clave]['patients'][$lectura->patient_id] = true;
        }

        $filas = array_map(fn ($g) => [...$g, 'patients' => count($g['patients'])], array_values($grupos));
        usort($filas, fn ($a, $b) => [$b['month'], $b['total']] <=> [$a['month'], $a['total']]);

        return $filas;
    }

    protected function summarize(array $rows): array
    {
        return ['groups' => count($rows), 'critical_readings' => array_sum(array_column($rows, 'total'))];
    }
}
