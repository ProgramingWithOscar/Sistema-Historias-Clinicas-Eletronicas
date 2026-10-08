<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClinicalCareRequest;
use App\Models\User;
use App\Support\Care\ClinicalCareFacade;
use Illuminate\Http\JsonResponse;

/**
 * Atención clínica completa en una sola petición.
 *
 * Compárese con `ClinicalEncounterController`, que importa cinco subsistemas y
 * los coordina a mano: aquí sólo hay la fachada. El controlador no sabe que
 * existen plantillas, protocolos, verificadores ni exportadores — pide una
 * atención y devuelve el resultado.
 */
class ClinicalCareController extends Controller
{
    public function __construct(
        private readonly ClinicalCareFacade $care,
    ) {}

    public function store(StoreClinicalCareRequest $request): JsonResponse
    {
        $result = $this->care->attend(
            patient: $request->filled('patient_id')
                ? User::findOrFail($request->integer('patient_id'))
                : $request->user(),
            professional: $request->user(),
            data: $request->validated(),
            template: $request->input('template'),
            protocol: $request->input('protocol'),
            exportAs: $request->input('export_as'),
            seals: $request->array('seals'),
            request: $request,
        );

        return response()->json(['data' => $result->toArray()], 201);
    }
}
