<?php

namespace App\Support\Treatments\States;

use App\Models\PatientTreatment;
use App\Models\User;

/**
 * STATE del patrón State (GoF).
 *
 * Declara TODAS las acciones que se le pueden pedir a un tratamiento. Cada
 * estado concreto implementa las que tienen sentido en él y deja que las demás
 * se rechacen. El tratamiento (el contexto) no pregunta nunca «¿en qué estado
 * estoy?»: delega la acción en su estado actual y el estado decide.
 */
interface TreatmentState
{
    /** Nombre que se guarda en la base de datos. */
    public function name(): string;

    public function label(): string;

    /** ¿Se acabó el ciclo de vida? Un estado final no admite ninguna acción. */
    public function isFinal(): bool;

    /** @return list<string> Acciones que este estado acepta. */
    public function allowedActions(): array;

    public function start(PatientTreatment $treatment, User $actor): void;

    public function advance(PatientTreatment $treatment, User $actor): void;

    public function suspend(PatientTreatment $treatment, User $actor, string $reason): void;

    public function resume(PatientTreatment $treatment, User $actor): void;

    public function complete(PatientTreatment $treatment, User $actor): void;

    public function cancel(PatientTreatment $treatment, User $actor, string $reason): void;

    /**
     * Lo que el paciente debe hacer hoy. Sólo un tratamiento activo tiene
     * agenda: suspendido, programado o terminado, no le toca nada.
     *
     * @return list<array<string, mixed>>
     */
    public function today(PatientTreatment $treatment): array;
}
