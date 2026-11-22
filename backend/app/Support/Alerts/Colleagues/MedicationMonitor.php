<?php

namespace App\Support\Alerts\Colleagues;

use App\Models\ClinicalEncounter;
use App\Support\Interactions\InteractionReport;
use App\Support\Interactions\InteractionSeverity;
use Illuminate\Support\Carbon;

/**
 * CONCRETE COLLEAGUE: vigila la medicación del paciente.
 *
 * Tiene dos caras, y las dos pasan por el mediador:
 *
 * - **Emite**: cuando una verificación de fórmula encuentra una interacción
 *   grave o contraindicada, lo informa.
 * - **Responde**: cuando el mediador necesita saber qué está tomando el
 *   paciente —para decidir si una glucosa baja tiene que ver con su
 *   tratamiento—, se lo pregunta a este colega.
 *
 * El monitor de signos vitales nunca le pregunta directamente; ni siquiera
 * sabe que existe.
 */
final class MedicationMonitor extends AlertColleague
{
    /**
     * Acepta un reporte nulo —no hubo nada que verificar— para que quien
     * informa no tenga que comprobarlo antes.
     */
    public function observe(?InteractionReport $report, int $patientId): void
    {
        $peor = $report?->mostSevere();

        if ($peor === null || $peor->severity->weight() < InteractionSeverity::Grave->weight()) {
            return;
        }

        $this->mediator->notify($this, 'interaction.severe', [
            'patient_id' => $patientId,
            'interaction' => $peor,
            'checked_drugs' => $report->checkedDrugs,
        ]);
    }

    /**
     * Principios activos con prescripción vigente hoy.
     *
     * Una prescripción está vigente desde la atención hasta que se cumplen los
     * días de tratamiento indicados.
     *
     * @return list<string>
     */
    public function activeMedications(int $patientId): array
    {
        $hoy = Carbon::now();
        $vigentes = [];

        $atenciones = ClinicalEncounter::query()
            ->where('patient_id', $patientId)
            ->where('attended_at', '>=', $hoy->copy()->subDays(365))
            ->get(['attended_at', 'prescriptions']);

        foreach ($atenciones as $atencion) {
            foreach ($atencion->prescriptions ?? [] as $receta) {
                $fin = $atencion->attended_at->copy()->addDays((int) ($receta['duration_days'] ?? 0));

                if ($fin->greaterThanOrEqualTo($hoy)) {
                    $vigentes[] = (string) $receta['active_ingredient'];
                }
            }
        }

        return array_values(array_unique($vigentes));
    }
}
