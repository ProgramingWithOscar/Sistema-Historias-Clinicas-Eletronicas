<?php

namespace App\Support\Iot\Readings;

use App\Support\Iot\Interpretation\AdultInterpretation;
use App\Support\Iot\Interpretation\ReadingInterpretation;

/**
 * PRODUCTO CONCRETO: saturación de oxígeno (SpO2).
 */
final class OxygenSaturationReading implements ClinicalReading
{
    public function __construct(
        private readonly float $percentage,
        private readonly ?int $pulse = null,
    ) {}

    public function loincCode(): string
    {
        // 59408-5: SpO2 por oximetría de pulso.
        return '59408-5';
    }

    public function display(): string
    {
        return 'Saturación de oxígeno (SpO2)';
    }

    public function value(): float
    {
        return $this->percentage;
    }

    public function unit(): string
    {
        return '%';
    }

    /** Criterio por defecto: el del adulto, el mismo que hubo siempre. */
    public function severity(): ReadingSeverity
    {
        return $this->interpretWith(new AdultInterpretation);
    }

    public function interpretWith(ReadingInterpretation $strategy): ReadingSeverity
    {
        return $strategy->oxygenSaturation($this->percentage);
    }

    public function components(): array
    {
        return ['pulse' => $this->pulse];
    }
}
