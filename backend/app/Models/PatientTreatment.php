<?php

namespace App\Models;

use App\Support\Audit\AuditLogger;
use App\Support\Treatments\Contracts\TreatmentGroup;
use App\Support\Treatments\States\ActiveState;
use App\Support\Treatments\States\CancelledState;
use App\Support\Treatments\States\CompletedState;
use App\Support\Treatments\States\ScheduledState;
use App\Support\Treatments\States\SuspendedState;
use App\Support\Treatments\States\TreatmentState;
use App\Support\Treatments\TreatmentProtocol;
use App\Support\Treatments\TreatmentProtocolCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * CONTEXT del patrón State (GoF): un protocolo asignado a un paciente.
 *
 * Sus acciones públicas —iniciar, avanzar, suspender, reanudar, completar,
 * cancelar— no contienen ni un condicional sobre el estado: todas delegan en
 * el estado actual. Qué pasa al suspender un tratamiento activo y qué pasa al
 * suspender uno ya completado está escrito en dos clases distintas, no en dos
 * ramas de un `if`.
 */
#[Fillable([
    'patient_id',
    'protocol_key',
    'prescribed_by',
    'state',
    'current_phase',
    'started_at',
    'phase_started_at',
    'suspended_at',
    'suspension_reason',
    'ended_at',
])]
class PatientTreatment extends Model
{
    /** Las clases de estado, por el nombre que se guarda en la base de datos. */
    private const STATES = [
        'scheduled' => ScheduledState::class,
        'active' => ActiveState::class,
        'suspended' => SuspendedState::class,
        'completed' => CompletedState::class,
        'cancelled' => CancelledState::class,
    ];

    protected $attributes = [
        'state' => 'scheduled',
        'current_phase' => 0,
    ];

    protected function casts(): array
    {
        return [
            'current_phase' => 'integer',
            'started_at' => 'datetime',
            'phase_started_at' => 'datetime',
            'suspended_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function prescriber(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prescribed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PatientTreatmentEvent::class)->orderBy('id');
    }

    // ── Estado ──────────────────────────────────────────────────────────────

    public function state(): TreatmentState
    {
        $clase = self::STATES[$this->state] ?? throw new UnexpectedValueException("Estado desconocido: «{$this->state}».");

        return new $clase;
    }

    /**
     * Cambia de estado. La llaman SÓLO los estados: son ellos los que saben
     * cuál es el siguiente.
     */
    public function transitionTo(TreatmentState $next, string $action, User $actor, ?string $reason = null): void
    {
        $anterior = $this->state;

        DB::transaction(function () use ($next, $action, $actor, $reason, $anterior) {
            $this->state = $next->name();
            $this->save();

            $this->events()->create([
                'action' => $action,
                'from_state' => $anterior,
                'to_state' => $next->name(),
                'phase' => $this->current_phase,
                'reason' => $reason,
                'actor_id' => $actor->id,
            ]);
        });

        AuditLogger::getInstance()->record(
            action: "hce.treatment.{$action}",
            actorId: $actor->id,
            subjectType: self::class,
            subjectId: $this->id,
            metadata: [
                'patient_id' => $this->patient_id,
                'protocol' => $this->protocol_key,
                'from' => $anterior,
                'to' => $next->name(),
                'phase' => $this->current_phase,
                'reason' => $reason,
            ],
        );
    }

    // ── Acciones: todas delegan, ninguna pregunta ───────────────────────────

    public function start(User $actor): void
    {
        $this->state()->start($this, $actor);
    }

    public function advance(User $actor): void
    {
        $this->state()->advance($this, $actor);
    }

    public function suspend(User $actor, string $reason): void
    {
        $this->state()->suspend($this, $actor, $reason);
    }

    public function resume(User $actor): void
    {
        $this->state()->resume($this, $actor);
    }

    public function complete(User $actor): void
    {
        $this->state()->complete($this, $actor);
    }

    public function cancel(User $actor, string $reason): void
    {
        $this->state()->cancel($this, $actor, $reason);
    }

    /** @return list<array<string, mixed>> */
    public function today(): array
    {
        return $this->state()->today($this);
    }

    // ── Protocolo ───────────────────────────────────────────────────────────

    public function protocol(): TreatmentProtocol
    {
        return app(TreatmentProtocolCatalog::class)->get($this->protocol_key);
    }

    public function phaseCount(): int
    {
        return count($this->protocol()->children());
    }

    /** Fase en curso (1..N), o null si no ha empezado. */
    public function phase(): ?TreatmentGroup
    {
        return $this->current_phase < 1 ? null : ($this->protocol()->children()[$this->current_phase - 1] ?? null);
    }
}
