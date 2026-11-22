<?php

namespace App\Support\Iot\Interpretation;

use App\Support\Iot\Readings\ReadingSeverity;

/**
 * CONCRETE STRATEGY: adulto mayor (65 años o más).
 *
 * Aquí las metas se AFLOJAN en un sentido y se endurecen en el otro:
 *
 * - **Presión**: la meta sistólica es < 150 mm Hg; perseguir < 140 aumenta
 *   caídas. Pero una sistólica < 100 ya es crítica por riesgo de síncope.
 * - **Glucosa**: metas menos estrictas (ayunas hasta 150), porque la
 *   hipoglucemia es mucho más peligrosa que la hiperglucemia moderada; por eso
 *   < 70 ya es crítica.
 */
final class ElderlyInterpretation implements ReadingInterpretation
{
    public function key(): string
    {
        return 'elderly';
    }

    public function label(): string
    {
        return 'Adulto mayor';
    }

    public function glucose(float $mgPerDl, bool $fasting): ReadingSeverity
    {
        if ($mgPerDl < 70 || $mgPerDl > 400) {
            return ReadingSeverity::Critical;
        }

        if ($mgPerDl < 90 || $mgPerDl > 250) {
            return ReadingSeverity::Warning;
        }

        return $mgPerDl > ($fasting ? 150.0 : 200.0) ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function bloodPressure(float $systolic, float $diastolic): ReadingSeverity
    {
        if ($systolic >= 180 || $diastolic >= 120 || $systolic < 100) {
            return ReadingSeverity::Critical;
        }

        return $systolic >= 150 || $diastolic >= 90 ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function oxygenSaturation(float $percentage): ReadingSeverity
    {
        if ($percentage < 90) {
            return ReadingSeverity::Critical;
        }

        return $percentage < 94 ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function targets(): array
    {
        return [
            'glucose' => 'Ayunas ≤ 150 · posprandial ≤ 200 · crítica < 70 mg/dL (hipoglucemia)',
            'blood_pressure' => 'Meta < 150/90 · crítica ≥ 180/120 o sistólica < 100',
            'oxygen' => 'Normal ≥ 94 % · crítica < 90 %',
        ];
    }
}
