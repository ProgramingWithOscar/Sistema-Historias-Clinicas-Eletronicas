<?php

namespace App\Support\Treatments\Visitors;

use App\Support\Treatments\Steps\EducationStep;
use App\Support\Treatments\Steps\MedicationStep;
use App\Support\Treatments\Steps\ProcedureStep;
use App\Support\Treatments\TreatmentProtocol;

/**
 * CONCRETE VISITOR: exporta el protocolo como recurso FHIR R4 `CarePlan`.
 *
 * Conecta con la interoperabilidad de la semana 5: la historia ya se exporta
 * en FHIR, y ahora también el plan de manejo. Cada tipo de nodo se traduce a
 * un tipo de actividad distinto del estándar:
 *
 * | Nodo        | `activity.detail.kind`  |
 * |-------------|-------------------------|
 * | Medicamento | `MedicationRequest`     |
 * | Control     | `ServiceRequest`        |
 * | Educación   | `CommunicationRequest`  |
 */
final class FhirCarePlanVisitor extends TreeWalkingVisitor
{
    /** @var list<array<string, mixed>> */
    private array $activities = [];

    /** @var array<string, mixed> */
    private array $plan = [];

    public function visitProtocol(TreatmentProtocol $protocol): mixed
    {
        $this->plan = array_filter([
            'resourceType' => 'CarePlan',
            'id' => $protocol->key(),
            'status' => 'draft',
            'intent' => 'plan',
            'title' => $protocol->label(),
            'description' => $protocol->indication(),
            'note' => $protocol->evidence() ? [['text' => $protocol->evidence()]] : null,
        ]);

        return parent::visitProtocol($protocol);
    }

    public function visitMedication(MedicationStep $step): mixed
    {
        $this->activities[] = $this->activity('MedicationRequest', $step->label(), [
            'productCodeableConcept' => ['text' => $step->activeIngredient()],
            'scheduledTiming' => [
                'repeat' => [
                    'frequency' => $step->dosesPerDay(),
                    'period' => 1,
                    'periodUnit' => 'd',
                    'boundsDuration' => ['value' => $step->durationDays(), 'unit' => 'd', 'system' => 'http://unitsofmeasure.org', 'code' => 'd'],
                ],
            ],
            'quantity' => ['value' => $step->dosesPerDay() * $step->durationDays(), 'unit' => 'tomas'],
        ]);

        return null;
    }

    public function visitProcedure(ProcedureStep $step): mixed
    {
        $this->activities[] = $this->activity('ServiceRequest', $step->label(), [
            'scheduledString' => "Día {$step->onDay()} de «{$this->currentPhase()}»",
        ]);

        return null;
    }

    public function visitEducation(EducationStep $step): mixed
    {
        $this->activities[] = $this->activity('CommunicationRequest', $step->label(), [
            'scheduledString' => "Al iniciar «{$this->currentPhase()}»",
        ]);

        return null;
    }

    public function result(): array
    {
        return [...$this->plan, 'activity' => $this->activities];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function activity(string $kind, string $text, array $extra): array
    {
        return [
            'detail' => [
                'kind' => $kind,
                'code' => ['text' => $text],
                'status' => 'not-started',
                'description' => $this->currentPhase(),
                ...$extra,
            ],
        ];
    }
}
