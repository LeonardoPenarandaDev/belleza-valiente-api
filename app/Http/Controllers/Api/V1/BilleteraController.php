<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Movimiento;
use App\Models\Profesional;
use App\Models\Recarga;
use App\Services\BilleteraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Saldo prepagado de la profesional y sus recargas (plan, sección 6). */
class BilleteraController extends Controller
{
    /** Cuántos movimientos devuelve. */
    public const LIMITE = 50;

    public function __construct(private BilleteraService $billetera) {}

    public function show(Request $request): JsonResponse
    {
        $profesional = $this->profesional($request);
        $separado = $this->billetera->separado($profesional);

        $movimientos = $profesional->movimientos()->limit(self::LIMITE)->get()
            ->map(fn (Movimiento $m) => [
                'id' => $m->id,
                'tipo' => $m->tipo->value,
                'monto' => $m->monto,
                'saldo_despues' => $m->saldo_despues,
                'descripcion' => $m->descripcion,
                'fecha' => $m->created_at->toIso8601String(),
            ]);

        return response()->json(['data' => [
            'saldo' => $profesional->saldo,
            'separado' => $separado,
            'disponible' => $profesional->saldo - $separado,
            'comision_porcentaje' => (float) config('belleza.comision_porcentaje'),
            'recarga_minima' => config('belleza.recarga_minima'),
            'recarga_maxima' => config('belleza.recarga_maxima'),
            'montos_recarga' => config('belleza.montos_recarga'),
            'recargas_en_linea' => BilleteraService::pagosEnLineaDisponibles(),
            'movimientos' => $movimientos,
        ]]);
    }

    /** Crea la recarga pendiente y devuelve el enlace de pago de Wompi. */
    public function recargar(Request $request): JsonResponse
    {
        $profesional = $this->profesional($request);

        $datos = $request->validate([
            'monto' => [
                'required', 'integer',
                'min:'.config('belleza.recarga_minima'),
                'max:'.config('belleza.recarga_maxima'),
            ],
        ], [
            'monto.min' => 'La recarga mínima es '.BilleteraService::pesos(config('belleza.recarga_minima')).'.',
            'monto.max' => 'La recarga máxima es '.BilleteraService::pesos(config('belleza.recarga_maxima')).'.',
        ]);

        $recarga = $this->billetera->crearRecarga($profesional, (int) $datos['monto']);

        return response()->json(['data' => [
            ...$this->recargaJson($recarga),
            'url_pago' => $this->billetera->urlPago($recarga),
        ]], Response::HTTP_CREATED);
    }

    /** La app consulta aquí si Wompi ya aprobó la recarga. */
    public function recarga(Request $request, Recarga $recarga): JsonResponse
    {
        abort_unless($recarga->profesional_id === $this->profesional($request)->id, Response::HTTP_NOT_FOUND);

        return response()->json(['data' => $this->recargaJson($recarga)]);
    }

    private function profesional(Request $request): Profesional
    {
        $user = $request->user();
        abort_unless($user->esProfesional() && $user->profesional !== null, Response::HTTP_FORBIDDEN, 'El saldo es solo para profesionales.');

        // Siempre de la base: el saldo cambia en otras peticiones.
        return Profesional::where('user_id', $user->id)->firstOrFail();
    }

    private function recargaJson(Recarga $recarga): array
    {
        return [
            'id' => $recarga->id,
            'referencia' => $recarga->referencia,
            'monto' => $recarga->monto,
            'estado' => $recarga->estado->value,
        ];
    }
}
