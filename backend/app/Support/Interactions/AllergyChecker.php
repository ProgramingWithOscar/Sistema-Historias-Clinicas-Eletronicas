<?php

namespace App\Support\Interactions;

use App\Models\User;
use App\Support\Interactions\Parts\DrugInteraction;

/**
 * Verificación fármaco-alergia.
 *
 * Completa el objetivo de soporte a la decisión: el módulo ya detectaba
 * interacciones **entre fármacos**; esto detecta que se esté recetando algo a
 * lo que el paciente declaró ser alérgico.
 *
 * Reutiliza el vocabulario del módulo de interacciones —`DrugInteraction` y su
 * escala de gravedad— en lugar de inventar uno paralelo, de modo que la
 * interfaz presenta las dos clases de hallazgo de la misma forma.
 *
 * Una alergia declarada es siempre **contraindicada**: no es un riesgo a
 * vigilar, es un fármaco que no debe administrarse.
 */
final class AllergyChecker
{
    /**
     * @param  list<string>  $activeIngredients
     * @return list<DrugInteraction>
     */
    public function check(User $patient, array $activeIngredients): array
    {
        $alergias = $patient->allergies ?? [];

        if ($alergias === []) {
            return [];
        }

        $hallazgos = [];

        foreach ($activeIngredients as $principio) {
            foreach ($alergias as $alergia) {
                if ($this->normalize($principio) !== $this->normalize($alergia)) {
                    continue;
                }

                $hallazgos[] = new DrugInteraction(
                    drugA: $principio,
                    drugB: 'Alergia declarada del paciente',
                    severity: InteractionSeverity::Contraindicada,
                    description: "El paciente declaró alergia a {$alergia}. No debe administrarse.",
                    source: 'historia_clinica',
                );
            }
        }

        return $hallazgos;
    }

    private function normalize(string $texto): string
    {
        return strtr(mb_strtolower(trim($texto)), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
    }
}
