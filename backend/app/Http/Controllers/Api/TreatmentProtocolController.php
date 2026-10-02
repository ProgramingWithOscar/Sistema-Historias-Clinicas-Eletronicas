<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit\AuditLogger;
use App\Support\Interactions\InteractionCheckerResolver;
use App\Support\Treatments\TreatmentProtocolCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
