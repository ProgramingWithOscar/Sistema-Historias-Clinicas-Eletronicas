<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una transición del tratamiento: de qué estado a cuál, quién y por qué. */
#[Fillable(['patient_treatment_id', 'action', 'from_state', 'to_state', 'phase', 'reason', 'actor_id'])]
class PatientTreatmentEvent extends Model
{
    public const UPDATED_AT = null;

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
