<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit\AuditLogger;
use App\Support\Interactions\InteractionCheckerResolver;
use App\Support\Treatments\Iterators\StepKindIterator;
use App\Support\Treatments\TreatmentProtocolCatalog;
use App\Support\Treatments\Visitors\TreatmentReportResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Protocolos de tratamiento.
 *
 * El controlador no recorre el árbol ni distingue fases de pasos: le pregunta al
 * nodo raíz y el Composite resuelve la recursión. `durationDays()`,
 * `stepCount()` y `medications()` salen del árbol, no de campos digitados.
 */
class TreatmentProtocolController extends Controller
{
    public function __construct(
        private readonly TreatmentProtocolCatalog $catalog,
        private readonly InteractionCheckerResolver $interactions,
    ) {}

    /** Catálogo con indicadores ya agregados por el propio árbol. */
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->catalog->summaries()]);
    }

    /** El árbol completo del protocolo. */
    public function show(string $key): JsonResponse
    {
        return response()->json(['data' => $this->catalog->get($key)->toArray()]);
    }

    /**
     * Los pasos del protocolo, recorridos por el patrón Iterator.
     *
     * El controlador no sabe que hay fases dentro de fases ni en qué día cae
     * cada paso: pide un recorrido —todos, sólo un tipo, sólo un día— y lo
     * consume con `foreach`. Los filtros son opcionales y se combinan.
     */
    public function steps(Request $request, string $key): JsonResponse
    {
        $protocol = $this->catalog->get($key);

        $filtros = $request->validate([
            'kind' => ['sometimes', 'nullable', Rule::in(StepKindIterator::KINDS)],
            'day' => ['sometimes', 'nullable', 'integer', 'between:1,'.max(1, $protocol->durationDays())],
        ], [
            'kind.in' => 'El tipo de paso debe ser medication, procedure o education.',
            'day.between' => 'El día debe estar dentro del tratamiento (1 a :max).',
        ]);

        $kind = $filtros['kind'] ?? null;
        $day = isset($filtros['day']) ? (int) $filtros['day'] : null;

        $pasos = [];

        foreach ($protocol->steps($kind, $day) as $paso) {
            $pasos[] = $paso->toArray();
        }

        return response()->json([
            'data' => [
                'protocol' => $protocol->summary(),
                'filters' => ['kind' => $kind, 'day' => $day],
                'total' => count($pasos),
                'steps' => $pasos,
            ],
        ]);
    }

    /**
     * Reportes sobre el protocolo, calculados por el patrón Visitor.
     *
     * Costo, CarePlan FHIR y checklist de enfermería son tres operaciones
     * sobre el mismo árbol. Ninguna vive en las clases del árbol: cada una es
     * un visitante, y el nodo sólo le dice qué es (`accept`).
     */
    public function report(Request $request, string $key, string $report, TreatmentReportResolver $reports): JsonResponse
    {
        $protocol = $this->catalog->get($key);
        $visitor = $reports->for($report);

        return response()->json([
            'data' => $visitor->visit($protocol),
            'meta' => ['report' => $report, 'reports' => TreatmentReportResolver::catalog()],
        ]);
    }

    /**
     * Verificación de seguridad del protocolo COMPLETO.
     *
     * Aquí se juntan dos patrones: el Composite recolecta los principios activos
     * de todo el árbol —incluidos los que están en fases distintas— y el Adapter
     * los verifica contra la fuente de interacciones.
     *
     * Es un hallazgo que no se puede obtener paso a paso ni fase a fase: el
     * losartán de la fase 1 y la espironolactona de la fase 2 sólo son un riesgo
     * cuando se los mira juntos.
     */
    public function safetyCheck(Request $request, string $key): JsonResponse
    {
        $protocol = $this->catalog->get($key);
        $medicamentos = $protocol->medications();

        $report = count($medicamentos) >= 2
            ? $this->interactions->for($request->input('source'))->check($medicamentos)
            : null;

        AuditLogger::getInstance()->record(
            action: 'hce.protocol.safety_checked',
            actorId: $request->user()?->id,
            metadata: [
                'protocol' => $key,
                'medications' => $medicamentos,
                'steps' => $protocol->stepCount(),
                'duration_days' => $protocol->durationDays(),
                'warning' => $report?->mostSevere()?->severity->value,
            ],
            request: $request,
        );

        return response()->json([
            'data' => [
                'protocol' => $protocol->summary(),
                'interactions' => $report?->toArray(),
            ],
        ]);
    }
}
