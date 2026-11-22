<?php

namespace App\Support\Alerts;

use App\Models\ClinicalAlert;
use App\Models\DeviceReading;
use App\Models\User;
use App\Support\Alerts\Colleagues\AlertColleague;
use App\Support\Alerts\Colleagues\CareTeamNotifier;
use App\Support\Alerts\Colleagues\MedicationMonitor;
use App\Support\Alerts\Colleagues\RecordFlagger;
use App\Support\Alerts\Colleagues\VitalSignsMonitor;
use App\Support\Alerts\Contracts\ClinicalAlertMediator;
use App\Support\Audit\AuditLogger;
use App\Support\Interactions\Parts\DrugInteraction;
use App\Support\Records\UserRole;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * CONCRETE MEDIATOR: coordina las alertas clínicas.
 *
 * Aquí, y sólo aquí, viven las reglas que cruzan módulos:
 *
 * 1. Una lectura crítica alerta a enfermería y marca el expediente. **Si
 *    además** el paciente toma un fármaco que puede explicar esa lectura —una
 *    glucosa baja con glibenclamida, una presión baja con antihipertensivos—,
 *    la alerta se escala al médico.
 * 2. Una interacción grave alerta al médico y marca el expediente.
 * 3. Cuando se atiende la última alerta pendiente del paciente, la marca se
 *    retira.
 *
 * Sin mediador, la regla 1 obligaría al monitor de signos vitales a conocer el
 * de medicación, el notificador y el expediente; la regla 3 obligaría al
 * notificador a conocer el expediente. Cada colega acabaría conociendo a todos
 * los demás: una red de N×(N−1) dependencias. Con el mediador son N, todas
 * apuntando al centro.
 */
final class CareCoordinationMediator implements ClinicalAlertMediator
{
    /**
     * Qué fármacos pueden explicar una lectura crítica de cada dispositivo.
     *
     * Es conocimiento que no es del monitor de signos vitales (no sabe de
     * fármacos) ni del de medicación (no sabe de dispositivos): es de la
     * coordinación entre ambos, y por eso está en el mediador.
     */
    private const RELATED_DRUGS = [
        'glucometer' => ['insulina', 'glibenclamida', 'glimepirida', 'gliclazida', 'sulfonilurea'],
        'sphygmomanometer' => ['losartan', 'enalapril', 'captopril', 'amlodipino', 'hidroclorotiazida', 'espironolactona', 'metoprolol', 'furosemida'],
        'pulse_oximeter' => ['morfina', 'tramadol', 'codeina', 'oxicodona', 'clonazepam', 'alprazolam', 'midazolam'],
    ];

    private readonly VitalSignsMonitor $vitalSigns;

    private readonly MedicationMonitor $medications;

    private readonly CareTeamNotifier $careTeam;

    private readonly RecordFlagger $records;

    public function __construct()
    {
        // El mediador crea a sus colegas y se presenta a cada uno: así ningún
        // colega puede existir sin mediador, ni conseguir la referencia a otro.
        $this->vitalSigns = new VitalSignsMonitor($this);
        $this->medications = new MedicationMonitor($this);
        $this->careTeam = new CareTeamNotifier($this);
        $this->records = new RecordFlagger($this);
    }

    public function vitalSigns(): VitalSignsMonitor
    {
        return $this->vitalSigns;
    }

    public function medications(): MedicationMonitor
    {
        return $this->medications;
    }

    public function careTeam(): CareTeamNotifier
    {
        return $this->careTeam;
    }

    public function notify(AlertColleague $sender, string $event, array $data = []): void
    {
        match ($event) {
            'reading.critical' => $this->onCriticalReading($data['reading']),
            'interaction.severe' => $this->onSevereInteraction($data['patient_id'], $data['interaction']),
            'alert.acknowledged' => $this->onAcknowledged($data['alert'], $data['by']),
            default => throw new InvalidArgumentException("Evento de alerta desconocido: «{$event}»."),
        };
    }

    /** Regla 1: lectura crítica → enfermería, y médico si hay un fármaco relacionado. */
    private function onCriticalReading(DeviceReading $reading): void
    {
        $patientId = (int) $reading->patient_id;
        $titulo = "{$reading->display}: {$this->formatValue($reading)} — lectura crítica";

        // El mediador consulta a un colega para decidir cómo reaccionan otros.
        $relacionados = $this->relatedDrugs($reading->device_type, $this->medications->activeMedications($patientId));

        $detalle = [
            'reading_id' => $reading->id,
            'device_type' => $reading->device_type,
            'loinc_code' => $reading->loinc_code,
            'value' => $reading->value,
            'unit' => $reading->unit,
            'related_medications' => $relacionados,
        ];

        $alertas = [
            $this->careTeam->raise($patientId, UserRole::Enfermero, 'urgente', $titulo, 'vital_signs', $detalle),
        ];

        if ($relacionados !== []) {
            $alertas[] = $this->careTeam->raise(
                $patientId,
                UserRole::Medico,
                'urgente',
                $titulo.' · posible relación con '.implode(', ', $relacionados),
                'vital_signs',
                [...$detalle, 'escalated' => true],
            );
        }

        $this->records->flag($patientId, $titulo);
        $this->audit('hce.alert.raised', $patientId, [
            'source' => 'vital_signs',
            'reading_id' => $reading->id,
            'roles' => array_map(fn (ClinicalAlert $a) => $a->target_role->value, $alertas),
            'escalated' => $relacionados !== [],
        ]);
    }

    /** Regla 2: interacción grave o contraindicada → médico. */
    private function onSevereInteraction(int $patientId, DrugInteraction $interaction): void
    {
        $titulo = "{$interaction->drugA} + {$interaction->drugB}: interacción {$interaction->severity->label()}";

        $alerta = $this->careTeam->raise($patientId, UserRole::Medico, 'alta', $titulo, 'medications', [
            'drug_a' => $interaction->drugA,
            'drug_b' => $interaction->drugB,
            'severity' => $interaction->severity->value,
            'description' => $interaction->description,
        ]);

        $this->records->flag($patientId, $titulo);
        $this->audit('hce.alert.raised', $patientId, [
            'source' => 'medications',
            'alert_id' => $alerta->id,
            'roles' => [UserRole::Medico->value],
            'severity' => $interaction->severity->value,
        ]);
    }

    /** Regla 3: sin alertas pendientes, el expediente deja de estar marcado. */
    private function onAcknowledged(ClinicalAlert $alert, User $by): void
    {
        $pendientes = $this->careTeam->pendingFor($alert->patient_id);

        if ($pendientes === 0) {
            $this->records->clear($alert->patient_id);
        }

        $this->audit('hce.alert.acknowledged', $alert->patient_id, [
            'alert_id' => $alert->id,
            'role' => $by->role?->value,
            'pending' => $pendientes,
            'record_cleared' => $pendientes === 0,
        ], $by->id);
    }

    /**
     * @param  list<string>  $activos
     * @return list<string>
     */
    private function relatedDrugs(string $deviceType, array $activos): array
    {
        $familia = self::RELATED_DRUGS[$deviceType] ?? [];

        return array_values(array_filter(
            $activos,
            fn (string $farmaco) => in_array(Str::of($farmaco)->ascii()->lower()->toString(), $familia, true),
        ));
    }

    private function formatValue(DeviceReading $reading): string
    {
        $componentes = $reading->components ?? [];

        if (isset($componentes['systolic'], $componentes['diastolic'])) {
            return "{$componentes['systolic']}/{$componentes['diastolic']} {$reading->unit}";
        }

        return rtrim(rtrim(number_format($reading->value, 1, '.', ''), '0'), '.')." {$reading->unit}";
    }

    /** @param  array<string, mixed>  $metadata */
    private function audit(string $action, int $patientId, array $metadata, ?int $actorId = null): void
    {
        AuditLogger::getInstance()->record(
            action: $action,
            actorId: $actorId,
            subjectType: User::class,
            subjectId: $patientId,
            metadata: $metadata,
        );
    }
}
