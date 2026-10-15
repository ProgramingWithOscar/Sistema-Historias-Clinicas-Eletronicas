<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClinicalEncounter;
use App\Support\Vocabulary\Cie10Catalog;
use App\Support\Vocabulary\ConceptFactory;
use App\Support\Vocabulary\LoincCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Consulta de los vocabularios clínicos controlados.
 *
 * Alimenta el autocompletado del formulario, que es lo que hace que el médico
 * deje de escribir descripciones a mano y empiece a elegir del catálogo
 * oficial.
 */
class VocabularyController extends Controller
{
    /** Diagnósticos CIE-10 que coincidan con el término buscado. */
    public function cie10(Request $request): JsonResponse
    {
        return response()->json([
            'data' => (new Cie10Catalog)->search($request->string('q')->toString()),
        ]);
    }

    /** Observables LOINC que coincidan con el término buscado. */
    public function loinc(Request $request): JsonResponse
    {
        return response()->json([
            'data' => (new LoincCatalog)->search($request->string('q')->toString()),
        ]);
    }

    /**
     * Mide el reparto real entre referencias y objetos compartidos.
     *
     * Resuelve contra el catálogo todos los diagnósticos guardados y compara
     * cuántas referencias hay con cuántos objetos las sostienen.
     *
     * Importante: en PHP cada petición es un proceso nuevo, así que el pool
     * vive lo que dura la petición. El ahorro es dentro de ella —y ahí sí
     * importa: exportar la historia completa de un paciente crónico resuelve
     * cientos de diagnósticos—. Por eso la medición se hace aquí dentro y no
     * leyendo un contador global que siempre saldría en cero.
     */
    public function stats(): JsonResponse
    {
        ConceptFactory::flushPool();

        $catalogo = new Cie10Catalog;
        $referencias = 0;

        foreach (ClinicalEncounter::all() as $atencion) {
            foreach ($atencion->diagnoses ?? [] as $diagnostico) {
                $catalogo->get($diagnostico['code']);
                $referencias++;
            }
        }

        $compartidos = ConceptFactory::pooled();

        return response()->json([
            'data' => [
                'references' => $referencias,
                'pooled_concepts' => $compartidos,
                'objects_saved' => max(0, $referencias - $compartidos),
                'by_catalog' => ConceptFactory::poolBreakdown(),
                'note' => 'El pool vive lo que dura la petición: PHP no comparte memoria entre peticiones.',
            ],
        ]);
    }
}
