<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una versión guardada de un borrador: la forma persistida de un memento.
 *
 * `sealed_state` va oculto en la serialización: aunque alguien devolviera el
 * modelo tal cual en una respuesta, el contenido sellado no saldría.
 */
#[Fillable([
    'clinical_draft_id',
    'number',
    'label',
    'sealed_state',
    'changed_fields',
    'status',
])]
#[Hidden(['sealed_state'])]
class ClinicalDraftVersion extends Model
{
    public const ACTIVE = 'active';

    public const UNDONE = 'undone';

    public const DISCARDED = 'discarded';

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'changed_fields' => 'array',
        ];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(ClinicalDraft::class, 'clinical_draft_id');
    }
}
