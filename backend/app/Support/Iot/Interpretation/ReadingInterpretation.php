<?php

namespace App\Support\Iot\Interpretation;

use App\Support\Iot\Readings\ReadingSeverity;

/**
 * STRATEGY del patrón Strategy (GoF).
 *
 * Una forma de decidir si una lectura es normal, de alerta o crítica. El mismo
 * valor no significa lo mismo en todos los pacientes: una glucosa en ayunas de
 * 100 mg/dL es normal en un adulto y elevada en una gestante; una presión de
 * 145/85 es alerta en un adulto y aceptable en un adulto mayor.
 *
 * Cada estrategia es un algoritmo completo e intercambiable. Quién la usa —la
 * fábrica de lecturas— no sabe cuál le tocó.
 *
 * Los umbrales son de REFERENCIA, simplificados con fines académicos.
 */
interface ReadingInterpretation
{
    public function key(): string;

    public function label(): string;

    public function glucose(float $mgPerDl, bool $fasting): ReadingSeverity;

    public function bloodPressure(float $systolic, float $diastolic): ReadingSeverity;

    public function oxygenSaturation(float $percentage): ReadingSeverity;

    /**
     * Las metas en palabras, para que la interfaz explique por qué se
     * clasificó así.
     *
     * @return array<string, string>
     */
    public function targets(): array;
}
