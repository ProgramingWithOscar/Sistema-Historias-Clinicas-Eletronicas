<?php

namespace App\Support\Orders\Commands;

use App\Models\PatientTreatment;

/**
 * CONCRETE COMMAND: suspender un tratamiento en curso.
 *
 * Receptor: `PatientTreatment`. Deshacer: reanudarlo. Si el tratamiento ya no
 * está suspendido cuando se pide deshacer (otro médico lo canceló, por
 * ejemplo), el estado lo rechaza: el comando no se salta las reglas del State.
 */
final class SuspendTreatmentCommand extends BaseCommand
{
    public static function type(): string
    {
        return 'suspend_treatment';
    }

    public static function label(): string
    {
        return 'Suspender tratamiento';
    }

    public static function rules(): array
    {
        return [
            'treatment_id' => ['required', 'integer', 'exists:patient_treatments,id'],
            'reason' => ['required', 'string', 'min:5', 'max:200'],
        ];
    }

    public function describe(): string
    {
        return "Suspender el tratamiento #{$this->payload['treatment_id']}: {$this->payload['reason']}";
    }

    public function execute(): array
    {
        $tratamiento = PatientTreatment::where('patient_id', $this->patient->id)->findOrFail($this->payload['treatment_id']);
        $tratamiento->suspend($this->orderer, $this->payload['reason']);

        return ['treatment_id' => $tratamiento->id];
    }

    public function undo(array $result, string $reason): void
    {
        PatientTreatment::findOrFail($result['treatment_id'])->resume($this->orderer);
    }
}
