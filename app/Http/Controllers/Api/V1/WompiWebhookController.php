<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\BilleteraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Wompi avisa aquí cuando cambia una transacción. Se configura en el panel de
 * Wompi como URL de eventos: https://<api>/api/v1/webhooks/wompi
 */
class WompiWebhookController extends Controller
{
    public function __invoke(Request $request, BilleteraService $billetera): JsonResponse
    {
        if (! $billetera->procesarEventoWompi($request->all())) {
            return response()->json(['message' => 'Firma inválida.'], Response::HTTP_UNAUTHORIZED);
        }

        return response()->json(['ok' => true]);
    }
}
