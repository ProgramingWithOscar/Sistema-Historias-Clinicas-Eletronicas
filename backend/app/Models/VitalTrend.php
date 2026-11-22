<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tendencia de un signo vital de un paciente. La escribe sólo
 * `VitalTrendObserver`.
 */
#[Fillable(['patient_id', 'loinc_code', 'display', 'unit', 'direction', 'values', 'last_reading_id'])]
class VitalTrend extends Model
{
    public const LABELS = [
        'rising' => 'En subida',
        'falling' => 'En bajada',
        'stable' => 'Estable',
        'insufficient' => 'Pocas lecturas',
    ];

    protected function casts(): array
    {
        return ['values' => 'array'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }
}
