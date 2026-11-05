<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MetodoPago;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReglasUbicacion;
use App\Http\Requests\Reserva\CrearReservaRequest;
use App\Http\Resources\ReservaResource;
use App\Models\Reserva;
use App\Services\ReservaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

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
            ->with(['servicio', 'zona', 'profesional.user', 'cliente', 'calificacion'])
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

    /** La profesional avisa que va en camino; puede enviar de una vez su ubicación. */
    public function enCamino(Request $request, Reserva $reserva): ReservaResource
    {
        $datos = $request->validate(ReglasUbicacion::reglas(), ReglasUbicacion::MENSAJES);

        return $this->respuesta($this->reservas->enCamino(
            $reserva,
            $request->user(),
            isset($datos['latitud']) ? (float) $datos['latitud'] : null,
            isset($datos['longitud']) ? (float) $datos['longitud'] : null,
        ));
    }

    /** La profesional en camino envía su ubicación (la app lo hace cada pocos segundos). */
    public function ubicacion(Request $request, Reserva $reserva): ReservaResource
    {
        $datos = $request->validate(ReglasUbicacion::reglas('required'), ReglasUbicacion::MENSAJES);

        return $this->respuesta($this->reservas->actualizarUbicacion(
            $reserva,
            $request->user(),
            (float) $datos['latitud'],
            (float) $datos['longitud'],
        ));
    }

    public function completar(Request $request, Reserva $reserva): ReservaResource
    {
        $datos = $request->validate([
            'metodo_pago' => ['required', Rule::enum(MetodoPago::class)],
            'valor_pagado' => ['required', 'integer', 'min:1', 'max:10000000'],
        ], [
            'metodo_pago.*' => 'Elige cómo te pagaron.',
            'valor_pagado.*' => 'Escribe el valor que te pagaron, en pesos y sin puntos.',
        ]);

        return $this->respuesta($this->reservas->completar(
            $reserva,
            $request->user(),
            MetodoPago::from($datos['metodo_pago']),
            (int) $datos['valor_pagado'],
        ));
    }

    public function calificar(Request $request, Reserva $reserva): ReservaResource
    {
        $datos = $request->validate([
            'estrellas' => ['required', 'integer', 'between:1,5'],
            'comentario' => ['nullable', 'string', 'max:500'],
        ], [
            'estrellas.*' => 'Elige de 1 a 5 estrellas.',
        ]);

        return $this->respuesta($this->reservas->calificar(
            $reserva,
            $request->user(),
            (int) $datos['estrellas'],
            $datos['comentario'] ?? null,
        ));
    }

    private function respuesta(Reserva $reserva): ReservaResource
    {
        return new ReservaResource($reserva->load(['servicio', 'zona', 'profesional.user', 'cliente', 'calificacion']));
    }
}
