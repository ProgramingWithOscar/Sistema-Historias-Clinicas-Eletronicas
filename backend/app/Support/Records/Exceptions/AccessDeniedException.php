<?php

namespace App\Support\Records\Exceptions;

use App\Support\Records\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Se lanza cuando el proxy niega el acceso a una parte del expediente.
 *
 * Lleva el rol y la operación porque el mensaje al usuario debe decir **qué**
 * no puede ver y **por qué**, no un «no autorizado» seco: quien se topa con
 * esto suele ser personal asistencial haciendo su trabajo, no un intruso.
 */
final class AccessDeniedException extends RuntimeException
{
    public function __construct(
        public readonly UserRole $role,
        public readonly string $operation,
        string $message,
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'denied' => [
                'operation' => $this->operation,
                'role' => $this->role->value,
                'role_label' => $this->role->label(),
                'scope' => $this->role->scope(),
            ],
        ], 403);
    }
}
