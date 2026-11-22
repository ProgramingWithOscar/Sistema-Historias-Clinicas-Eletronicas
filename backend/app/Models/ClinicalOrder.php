<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un comando clínico persistido: lo que se ordenó, cuándo y qué produjo. */
#[Fillable([
    'patient_id',
    'ordered_by',
    'type',
    'payload',
    'status',
    'execute_at',
    'executed_at',
    'result',
    'undone_at',
    'undone_by',
    'undo_reason',
    'error',
])]
class ClinicalOrder extends Model
{
    public const SCHEDULED = 'scheduled';

    public const EXECUTED = 'executed';

    public const UNDONE = 'undone';

    public const CANCELLED = 'cancelled';

    public const FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'result' => 'array',
            'execute_at' => 'datetime',
            'executed_at' => 'datetime',
            'undone_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function orderer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }
}
