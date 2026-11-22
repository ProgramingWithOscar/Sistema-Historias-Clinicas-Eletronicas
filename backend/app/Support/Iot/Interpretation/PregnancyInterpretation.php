<?php

namespace App\Support\Iot\Interpretation;

use App\Support\Iot\Readings\ReadingSeverity;

/**
 * CONCRETE STRATEGY: gestante.
 *
 * Metas más estrictas en las tres mediciones, porque lo que está en juego son
 * dos pacientes:
 *
 * - **Glucosa**: la meta en ayunas es < 95 mg/dL (diabetes gestacional), no
 *   < 126. Un valor de 100 que en un adulto es normal, aquí es alerta.
 * - **Presión**: ≥ 160/110 es el rango de preeclampsia severa; se trata como
 *   crítico aunque en un adulto sería sólo alerta.
 * - **Oxígeno**: la oxigenación fetal exige mantener la saturación ≥ 95 %.
 */
final class PregnancyInterpretation implements ReadingInterpretation
{
    public function key(): string
    {
        return 'pregnancy';
    }

    public function label(): string
    {
        return 'Gestante';
    }

    public function glucose(float $mgPerDl, bool $fasting): ReadingSeverity
    {
        if ($mgPerDl < 54 || $mgPerDl > 250) {
            return ReadingSeverity::Critical;
        }

        if ($mgPerDl < 70) {
            return ReadingSeverity::Warning;
        }

        return $mgPerDl >= ($fasting ? 95.0 : 140.0) ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function bloodPressure(float $systolic, float $diastolic): ReadingSeverity
    {
        if ($systolic >= 160 || $diastolic >= 110 || $systolic < 90) {
            return ReadingSeverity::Critical;
        }

        return $systolic >= 140 || $diastolic >= 90 ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function oxygenSaturation(float $percentage): ReadingSeverity
    {
        if ($percentage < 94) {
            return ReadingSeverity::Critical;
        }

        return $percentage < 95 ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function targets(): array
    {
        return [
            'glucose' => 'Ayunas < 95 · posprandial < 140 · crítica < 54 o > 250 mg/dL',
            'blood_pressure' => 'Meta < 140/90 · crítica ≥ 160/110 (preeclampsia severa)',
            'oxygen' => 'Normal ≥ 95 % · crítica < 94 %',
        ];
    }
}
