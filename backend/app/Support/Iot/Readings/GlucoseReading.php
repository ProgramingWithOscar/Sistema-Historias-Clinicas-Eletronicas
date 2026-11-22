<?php

namespace App\Support\Iot\Readings;

use App\Support\Iot\Interpretation\AdultInterpretation;
use App\Support\Iot\Interpretation\ReadingInterpretation;

/**
 * PRODUCTO CONCRETO: glucemia capilar.
 *
 * Toda la lógica clínica de la glucemia vive aquí, no en el controlador ni en
 * un `match` central: los umbrales cambian según si la muestra fue en ayunas,
 * y ese detalle sólo lo conoce este producto.
 */
final class GlucoseReading implements ClinicalReading
{
    public function __construct(
        private readonly float $mgPerDl,
        private readonly bool $fasting = false,
    ) {}

    public function loincCode(): string
    {
        // 1558-6: glucosa en ayunas; 2339-0: glucosa capilar sin ayuno.
        return $this->fasting ? '1558-6' : '2339-0';
    }

    public function display(): string
    {
        return $this->fasting
            ? 'Glucemia en ayunas'
            : 'Glucemia capilar';
    }

    public function value(): float
    {
        return $this->mgPerDl;
    }

    public function unit(): string
    {
        return 'mg/dL';
    }

    /** Criterio por defecto: el del adulto, el mismo que hubo siempre. */
    public function severity(): ReadingSeverity
    {
        return $this->interpretWith(new AdultInterpretation);
    }

    public function interpretWith(ReadingInterpretation $strategy): ReadingSeverity
    {
        return $strategy->glucose($this->mgPerDl, $this->fasting);
    }

    public function components(): array
    {
        return ['fasting' => $this->fasting];
    }
}
