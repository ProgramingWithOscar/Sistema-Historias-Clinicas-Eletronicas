<?php

namespace App\Support\Care;

use App\Models\ClinicalEncounter;
use App\Support\Interactions\InteractionReport;

/**
 * Lo que devuelve la fachada después de una atención completa.
 *
 * Reúne en un solo objeto lo que hoy habría que recoger de cuatro respuestas
 * distintas: la nota registrada, el resultado de la verificación de la fórmula,
 * el protocolo aplicado y el documento de intercambio si se pidió.
 *
 * `steps` deja constancia de qué subsistemas se coordinaron. No hace falta para
 * funcionar, pero convierte la caja negra en algo auditable: quien recibe la
 * respuesta puede ver exactamente qué se hizo y en qué orden.
 */
final class CareResult
{
    /**
     * @param  array<string, mixed>|null  $protocol
     * @param  array<string, mixed>|null  $export
     * @param  list<string>  $steps
     */
    public function __construct(
        public readonly ClinicalEncounter $encounter,
        public readonly ?InteractionReport $interactions = null,
        public readonly ?array $protocol = null,
        public readonly ?array $export = null,
        public readonly array $steps = [],
    ) {}

    /** ¿Hay algo que el profesional deba mirar antes de entregar la fórmula? */
    public function hasWarnings(): bool
    {
        return $this->interactions?->hasWarnings() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'encounter_id' => $this->encounter->id,
            'has_warnings' => $this->hasWarnings(),
            'interactions' => $this->interactions?->toArray(),
            'protocol' => $this->protocol,
            'export' => $this->export,
            'steps' => $this->steps,
        ];
    }
}
