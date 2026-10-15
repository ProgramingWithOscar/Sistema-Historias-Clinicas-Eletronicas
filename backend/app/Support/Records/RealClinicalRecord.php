<?php

namespace App\Support\Records;

use App\Models\ClinicalEncounter;
use App\Models\DeviceReading;
use App\Models\User;
use App\Support\Interop\ClinicalExchangeFactoryResolver;
use App\Support\Interop\ClinicalRecordExporter;
use App\Support\Records\Contracts\ClinicalRecord;

/**
 * REAL SUBJECT del patrón Proxy.
 *
 * La historia clínica de verdad: lee lo que hay en la base de datos y lo
 * entrega sin preguntar nada a nadie.
 *
 * Que no tenga ni una comprobación de permisos es deliberado y es lo que hace
 * limpio el diseño: el control de acceso es una responsabilidad distinta a la
 * de reunir el expediente, y mezclarlas llenaría cada método de condicionales
 * sobre roles. Aquí sólo vive el «qué»; el «quién puede» vive en el proxy.
 *
 * Como contrapartida, esta clase nunca debe exponerse directamente a una
 * petición: quien la instancia asume que ya se verificó el acceso.
 */
final class RealClinicalRecord implements ClinicalRecord
{
    public function __construct(
        private readonly User $patient,
    ) {}

    public function patient(): array
    {
        return [
            'id' => $this->patient->id,
            'name' => $this->patient->name,
            'document_type' => $this->patient->document_type,
            'document_number' => $this->patient->document_number,
            'age' => $this->patient->age(),
            'allergies' => $this->patient->allergies ?? [],
        ];
    }

    public function summary(): array
    {
        $atenciones = ClinicalEncounter::where('patient_id', $this->patient->id);
        $lecturas = DeviceReading::where('patient_id', $this->patient->id);

        return [
            'encounters' => (clone $atenciones)->count(),
            'readings' => (clone $lecturas)->count(),
            'last_encounter_at' => (clone $atenciones)->max('attended_at'),
            'last_reading_at' => (clone $lecturas)->max('measured_at'),
        ];
    }

    public function encounters(): array
    {
        return ClinicalEncounter::where('patient_id', $this->patient->id)
            ->latest('attended_at')
            ->limit(25)
            ->get()
            ->map(fn (ClinicalEncounter $e) => [
                'id' => $e->id,
                'type' => $e->type->label(),
                'attended_at' => $e->attended_at?->toIso8601String(),
                'chief_complaint' => $e->chief_complaint,
                'present_illness' => $e->present_illness,
                'diagnoses' => $e->diagnoses,
                'treatment_plan' => $e->treatment_plan,
                'prescriptions' => $e->prescriptions ?? [],
            ])
            ->all();
    }

    public function vitals(): array
    {
        return DeviceReading::where('patient_id', $this->patient->id)
            ->latest('measured_at')
            ->limit(25)
            ->get()
            ->map(fn (DeviceReading $r) => [
                'id' => $r->id,
                'display' => $r->display,
                'loinc_code' => $r->loinc_code,
                'value' => $r->value,
                'unit' => $r->unit,
                'severity' => $r->severity->value,
                'severity_label' => $r->severity->label(),
                'measured_at' => $r->measured_at?->toIso8601String(),
            ])
            ->all();
    }

    public function export(string $standard, array $seals = []): array
    {
        $factory = (new ClinicalExchangeFactoryResolver)->for($standard);

        return (new ClinicalRecordExporter($factory, $seals))->export($this->patient);
    }
}
