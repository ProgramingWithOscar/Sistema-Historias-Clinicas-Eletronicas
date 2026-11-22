<?php

namespace App\Support\Drafts;

use App\Models\ClinicalDraft;
use App\Models\ClinicalDraftVersion;
use App\Support\Drafts\Exceptions\NothingToRestoreException;
use Illuminate\Support\Collection;

/**
 * CARETAKER del patrón Memento (GoF).
 *
 * Guarda los mementos de un borrador y sabe cuál toca devolver al deshacer o
 * rehacer. Lo que NO hace es lo que define su papel:
 *
 * - **No lee** el contenido de ningún memento. Trabaja sólo con la interfaz
 *   estrecha: número, etiqueta, campos cambiados.
 * - **No modifica** el borrador. Entrega el memento y es el originador quien
 *   se restaura.
 *
 * Las versiones nunca se borran. Deshacer marca la última como `undone`, y una
 * edición posterior marca las deshechas como `discarded`. Así la pila de
 * deshacer se comporta como en cualquier editor, pero todo lo que se escribió
 * queda trazado (Res. 1995 de 1999).
 */
final class DraftHistory
{
    public function __construct(
        private readonly ClinicalDraft $draft,
    ) {}

    /**
     * Guarda un memento nuevo en la cima de la pila.
     *
     * Lo que se había deshecho deja de poder rehacerse: se escribió encima.
     */
    public function push(DraftMemento $memento): ClinicalDraftVersion
    {
        $this->draft->versions()
            ->where('status', ClinicalDraftVersion::UNDONE)
            ->update(['status' => ClinicalDraftVersion::DISCARDED]);

        return $this->draft->versions()->create([
            'number' => (int) $this->draft->versions()->max('number') + 1,
            'label' => $memento->label(),
            'sealed_state' => $memento->sealed(),
            'changed_fields' => $memento->changedFields(),
            'status' => ClinicalDraftVersion::ACTIVE,
        ]);
    }

    /**
     * Deshace la última versión y devuelve el memento al que hay que volver.
     *
     * @throws NothingToRestoreException si sólo queda la versión inicial
     */
    public function undo(): DraftMemento
    {
        $activas = $this->active();

        if ($activas->count() < 2) {
            throw new NothingToRestoreException('No hay cambios que deshacer: el borrador está en su versión inicial.');
        }

        $activas->last()->update(['status' => ClinicalDraftVersion::UNDONE]);

        return $this->toMemento($activas->get($activas->count() - 2));
    }

    /**
     * Rehace la versión deshecha más reciente.
     *
     * @throws NothingToRestoreException si no hay nada deshecho
     */
    public function redo(): DraftMemento
    {
        $siguiente = $this->draft->versions()
            ->where('status', ClinicalDraftVersion::UNDONE)
            ->orderBy('number')
            ->first();

        if ($siguiente === null) {
            throw new NothingToRestoreException('No hay cambios que rehacer.');
        }

        $siguiente->update(['status' => ClinicalDraftVersion::ACTIVE]);

        return $this->toMemento($siguiente);
    }

    /**
     * Memento de una versión concreta, sea cual sea su estado.
     *
     * Hasta una versión descartada se puede recuperar: por eso no se borran.
     */
    public function version(int $number): DraftMemento
    {
        $version = $this->draft->versions()->where('number', $number)->first();

        if ($version === null) {
            throw new NothingToRestoreException("El borrador no tiene una versión {$number}.");
        }

        return $this->toMemento($version);
    }

    public function canUndo(): bool
    {
        return $this->active()->count() >= 2;
    }

    public function canRedo(): bool
    {
        return $this->draft->versions()->where('status', ClinicalDraftVersion::UNDONE)->exists();
    }

    public function currentNumber(): ?int
    {
        return $this->active()->last()?->number;
    }

    /**
     * La lista de versiones, sólo con la interfaz estrecha.
     *
     * Ni siquiera aquí aparece el contenido: la lista se puede enseñar entera
     * sin revelar qué decía la nota en cada momento.
     *
     * @return list<array<string, mixed>>
     */
    public function versions(): array
    {
        $actual = $this->currentNumber();

        return $this->draft->versions()->get()->map(fn (ClinicalDraftVersion $v) => [
            'number' => $v->number,
            'label' => $v->label,
            'changed_fields' => $v->changed_fields,
            'status' => $v->status,
            'current' => $v->number === $actual,
            'created_at' => $v->created_at?->toIso8601String(),
        ])->all();
    }

    /** @return Collection<int, ClinicalDraftVersion> */
    private function active()
    {
        return $this->draft->versions()->where('status', ClinicalDraftVersion::ACTIVE)->get()->values();
    }

    private function toMemento(ClinicalDraftVersion $version): DraftMemento
    {
        return new DraftMemento(
            sealedState: $version->sealed_state,
            label: $version->label,
            changedFields: $version->changed_fields ?? [],
            takenAt: $version->created_at,
        );
    }
}
