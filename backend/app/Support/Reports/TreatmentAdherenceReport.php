<?php

namespace App\Support\Reports;

use App\Models\PatientTreatment;
use App\Models\User;
use App\Support\Records\UserRole;

/**
 * CONCRETE CLASS: tratamientos por estado.
 *
 * Redefine el gancho de anonimización: el médico ve a sus pacientes por
 * nombre; el administrativo ve el mismo reporte con seudónimos. El paso lo
 * ejecuta la plantilla; el reporte sólo dice CUÁNDO hace falta.
 */
final class TreatmentAdherenceReport extends ClinicalReport
{
    public function key(): string
    {
        return 'treatment_adherence';
    }

    public function title(): string
    {
        return 'Seguimiento de tratamientos';
    }

    public function description(): string
    {
        return 'Cada tratamiento asignado, en qué estado está y cuántos días lleva.';
    }

    public function columns(): array
    {
        return [
            'patient' => 'Paciente',
            'protocol' => 'Protocolo',
            'state' => 'Estado',
            'phase' => 'Fase',
            'days' => 'Días desde el inicio',
            'suspension_reason' => 'Motivo de suspensión',
        ];
    }

    protected function requiresAnonymization(User $requester): bool
    {
        return $requester->role !== UserRole::Medico;
    }

    protected function collect(array $filters): array
    {
        return PatientTreatment::query()
            ->with('patient:id,name')
            ->when($filters['state'] ?? null, fn ($q, $estado) => $q->where('state', $estado))
            ->latest()
            ->get()
            ->map(fn (PatientTreatment $t) => [
                'patient_id' => $t->patient_id,
                'patient' => $t->patient?->name,
                'protocol' => $t->protocol()->label(),
                'state' => $t->state()->label(),
                'phase' => $t->current_phase ? "{$t->current_phase} de {$t->phaseCount()}" : '—',
                'days' => $t->started_at ? (int) $t->started_at->startOfDay()->diffInDays(now()->startOfDay()) : null,
                'suspension_reason' => $t->suspension_reason,
            ])
            ->all();
    }

    protected function summarize(array $rows): array
    {
        return ['total' => count($rows), 'by_state' => array_count_values(array_column($rows, 'state'))];
    }
}
