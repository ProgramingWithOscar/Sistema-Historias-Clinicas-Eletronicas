<?php

namespace App\Support\Orders;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OrderCannotBeUndoneException extends DomainException
{
    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => ['order' => [$this->getMessage()]],
        ], 409);
    }
}
