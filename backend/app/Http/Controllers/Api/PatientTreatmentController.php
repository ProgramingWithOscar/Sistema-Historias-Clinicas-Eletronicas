<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PatientTreatment;
use App\Models\PatientTreatmentEvent;
use App\Support\Records\UserRole;
use App\Support\Treatments\TreatmentProtocolCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Tratamientos asignados a pacientes (patrón State).
 *
 * El controlador no conoce ningún estado. Recibe la acción, la pasa al
 * tratamiento, y si el estado actual no la admite responde 409 con las
 * acciones que sí admite. La interfaz pinta sólo esos botones.
 */
class PatientTreatmentController extends Controller
{
    private const ACTIONS = ['start', 'advance', 'suspend', 'resume', 'complete', 'cancel'];

    /** Acciones que exigen dejar constancia del motivo. */
    private const NEED_REASON = ['suspend', 'cancel'];

    public function __construct(
        private readonly TreatmentProtocolCatalog $catalog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tratamientos = PatientTreatment::query()
            ->with(['patient:id,name', 'prescriber:id,name', 'events.actor:id,name'])
            ->when($request->filled('patient_id'), fn ($q) => $q->where('patient_id', $request->integer('patient_id')))
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (PatientTreatment $t) => $this->present($t));

        return response()->json(['data' => $tratamientos]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->onlyPhysicians($request);

        $datos = $request->validate([
            'patient_id' => ['required', 'integer', 'exists:users,id'],
            'protocol' => ['required', 'string', Rule::in($this->catalog->keys())],
            'start_now' => ['sometimes', 'boolean'],
        ]);

        $tratamiento = PatientTreatment::create([
            'patient_id' => $datos['patient_id'],
            'protocol_key' => $datos['protocol'],
            'prescribed_by' => $request->user()->id,
        ]);

        $tratamiento->events()->create([
            'action' => 'prescribe',
            'from_state' => null,
            'to_state' => 'scheduled',
            'actor_id' => $request->user()->id,
        ]);

        if ($datos['start_now'] ?? false) {
            $tratamiento->start($request->user());
        }

        return response()->json(['data' => $this->present($tratamiento->fresh())], 201);
    }

    public function show(int $treatment): JsonResponse
    {
        return response()->json(['data' => $this->present(PatientTreatment::findOrFail($treatment))]);
    }

    /**
     * Una acción sobre el tratamiento. Fíjese en lo que NO hay: ningún `if`
     * sobre el estado. Ésa decisión es del estado.
     */
    public function transition(Request $request, int $treatment, string $action): JsonResponse
    {
        $this->onlyPhysicians($request);
        abort_unless(in_array($action, self::ACTIONS, true), 404);

        $datos = $request->validate([
            'reason' => [in_array($action, self::NEED_REASON, true) ? 'required' : 'nullable', 'string', 'min:5', 'max:250'],
        ], ['reason.required' => 'Debe indicarse el motivo.']);

        $tratamiento = PatientTreatment::findOrFail($treatment);
        $usuario = $request->user();

        match ($action) {
            'start' => $tratamiento->start($usuario),
            'advance' => $tratamiento->advance($usuario),
            'suspend' => $tratamiento->suspend($usuario, $datos['reason']),
            'resume' => $tratamiento->resume($usuario),
            'complete' => $tratamiento->complete($usuario),
            'cancel' => $tratamiento->cancel($usuario, $datos['reason']),
        };

        return response()->json(['data' => $this->present($tratamiento->fresh())]);
    }

    /** Prescribir y cambiar el curso de un tratamiento es acto médico. */
    private function onlyPhysicians(Request $request): void
    {
        abort_unless(
            $request->user()->role === UserRole::Medico,
            403,
            'Sólo el médico puede prescribir o modificar el curso de un tratamiento.',
        );
    }

    private function present(PatientTreatment $t): array
    {
        $estado = $t->state();
        $protocolo = $t->protocol();

        return [
            'id' => $t->id,
            'patient_id' => $t->patient_id,
            'patient_name' => $t->patient?->name,
            'prescribed_by' => $t->prescriber?->name,
            'protocol' => $protocolo->summary(),
            'state' => $estado->name(),
            'state_label' => $estado->label(),
            'is_final' => $estado->isFinal(),
            'allowed_actions' => $estado->allowedActions(),
            'current_phase' => $t->current_phase,
            'phase_count' => $t->phaseCount(),
            'phase_label' => $t->phase()?->label(),
            'started_at' => $t->started_at?->toIso8601String(),
            'suspended_at' => $t->suspended_at?->toIso8601String(),
            'suspension_reason' => $t->suspension_reason,
            'ended_at' => $t->ended_at?->toIso8601String(),
            'today' => $t->today(),
            'events' => $t->events->map(fn (PatientTreatmentEvent $e) => [
                'action' => $e->action,
                'from' => $e->from_state,
                'to' => $e->to_state,
                'phase' => $e->phase,
                'reason' => $e->reason,
                'actor' => $e->actor?->name,
                'at' => $e->created_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
