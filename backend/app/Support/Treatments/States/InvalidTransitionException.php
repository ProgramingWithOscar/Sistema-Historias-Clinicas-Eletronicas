<?php

namespace App\Support\Treatments\States;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Se pidió una acción que el estado actual no admite: reanudar un tratamiento
 * que no está suspendido, avanzar uno que ya terminó…
 */
final class InvalidTransitionException extends DomainException
{
    public function __construct(
        public readonly string $action,
        public readonly TreatmentState $state,
    ) {
        $verbos = [
            'start' => 'iniciar',
            'advance' => 'avanzar de fase',
            'suspend' => 'suspender',
            'resume' => 'reanudar',
            'complete' => 'completar',
            'cancel' => 'cancelar',
        ];

        parent::__construct(sprintf(
            'No se puede %s un tratamiento %s.',
            $verbos[$action] ?? $action,
            mb_strtolower($state->label()),
        ));
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => ['state' => [$this->getMessage()]],
            'allowed_actions' => $this->state->allowedActions(),
        ], 409);
    }
}
