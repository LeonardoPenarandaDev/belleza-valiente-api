<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Cambio de estado no permitido (p. ej. aceptar una cita ya cancelada o que se
 * cruza con otra). Se responde 409 con un mensaje que la app muestra tal cual.
 */
class ReservaException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], Response::HTTP_CONFLICT);
    }
}
