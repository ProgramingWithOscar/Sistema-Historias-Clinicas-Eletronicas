<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Borrador de una nota de atención, todavía fuera de la historia clínica.
 *
 * Persiste el estado actual del originador (`EncounterDraft`). Las versiones
 * anteriores no están aquí: las guarda el cuidador en `versions`.
 */
#[Fillable([
    'author_id',
    'patient_id',
    'encounter_type',
    'content',
    'encounter_id',
    'finalized_at',
])]
class ClinicalDraft extends Model
{
    protected function casts(): array
    {
        return [
            'content' => 'array',
            'finalized_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(ClinicalEncounter::class, 'encounter_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ClinicalDraftVersion::class)->orderBy('number');
    }

    public function isFinalized(): bool
    {
        return $this->finalized_at !== null;
    }
}
