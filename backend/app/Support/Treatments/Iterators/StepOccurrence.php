<?php

namespace App\Support\Treatments\Iterators;

use App\Support\Treatments\Contracts\TreatmentComponent;

/**
 * Lo que entrega el iterador en cada vuelta: un paso del plan **en su contexto**.
 *
 * Un paso suelto no sabe en qué fase está ni en qué día del tratamiento cae:
 * eso depende de dónde está colgado en el árbol. El iterador sí lo sabe,
 * porque va recorriendo el árbol, y lo deja anotado aquí. Es la información
 * que se perdería si el cliente recibiera sólo la hoja.
 */
final class StepOccurrence
{
    /**
     * @param  list<string>  $path  fases que hay que atravesar para llegar al paso
     */
    private function __construct(
        public readonly TreatmentComponent $step,
        public readonly array $path,
        public readonly int $startsOnDay,
        public readonly int $endsOnDay,
    ) {}

    /**
     * Ubica la hoja en el calendario a partir del día en que arranca su fase.
     *
     * - Un **medicamento** ocupa toda su duración: del día de inicio en adelante.
     * - Un **control** es puntual: ocurre el día indicado, contado desde la fase.
     * - Una **educación** se imparte en la consulta que abre la fase.
     *
     * @param  list<string>  $path
     */
    public static function at(TreatmentComponent $step, array $path, int $phaseStartsOnDay): self
    {
        $dias = $step->durationDays();

        [$inicio, $fin] = match ($step->kind()) {
            'medication' => [$phaseStartsOnDay, $phaseStartsOnDay + max(1, $dias) - 1],
            'procedure' => [$phaseStartsOnDay + $dias - 1, $phaseStartsOnDay + $dias - 1],
            default => [$phaseStartsOnDay, $phaseStartsOnDay],
        };

        return new self($step, $path, $inicio, $fin);
    }

    /** Fase inmediata que contiene el paso. */
    public function phase(): ?string
    {
        return $this->path === [] ? null : $this->path[array_key_last($this->path)];
    }

    /** Profundidad en el árbol: 1 si cuelga de una fase de primer nivel. */
    public function depth(): int
    {
        return count($this->path);
    }

    public function isActiveOn(int $day): bool
    {
        return $day >= $this->startsOnDay && $day <= $this->endsOnDay;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            ...$this->step->toArray(),
            'phase' => $this->phase(),
            'path' => $this->path,
            'depth' => $this->depth(),
            'starts_on_day' => $this->startsOnDay,
            'ends_on_day' => $this->endsOnDay,
        ];
    }
}
