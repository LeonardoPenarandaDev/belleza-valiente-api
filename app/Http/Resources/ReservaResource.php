<?php

namespace App\Http\Resources;

use App\Enums\EstadoReserva;
use App\Models\Reserva;
use App\Services\ReservaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cita vista por la clienta o por la profesional.
 *
 * Privacidad (Ley 1581): la profesional ve el teléfono y la dirección de la
 * clienta solo desde que acepta la cita, y la clienta ve el teléfono de la
 * profesional solo con la cita aceptada o completada. El punto del mapa se
 * trata igual que la dirección. La ubicación de la profesional (`seguimiento`)
 * solo existe mientras la cita está aceptada y ella va en camino.
 *
 * @mixin Reserva
 */
class ReservaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $esClienta = $user->id === $this->cliente_id;
        $contactoVisible = in_array($this->estado, [EstadoReserva::Aceptada, EstadoReserva::Completada], true);

        return [
            'id' => $this->id,
            'estado' => $this->estado,
            'vencida' => $this->estado === EstadoReserva::Solicitada && $this->fecha_hora->isPast(),
            'fecha_hora' => $this->fecha_hora->toIso8601String(),
            'fecha_hora_fin' => $this->fechaHoraFin()->toIso8601String(),
            'duracion_minutos' => $this->duracion_minutos,
            'precio' => $this->precio,
            'direccion' => $this->when($esClienta || $contactoVisible, $this->direccion),
            'ubicacion' => $this->when(
                ($esClienta || $contactoVisible) && $this->latitud !== null,
                fn () => ['latitud' => $this->latitud, 'longitud' => $this->longitud],
            ),
            'seguimiento' => $this->when(
                $this->estado === EstadoReserva::Aceptada && $this->en_camino_at !== null,
                fn () => [
                    'en_camino_at' => $this->en_camino_at->toIso8601String(),
                    'latitud' => $this->profesional_latitud,
                    'longitud' => $this->profesional_longitud,
                    'actualizada_at' => $this->profesional_ubicacion_at?->toIso8601String(),
                ],
            ),
            'notas' => $this->notas,
            'motivo' => $this->motivo_rechazo,
            'cancelada_por' => $this->cancelada_por,
            // Pago registrado al completar. La comisión es de la plataforma y la ve solo la profesional.
            'metodo_pago' => $this->metodo_pago,
            'valor_pagado' => $this->valor_pagado,
            'comision' => $this->when(! $esClienta, $this->comision),
            'calificacion' => $this->calificacion ? [
                'estrellas' => $this->calificacion->estrellas,
                'comentario' => $this->calificacion->comentario,
            ] : null,
            'servicio' => [
                'id' => $this->servicio->id,
                'nombre' => $this->servicio->nombre,
            ],
            'zona' => new ZonaResource($this->zona),
            'profesional' => [
                'id' => $this->profesional->id,
                'nombre' => $this->profesional->user->name,
                'telefono' => $this->when($esClienta && $contactoVisible, $this->profesional->user->telefono),
            ],
            'cliente' => [
                'nombre' => $this->cliente->name,
                'telefono' => $this->when(! $esClienta && $contactoVisible, $this->cliente->telefono),
            ],
            'acciones' => app(ReservaService::class)->acciones($this->resource, $user),
            'creada_at' => $this->created_at->toIso8601String(),
        ];
    }
}
