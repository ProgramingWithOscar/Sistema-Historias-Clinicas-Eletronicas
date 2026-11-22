<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Reports\ClinicalReport;
use App\Support\Reports\CriticalReadingsReport;
use App\Support\Reports\RipsDiagnosisReport;
use App\Support\Reports\TreatmentAdherenceReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reportes institucionales (patrón Template Method).
 *
 * El controlador llama a `generate()` y no sabe nada más: ni qué consulta cada
 * reporte, ni si anonimiza, ni quién puede verlo. Todo eso lo fija la plantilla
 * o lo decide cada subclase en sus ganchos.
 */
class ReportController extends Controller
{
    /** @var list<class-string<ClinicalReport>> */
    private const REPORTS = [
        RipsDiagnosisReport::class,
        TreatmentAdherenceReport::class,
        CriticalReadingsReport::class,
    ];

    public function index(Request $request): JsonResponse
    {
        $rol = $request->user()->role;

        return response()->json(['data' => array_map(function (string $clase) use ($rol) {
            $reporte = new $clase;

            return [
                'key' => $reporte->key(),
                'title' => $reporte->title(),
                'description' => $reporte->description(),
                'available' => in_array($rol, $reporte->allowedRoles(), true),
            ];
        }, self::REPORTS)]);
    }

    public function show(Request $request, string $key): JsonResponse|Response
    {
        $filtros = $request->validate([
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
            'state' => ['sometimes', 'nullable', 'string', 'max:20'],
            'format' => ['sometimes', 'in:json,csv'],
        ]);

        $reporte = $this->find($key);
        $resultado = $reporte->generate($request->user(), array_filter(
            array_diff_key($filtros, ['format' => true]),
            fn ($v) => $v !== null && $v !== '',
        ));

        if (($filtros['format'] ?? 'json') === 'csv') {
            return response(ClinicalReport::toCsv($resultado), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$key}-".now()->format('Ymd').'.csv"',
            ]);
        }

        return response()->json(['data' => $resultado]);
    }

    private function find(string $key): ClinicalReport
    {
        foreach (self::REPORTS as $clase) {
            $reporte = new $clase;

            if ($reporte->key() === $key) {
                return $reporte;
            }
        }

        abort(404, "El reporte «{$key}» no existe.");
    }
}
