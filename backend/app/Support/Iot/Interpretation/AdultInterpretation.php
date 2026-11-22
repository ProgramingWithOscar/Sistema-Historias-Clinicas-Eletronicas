<?php

namespace App\Support\Iot\Interpretation;

use App\Support\Iot\Readings\ReadingSeverity;

/**
 * CONCRETE STRATEGY: adulto de 18 a 64 años.
 *
 * Son exactamente los umbrales que tenían los productos del Factory Method
 * desde la semana 4. Se movieron aquí sin cambiar un número: por eso todas las
 * pruebas de criticidad anteriores siguen pasando.
 */
final class AdultInterpretation implements ReadingInterpretation
{
    public function key(): string
    {
        return 'adult';
    }

    public function label(): string
    {
        return 'Adulto';
    }

    public function glucose(float $mgPerDl, bool $fasting): ReadingSeverity
    {
        // Hipoglucemia severa: riesgo inmediato con independencia del ayuno.
        if ($mgPerDl < 54) {
            return ReadingSeverity::Critical;
        }

        if ($mgPerDl < 70 || $mgPerDl > 250) {
            return $mgPerDl > 400 ? ReadingSeverity::Critical : ReadingSeverity::Warning;
        }

        return $mgPerDl > ($fasting ? 126.0 : 180.0) ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function bloodPressure(float $systolic, float $diastolic): ReadingSeverity
    {
        // Crisis hipertensiva o hipotensión con riesgo de shock.
        if ($systolic >= 180 || $diastolic >= 120 || $systolic < 90) {
            return ReadingSeverity::Critical;
        }

        return $systolic >= 140 || $diastolic >= 90 ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function oxygenSaturation(float $percentage): ReadingSeverity
    {
        if ($percentage < 90) {
            return ReadingSeverity::Critical;
        }

        return $percentage < 95 ? ReadingSeverity::Warning : ReadingSeverity::Normal;
    }

    public function targets(): array
    {
        return [
            'glucose' => 'Ayunas ≤ 126 · posprandial ≤ 180 · crítica < 54 o > 400 mg/dL',
            'blood_pressure' => 'Meta < 140/90 · crítica ≥ 180/120 o sistólica < 90',
            'oxygen' => 'Normal ≥ 95 % · crítica < 90 %',
        ];
    }
}
