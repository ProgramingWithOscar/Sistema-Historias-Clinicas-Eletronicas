<?php

namespace App\Support\Orders\Commands;

use App\Models\PatientTreatment;
use App\Support\Treatments\TreatmentProtocolCatalog;
use Illuminate\Validation\Rule;

/**
 * CONCRETE COMMAND: iniciar un protocolo de tratamiento.
 *
 * Receptor: `PatientTreatment` (el contexto del State de la semana 14).
 * Deshacer: cancelar el tratamiento con el motivo de la anulación. No se borra:
 * queda en la bitácora que se prescribió y se anuló.
 */
final class StartTreatmentCommand extends BaseCommand
{
    public static function type(): string
    {
        return 'start_treatment';
    }

    public static function label(): string
    {
        return 'Iniciar protocolo de tratamiento';
    }

    public static function rules(): array
    {
        return ['protocol' => ['required', 'string', Rule::in(app(TreatmentProtocolCatalog::class)->keys())]];
    }

    public function describe(): string
    {
        return 'Iniciar «'.app(TreatmentProtocolCatalog::class)->get($this->payload['protocol'])->label().'»';
    }

    public function execute(): array
    {
        $tratamiento = PatientTreatment::create([
            'patient_id' => $this->patient->id,
            'protocol_key' => $this->payload['protocol'],
            'prescribed_by' => $this->orderer->id,
        ]);

        $tratamiento->events()->create([
            'action' => 'prescribe',
            'to_state' => 'scheduled',
            'actor_id' => $this->orderer->id,
        ]);

        $tratamiento->start($this->orderer);

        return ['treatment_id' => $tratamiento->id];
    }

    public function undo(array $result, string $reason): void
    {
        PatientTreatment::findOrFail($result['treatment_id'])->cancel($this->orderer, "Orden anulada: {$reason}");
    }
}
