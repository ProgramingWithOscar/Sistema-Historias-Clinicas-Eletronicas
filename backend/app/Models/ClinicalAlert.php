<?php

namespace App\Models;

use App\Support\Records\UserRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alerta dirigida a un rol del equipo asistencial.
 *
 * La crea `CareTeamNotifier` cuando el mediador se lo pide; ningún otro módulo
 * escribe en esta tabla.
 */
#[Fillable([
    'patient_id',
    'source',
    'target_role',
    'priority',
    'title',
    'detail',
    'acknowledged_by',
    'acknowledged_at',
])]
class ClinicalAlert extends Model
{
    protected function casts(): array
    {
        return [
            'target_role' => UserRole::class,
            'detail' => 'array',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function isPending(): bool
    {
        return $this->acknowledged_at === null;
    }

    /** @param  Builder<self>  $query */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('acknowledged_at');
    }
}
