<?php

namespace App\Support\Alerts\Colleagues;

use App\Models\ClinicalAlert;
use App\Models\User;
use App\Support\Records\UserRole;
use Illuminate\Support\Carbon;

/**
 * CONCRETE COLLEAGUE: el canal hacia el equipo asistencial.
 *
 * Crea las alertas dirigidas a un rol y registra cuándo alguien las atiende.
 * No decide CUÁNDO alertar ni A QUIÉN —eso es del mediador—: sólo sabe
 * cómo hacerlo.
 *
 * También emite: cuando un profesional atiende una alerta, se lo cuenta al
 * mediador, que decide si con eso el expediente ya puede dejar de estar
 * marcado. Es la comunicación en dos sentidos que distingue al Mediator de una
 * fachada.
 */
final class CareTeamNotifier extends AlertColleague
{
    /** @param  array<string, mixed>  $detail */
    public function raise(
        int $patientId,
        UserRole $targetRole,
        string $priority,
        string $title,
        string $source,
        array $detail = [],
    ): ClinicalAlert {
        return ClinicalAlert::create([
            'patient_id' => $patientId,
            'source' => $source,
            'target_role' => $targetRole,
            'priority' => $priority,
            'title' => $title,
            'detail' => $detail,
        ]);
    }

    public function acknowledge(ClinicalAlert $alert, User $by): ClinicalAlert
    {
        $alert->update([
            'acknowledged_by' => $by->id,
            'acknowledged_at' => Carbon::now(),
        ]);

        $this->mediator->notify($this, 'alert.acknowledged', ['alert' => $alert, 'by' => $by]);

        return $alert;
    }

    public function pendingFor(int $patientId): int
    {
        return ClinicalAlert::query()->pending()->where('patient_id', $patientId)->count();
    }
}
