<?php

namespace App\Support\Iot\Readings;

use App\Support\Iot\Interpretation\AdultInterpretation;
use App\Support\Iot\Interpretation\ReadingInterpretation;

/**
 * PRODUCTO CONCRETO: presión arterial.
 *
 * Ejemplo de por qué el producto necesita `components()`: la observación tiene
 * dos cifras (sistólica y diastólica) y una tercera opcional (pulso), pero la
 * interfaz común expone un único `value()`. La sistólica es el valor principal
 * —el que se grafica y con el que se compara—, y el resto viaja como
 * componentes sin romper el contrato que ve el creador.
 */
final class BloodPressureReading implements ClinicalReading
{
    public function __construct(
        private readonly float $systolic,
        private readonly float $diastolic,
        private readonly ?int $pulse = null,
    ) {}

    public function loincCode(): string
    {
        // 85354-9: panel de presión arterial (sistólica + diastólica).
        return '85354-9';
    }

    public function display(): string
    {
        return 'Presión arterial';
    }

    public function value(): float
    {
        return $this->systolic;
    }

    public function unit(): string
    {
        return 'mm[Hg]';
    }

    /** Criterio por defecto: el del adulto, el mismo que hubo siempre. */
    public function severity(): ReadingSeverity
    {
        return $this->interpretWith(new AdultInterpretation);
    }

    public function interpretWith(ReadingInterpretation $strategy): ReadingSeverity
    {
        return $strategy->bloodPressure($this->systolic, $this->diastolic);
    }

    public function components(): array
    {
        return [
            'systolic' => $this->systolic,
            'diastolic' => $this->diastolic,
            'pulse' => $this->pulse,
        ];
    }
}
