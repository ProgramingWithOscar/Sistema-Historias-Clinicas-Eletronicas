<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDeviceReadingRequest;
use App\Models\DeviceReading;
use App\Models\User;
use App\Models\VitalTrend;
use App\Support\Iot\DeviceReadingFactoryResolver;
use App\Support\Iot\Interpretation\InterpretationResolver;
use App\Support\Iot\Observers\ReadingFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceReadingController extends Controller
{
    public function __construct(
        private readonly DeviceReadingFactoryResolver $resolver,
        private readonly ReadingFeed $feed,
    ) {}

    /**
     * Ingesta de una lectura de dispositivo IoT.
     *
     * El controlador nunca hace `new GlucoseReading(...)` ni conoce los rangos
     * clínicos: pide el creador que corresponde al dispositivo y delega. Ése es
     * el beneficio del Factory Method — este método no cambia cuando se añade
     * un equipo nuevo.
     */
    public function store(StoreDeviceReadingRequest $request): JsonResponse
    {
        $factory = $this->resolver->for($request->string('device_type')->toString());

        $reading = $factory->ingest(
            payload: $request->array('payload'),
            patientId: $request->integer('patient_id') ?: $request->user()?->id,
            request: $request,
        );

        // OBSERVER: el controlador no avisa a nadie. La fábrica publicó la
        // lectura en el canal y aquí sólo se informa a quién le llegó.
        return response()->json([
            'data' => $this->present($reading),
            'meta' => ['notified' => $this->feed->lastNotified()],
        ], 201);
    }

    /**
     * Criterios de interpretación (patrón Strategy) y, si se indica paciente,
     * cuál se le aplica y por qué.
     */
    public function interpretations(Request $request, InterpretationResolver $resolver): JsonResponse
    {
        $paciente = $request->filled('patient_id') ? User::findOrFail($request->integer('patient_id')) : null;
        $elegida = $paciente ? $resolver->for($paciente) : null;

        return response()->json([
            'data' => InterpretationResolver::catalog(),
            'meta' => [
                'selected' => $elegida?->key(),
                'patient' => $paciente ? [
                    'id' => $paciente->id,
                    'age' => $paciente->age(),
                    'is_pregnant' => (bool) $paciente->is_pregnant,
                ] : null,
            ],
        ]);
    }

    /**
     * Marca o desmarca la gestación del paciente: es el dato que cambia la
     * estrategia. Sólo el médico lo registra.
     */
    public function updateProfile(Request $request, int $patient, InterpretationResolver $resolver): JsonResponse
    {
        abort_unless($request->user()->role?->value === 'medico', 403, 'Sólo el médico registra el estado de gestación.');

        $datos = $request->validate(['is_pregnant' => ['required', 'boolean']]);
        $paciente = User::findOrFail($patient);
        $paciente->update($datos);

        return response()->json(['data' => [
            'patient_id' => $paciente->id,
            'is_pregnant' => (bool) $paciente->is_pregnant,
            'interpretation' => $resolver->for($paciente)->key(),
        ]]);
    }

    /**
     * Tendencias de signos vitales, mantenidas por un observador del canal.
     */
    public function trends(Request $request): JsonResponse
    {
        $tendencias = VitalTrend::query()
            ->with('patient:id,name')
            ->when($request->filled('patient_id'), fn ($q) => $q->where('patient_id', $request->integer('patient_id')))
            ->latest('updated_at')
            ->limit(30)
            ->get()
            ->map(fn (VitalTrend $t) => [
                'patient_id' => $t->patient_id,
                'patient_name' => $t->patient?->name,
                'loinc_code' => $t->loinc_code,
                'display' => $t->display,
                'unit' => $t->unit,
                'direction' => $t->direction,
                'direction_label' => VitalTrend::LABELS[$t->direction] ?? $t->direction,
                'values' => $t->values,
                'updated_at' => $t->updated_at?->toIso8601String(),
            ]);

        return response()->json([
            'data' => $tendencias,
            'meta' => ['subscribers' => $this->feed->subscribers()],
        ]);
    }

    /** Últimas lecturas registradas, de más reciente a más antigua. */
    public function index(Request $request): JsonResponse
    {
        $readings = DeviceReading::query()
            ->when(
                $request->filled('device_type'),
                fn ($query) => $query->where('device_type', $request->string('device_type'))
            )
            ->latest('measured_at')
            ->limit(25)
            ->get()
            ->map(fn (DeviceReading $reading) => $this->present($reading));

        return response()->json(['data' => $readings]);
    }

    /** Dispositivos que el resolver sabe atender hoy. */
    public function devices(): JsonResponse
    {
        return response()->json(['data' => DeviceReadingFactoryResolver::supportedDevices()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(DeviceReading $reading): array
    {
        return [
            'id' => $reading->id,
            'device_type' => $reading->device_type,
            'loinc_code' => $reading->loinc_code,
            'display' => $reading->display,
            'value' => $reading->value,
            'unit' => $reading->unit,
            'severity' => $reading->severity->value,
            'severity_label' => $reading->severity->label(),
            'requires_attention' => $reading->severity->requiresAttention(),
            'interpretation' => $reading->interpretation,
            'interpretation_label' => (new InterpretationResolver)->byKey($reading->interpretation ?? 'adult')->label(),
            'components' => $reading->components,
            'patient_id' => $reading->patient_id,
            'measured_at' => $reading->measured_at?->toIso8601String(),
        ];
    }
}
