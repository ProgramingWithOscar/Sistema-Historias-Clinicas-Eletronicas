<?php

namespace App\Support\Iot\Interpretation;

use App\Support\Iot\Readings\ReadingSeverity;

/**
 * CONCRETE STRATEGY: menor de 18 años.
 *
 * Simplificación para adolescentes (13 a 17 años), que es lo que puede medir un
 * tensiómetro de adulto. En niños pequeños la presión se interpreta por
 * percentiles de talla y edad, fuera del alcance de este ejemplo.
 *
 * - **Presión**: desde los 13 años la hipertensión empieza en 130/80, más bajo
 *   que en el adulto.
 * - **Glucosa**: una glucosa en ayunas ≥ 100 ya es alterada.
 * - **Oxígeno**: < 92 % es criterio de hospitalización.
 */
final class PediatricInterpretation implements ReadingInterpretation
{
    public function key(): string
    {
        return 'pediatric';
    }

    public function label(): string
    {
        return 'Pediátrico (adolescente)';
    }

    public function glucose(float $mgPerDl, bool $fasting): ReadingSeverity
    {
        if ($mgPerDl < 54 || $mgPerDl > 300) {
            return ReadingSeverity::Critical;
        }

        if ($mgPerDl < 70) {
            return ReadingSeverity::Warning;
        }

        return $mgPerDl >= ($fasting ? 100.0 : 180.0) ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function bloodPressure(float $systolic, float $diastolic): ReadingSeverity
    {
        if ($systolic >= 160 || $diastolic >= 100 || $systolic < 90) {
            return ReadingSeverity::Critical;
        }

        return $systolic >= 130 || $diastolic >= 80 ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function oxygenSaturation(float $percentage): ReadingSeverity
    {
        if ($percentage < 92) {
            return ReadingSeverity::Critical;
        }

        return $percentage < 95 ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function targets(): array
    {
        return [
            'glucose' => 'Ayunas < 100 · posprandial < 180 · crítica < 54 o > 300 mg/dL',
            'blood_pressure' => 'Meta < 130/80 · crítica ≥ 160/100 o sistólica < 90',
            'oxygen' => 'Normal ≥ 95 % · crítica < 92 %',
        ];
    }
}
