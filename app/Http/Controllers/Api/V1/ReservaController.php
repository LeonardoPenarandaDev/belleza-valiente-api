<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reserva\CrearReservaRequest;
use App\Http\Resources\ReservaResource;
use App\Models\Reserva;
use App\Services\ReservaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ReservaController extends Controller
{
    /** Cuántas citas devuelve la lista; suficiente para el piloto. */
    public const LIMITE = 200;

    public function __construct(private ReservaService $reservas) {}

    /** Mis citas: la clienta ve las que pidió; la profesional, las que le pidieron. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = match (true) {
            $user->esCliente() => Reserva::where('cliente_id', $user->id),
            $user->esProfesional() && $user->profesional !== null => Reserva::where('profesional_id', $user->profesional->id),
            default => abort(Response::HTTP_FORBIDDEN, 'Esta sección es para clientas y profesionales.'),
        };

        $reservas = $query
            ->with(['servicio', 'zona', 'profesional.user', 'cliente'])
            ->orderByDesc('fecha_hora')
            ->limit(self::LIMITE)
            ->get();

        return ReservaResource::collection($reservas);
    }

    public function store(CrearReservaRequest $request): JsonResponse
    {
        $reserva = $this->reservas->crear($request->user(), $request->profesional(), $request->validated());

        return $this->respuesta($reserva)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Reserva $reserva): ReservaResource
    {
        Gate::authorize('view', $reserva);

        return $this->respuesta($reserva);
    }

    public function aceptar(Request $request, Reserva $reserva): ReservaResource
    {
        return $this->respuesta($this->reservas->aceptar($reserva, $request->user()));
    }

    public function rechazar(Request $request, Reserva $reserva): ReservaResource
    {
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:255']]);

        return $this->respuesta($this->reservas->rechazar($reserva, $request->user(), $datos['motivo'] ?? null));
    }

    public function cancelar(Request $request, Reserva $reserva): ReservaResource
    {
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:255']]);

        return $this->respuesta($this->reservas->cancelar($reserva, $request->user(), $datos['motivo'] ?? null));
    }

    private function respuesta(Reserva $reserva): ReservaResource
    {
        return new ReservaResource($reserva->load(['servicio', 'zona', 'profesional.user', 'cliente']));
    }
}
