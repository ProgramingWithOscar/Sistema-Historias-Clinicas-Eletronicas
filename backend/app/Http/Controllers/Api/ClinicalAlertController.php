<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClinicalAlert;
use App\Models\User;
use App\Support\Alerts\CareCoordinationMediator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bandeja de alertas del equipo asistencial (patrón Mediator).
 *
 * Cada rol ve sólo las alertas dirigidas a él. Atender una alerta pasa por el
 * notificador —un colega del mediador—, y es el mediador el que decide si con
 * eso el expediente del paciente deja de estar marcado.
 */
class ClinicalAlertController extends Controller
{
    public function __construct(
        private readonly CareCoordinationMediator $alerts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $rol = $request->user()->role;

        $alertas = ClinicalAlert::query()
            ->with(['patient:id,name,review_required_at', 'acknowledgedBy:id,name'])
            ->where('target_role', $rol)
            ->when($request->input('status', 'pending') === 'pending', fn ($q) => $q->pending())
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (ClinicalAlert $a) => $this->present($a));

        return response()->json([
            'data' => $alertas,
            'meta' => [
                'role' => $rol->value,
                'pending' => ClinicalAlert::query()->pending()->where('target_role', $rol)->count(),
                'flagged_patients' => User::query()->whereNotNull('review_required_at')->count(),
            ],
        ]);
    }

    public function acknowledge(Request $request, ClinicalAlert $alert): JsonResponse
    {
        $usuario = $request->user();

        // Una alerta para enfermería no la cierra el administrativo: debe
        // atenderla alguien del rol al que va dirigida.
        abort_if($alert->target_role !== $usuario->role, 403, 'Esta alerta va dirigida a otro rol del equipo.');
        abort_unless($alert->isPending(), 409, 'La alerta ya fue atendida.');

        $this->alerts->careTeam()->acknowledge($alert, $usuario);

        return response()->json(['data' => $this->present($alert->fresh(['patient', 'acknowledgedBy']))]);
    }

    private function present(ClinicalAlert $alert): array
    {
        return [
            'id' => $alert->id,
            'patient_id' => $alert->patient_id,
            'patient_name' => $alert->patient?->name,
            'record_flagged' => $alert->patient?->review_required_at !== null,
            'source' => $alert->source,
            'target_role' => $alert->target_role->value,
            'priority' => $alert->priority,
            'title' => $alert->title,
            'detail' => $alert->detail ?? [],
            'escalated' => (bool) ($alert->detail['escalated'] ?? false),
            'created_at' => $alert->created_at?->toIso8601String(),
            'acknowledged_at' => $alert->acknowledged_at?->toIso8601String(),
            'acknowledged_by' => $alert->acknowledgedBy?->name,
        ];
    }
}
