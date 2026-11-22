<?php

namespace App\Support\Drafts;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * ORIGINATOR del patrón Memento (GoF).
 *
 * Es la nota de atención **mientras se escribe**: el contenido que más tarde
 * recibirá el director del patrón Builder para armar la nota definitiva. Un
 * médico la llena durante quince o veinte minutos, cambia de idea, borra un
 * diagnóstico y lo vuelve a poner. Este objeto es el único que sabe:
 *
 * - **fotografiarse** (`save`), entregando un memento sellado, y
 * - **volver** a una fotografía anterior (`restore`).
 *
 * Nadie más toca su estado interno. El cuidador guarda las fotografías sin
 * poder leerlas, y el controlador sólo pide «guarda», «deshaz» o «vuelve a
 * la versión 3».
 */
final class EncounterDraft
{
    /**
     * Campos que admite un borrador: los mismos que recibe el director al
     * armar la nota, más los propios de cada tipo de atención.
     */
    public const FIELDS = [
        'encounter_type',
        'patient_id',
        'professional_license',
        'chief_complaint',
        'present_illness',
        'history',
        'physical_exam',
        'diagnoses',
        'treatment_plan',
        'prescriptions',
        'triage',
        'service',
        'consent',
        'channel',
        'program',
        'follow_up_at',
    ];

    /** @var array<string, mixed> */
    private array $content = [];

    /** @param  array<string, mixed>  $content */
    public function __construct(array $content = [])
    {
        $this->content = $this->only($content);
    }

    /** @return array<string, mixed> */
    public function content(): array
    {
        return $this->content;
    }

    /**
     * Aplica cambios y devuelve qué campos cambiaron de verdad.
     *
     * Un valor `null` o vacío quita el campo: así se «borra» una sección del
     * borrador, que es justo lo que después se quiere poder deshacer.
     *
     * @param  array<string, mixed>  $changes
     * @return list<string>
     */
    public function edit(array $changes): array
    {
        $cambiados = [];

        foreach ($this->only($changes) as $campo => $valor) {
            $vacio = $valor === null || $valor === '' || $valor === [];
            $antes = $this->content[$campo] ?? null;

            if ($vacio) {
                if (array_key_exists($campo, $this->content)) {
                    unset($this->content[$campo]);
                    $cambiados[] = $campo;
                }

                continue;
            }

            if ($antes !== $valor) {
                $this->content[$campo] = $valor;
                $cambiados[] = $campo;
            }
        }

        return $cambiados;
    }

    /**
     * Crea un memento con el estado actual.
     *
     * Sólo el originador sabe sellar: el memento recibe un bloque cifrado y los
     * metadatos que el cuidador sí puede ver.
     *
     * @param  list<string>  $changedFields
     */
    public function save(string $label, array $changedFields = []): DraftMemento
    {
        return new DraftMemento(
            sealedState: Crypt::encryptString(json_encode($this->content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
            label: $label,
            changedFields: array_values($changedFields),
            takenAt: Carbon::now(),
        );
    }

    /**
     * Vuelve al estado de un memento.
     *
     * Restaura el estado COMPLETO, no una diferencia: después de esto el
     * borrador es exactamente el que era cuando se tomó la fotografía.
     *
     * @throws InvalidArgumentException si el memento no fue producido por un borrador
     */
    public function restore(DraftMemento $memento): void
    {
        try {
            $estado = json_decode(Crypt::decryptString($memento->sealed()), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw new InvalidArgumentException('El memento está dañado o no pertenece a un borrador.');
        }

        $this->content = $this->only($estado);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function only(array $data): array
    {
        return array_intersect_key($data, array_flip(self::FIELDS));
    }
}
