<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Records\ProtectedClinicalRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Consulta de la historia clínica de un paciente.
 *
 * El controlador **nunca** construye un `RealClinicalRecord`: siempre entrega
 * el proxy. Ése es el punto del patrón — no hay una puerta trasera por la que
 * pedir el expediente sin pasar por el control de acceso.
 *
 * Tampoco comprueba permisos aquí: si lo hiciera, la misma regla viviría en dos
 * sitios y acabarían discrepando. El proxy decide y el controlador deja pasar
 * la excepción, que se presenta como 403.
 */
class ClinicalRecordController extends Controller
{
    /**
     * Pacientes a los que se les puede abrir expediente.
     *
     * Devuelve sólo identificación: decidir a quién atender es anterior a ver
     * su historia, y para eso no hace falta ningún dato clínico.
     */
    public function patients(): JsonResponse
    {
        return response()->json([
            'data' => User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'document_type', 'document_number', 'review_required_at'])
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'document' => $u->document_number
                        ? "{$u->document_type} {$u->document_number}"
                        : null,
                    // La marca la pone y la quita el mediador de alertas. Aquí
                    // sólo viaja el sí/no: el motivo es dato clínico y esta
                    // lista la ve también el rol administrativo.
                    'review_required' => $u->review_required_at !== null,
                ]),
        ]);
    }

    public function show(Request $request, int $patient): JsonResponse
    {
        $record = $this->recordFor($request, $patient);
        $permisos = $record->permissions();

        // Se piden sólo las partes que el rol puede ver: ofrecer lo que se va
        // a negar sería generar un acceso denegado por cada visita.
        $datos = [
            'permissions' => $permisos,
            'patient' => $record->patient(),
            'summary' => $record->summary(),
        ];

        if ($permisos['can']['vitals']) {
            $datos['vitals'] = $record->vitals();
        }

        if ($permisos['can']['encounters']) {
            $datos['encounters'] = $record->encounters();
        }

        return response()->json(['data' => $datos]);
    }

    /** Acceso directo a las notas: aquí sí puede saltar el 403. */
    public function encounters(Request $request, int $patient): JsonResponse
    {
        return response()->json([
            'data' => $this->recordFor($request, $patient)->encounters(),
        ]);
    }

    /** Exportación a través del proxy: sólo el profesional tratante. */
    public function export(Request $request, int $patient): JsonResponse
    {
        $request->validate([
            'standard' => ['required', 'string'],
            'seals' => ['sometimes', 'array'],
        ]);

        return response()->json([
            'data' => $this->recordFor($request, $patient)->export(
                $request->string('standard')->toString(),
                $request->array('seals'),
            ),
        ]);
    }

    private function recordFor(Request $request, int $patient): ProtectedClinicalRecord
    {
        return new ProtectedClinicalRecord(
            patient: User::findOrFail($patient),
            requester: $request->user(),
            request: $request,
        );
    }
}
