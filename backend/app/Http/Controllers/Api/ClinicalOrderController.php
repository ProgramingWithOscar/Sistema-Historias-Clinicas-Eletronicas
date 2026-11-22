<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClinicalOrder;
use App\Models\User;
use App\Support\Orders\ClinicalOrderBook;
use App\Support\Orders\CommandRegistry;
use App\Support\Records\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Órdenes clínicas (patrón Command).
 *
 * El controlador es el CLIENTE del patrón: arma el comando con los datos de la
 * petición y se lo entrega al invocador. No ejecuta nada ni sabe qué hace cada
 * tipo de orden.
 */
class ClinicalOrderController extends Controller
{
    public function __construct(
        private readonly ClinicalOrderBook $book,
        private readonly CommandRegistry $registry,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $ordenes = ClinicalOrder::query()
            ->with(['patient:id,name', 'orderer:id,name', 'undoer:id,name'])
            ->when($request->filled('patient_id'), fn ($q) => $q->where('patient_id', $request->integer('patient_id')))
            ->latest()
            ->limit(40)
            ->get()
            ->map(fn (ClinicalOrder $o) => $this->present($o));

        return response()->json([
            'data' => $ordenes,
            'meta' => ['types' => $this->registry->catalog(), 'undo_window_hours' => ClinicalOrderBook::UNDO_WINDOW_HOURS],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->onlyPhysicians($request);

        $datos = $request->validate([
            'type' => ['required', 'string', Rule::in($this->registry->types())],
            'patient_id' => ['required', 'integer', 'exists:users,id'],
            'execute_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'payload' => ['present', 'array'],
        ]);

        // Cada comando declara sus propios parámetros.
        $payload = validator($datos['payload'], $this->registry->classFor($datos['type'])::rules())->validate();

        $orden = $this->book->submit(
            type: $datos['type'],
            patient: User::findOrFail($datos['patient_id']),
            orderer: $request->user(),
            payload: $payload,
            executeAt: isset($datos['execute_at']) ? Carbon::parse($datos['execute_at']) : null,
        );

        return response()->json(['data' => $this->present($orden->fresh())], 201);
    }

    public function undo(Request $request, ClinicalOrder $order): JsonResponse
    {
        $this->onlyPhysicians($request);

        $datos = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:250']]);

        $this->book->undo($order, $request->user(), $datos['reason']);

        return response()->json(['data' => $this->present($order->fresh())]);
    }

    private function onlyPhysicians(Request $request): void
    {
        abort_unless($request->user()->role === UserRole::Medico, 403, 'Sólo el médico da o anula órdenes.');
    }

    private function present(ClinicalOrder $o): array
    {
        return [
            'id' => $o->id,
            'type' => $o->type,
            'description' => $this->book->describe($o),
            'patient_id' => $o->patient_id,
            'patient_name' => $o->patient?->name,
            'ordered_by' => $o->orderer?->name,
            'status' => $o->status,
            'execute_at' => $o->execute_at?->toIso8601String(),
            'executed_at' => $o->executed_at?->toIso8601String(),
            'created_at' => $o->created_at?->toIso8601String(),
            'can_undo' => $this->book->canUndo($o),
            'undone_at' => $o->undone_at?->toIso8601String(),
            'undone_by' => $o->undoer?->name,
            'undo_reason' => $o->undo_reason,
            'error' => $o->error,
            'result' => $o->result,
        ];
    }
}
