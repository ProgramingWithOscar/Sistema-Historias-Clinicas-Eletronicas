<?php

namespace App\Support\Drafts;

use Illuminate\Support\Carbon;

/**
 * MEMENTO del patrón Memento (GoF).
 *
 * Una fotografía del borrador en un instante. Es inmutable y tiene DOS caras,
 * que es lo que define al patrón:
 *
 * - **Interfaz estrecha** —la que ve el cuidador—: etiqueta, momento y campos
 *   cambiados. Basta para listar versiones, ordenarlas y guardarlas, y no
 *   revela ni una palabra de la nota.
 * - **Interfaz amplia** —la que ve el originador—: el estado completo. Aquí no
 *   existe como getter: el estado viaja **sellado** (cifrado con la clave de la
 *   aplicación) y sólo `EncounterDraft` sabe abrirlo.
 *
 * PHP no tiene clases amigas como C++, que es como el libro resuelve la
 * interfaz amplia. El sellado consigue lo mismo de forma verificable: el
 * cuidador guarda el memento en la base de datos, pero lo que guarda es un
 * bloque opaco. Y de paso, la tabla de versiones no deja texto clínico en claro.
 */
final class DraftMemento
{
    /**
     * @param  list<string>  $changedFields
     */
    public function __construct(
        private readonly string $sealedState,
        private readonly string $label,
        private readonly array $changedFields,
        private readonly Carbon $takenAt,
    ) {}

    // ── Interfaz estrecha: lo que puede ver cualquiera ──────────────────────

    public function label(): string
    {
        return $this->label;
    }

    /** @return list<string> */
    public function changedFields(): array
    {
        return $this->changedFields;
    }

    public function takenAt(): Carbon
    {
        return $this->takenAt->copy();
    }

    /**
     * El estado tal como se guarda: opaco.
     *
     * El cuidador lo necesita para persistir el memento, pero no puede hacer
     * nada con él salvo devolverlo.
     */
    public function sealed(): string
    {
        return $this->sealedState;
    }
}
