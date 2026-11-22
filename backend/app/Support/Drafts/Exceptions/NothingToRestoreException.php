<?php

namespace App\Support\Drafts\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * No hay versión a la que volver: se pidió deshacer en la primera versión, o
 * rehacer sin nada deshecho.
 */
final class NothingToRestoreException extends DomainException
{
    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => ['history' => [$this->getMessage()]],
        ], 422);
    }
}
