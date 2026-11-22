<?php

namespace App\Support\Iot\Interpretation;

use App\Models\User;

/**
 * Elige la estrategia según el perfil del paciente.
 *
 * Es el único sitio donde se decide «qué tipo de paciente es». Quien interpreta
 * la lectura recibe la estrategia ya elegida y no vuelve a preguntar.
 *
 * El orden importa: una gestante de 16 años se interpreta como gestante,
 * porque es el perfil con metas más estrictas.
 */
final class InterpretationResolver
{
    /** @var array<string, class-string<ReadingInterpretation>> */
    private const STRATEGIES = [
        'adult' => AdultInterpretation::class,
        'pregnancy' => PregnancyInterpretation::class,
        'elderly' => ElderlyInterpretation::class,
        'pediatric' => PediatricInterpretation::class,
    ];

    public function for(?User $patient): ReadingInterpretation
    {
        $edad = $patient?->age();

        return match (true) {
            (bool) $patient?->is_pregnant => new PregnancyInterpretation,
            $edad !== null && $edad < 18 => new PediatricInterpretation,
            $edad !== null && $edad >= 65 => new ElderlyInterpretation,
            default => new AdultInterpretation,
        };
    }

    public function byKey(string $key): ReadingInterpretation
    {
        $clase = self::STRATEGIES[$key] ?? AdultInterpretation::class;

        return new $clase;
    }

    /** @return list<array<string, mixed>> */
    public static function catalog(): array
    {
        return array_values(array_map(function (string $clase) {
            $estrategia = new $clase;

            return ['key' => $estrategia->key(), 'label' => $estrategia->label(), 'targets' => $estrategia->targets()];
        }, self::STRATEGIES));
    }
}
