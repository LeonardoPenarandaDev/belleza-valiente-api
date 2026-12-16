<?php

namespace App\Http\Resources;

use App\Models\Oferta;
use App\Models\Pedido;
use App\Models\Profesional;
use App\Services\ReservaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pedido abierto visto por la clienta (con sus ofertas) o por una profesional.
 *
 * Privacidad: la profesional no ve la dirección, el punto exacto ni el teléfono
 * de la clienta, solo su primer nombre y la distancia en km enteros. Los ve en
 * la reserva si la eligen. La clienta ve de cada profesional lo mismo que en la
 * lista pública (sin teléfono).
 *
 * @mixin Pedido
 */
class PedidoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $esClienta = $user->id === $this->cliente_id;
        $profesional = $esClienta ? null : $user->profesional;

        return [
            'id' => $this->id,
            'estado' => $this->estadoVisible(),
            'fecha_hora' => $this->fecha_hora->toIso8601String(),
            'duracion_minutos' => $this->duracion_minutos,
            'precio_base' => $this->precio_base,
            'precio_ofrecido' => $this->precio_ofrecido,
            'expira_at' => $this->expira_at->toIso8601String(),
            'notas' => $this->notas,
            'servicio' => [
                'id' => $this->servicio->id,
                'nombre' => $this->servicio->nombre,
            ],
            'zona' => new ZonaResource($this->zona),
            'creado_at' => $this->created_at->toIso8601String(),

            // Solo la clienta.
            'direccion' => $this->when($esClienta, $this->direccion),
            'ubicacion' => $this->when(
                $esClienta && $this->tieneUbicacion(),
                fn () => ['latitud' => $this->latitud, 'longitud' => $this->longitud],
            ),
            'reserva_id' => $this->when($esClienta, $this->reserva_id),
            'ofertas' => $this->when($esClienta, fn () => $this->ofertas
                ->sortBy([['precio', 'asc'], ['created_at', 'asc']])
                ->values()
                ->map(fn (Oferta $o) => $this->oferta($o))),

            // Solo la profesional.
            'cliente' => $this->when(! $esClienta, fn () => [
                'nombre' => str($this->cliente->name)->before(' ')->toString(),
            ]),
            'distancia_km' => $this->when(
                ! $esClienta && $profesional !== null,
                fn () => self::distanciaKm($this->resource, $profesional),
            ),
            // Lo que se le separaría del saldo si la eligen al precio ofrecido (plan, sección 6).
            'comision' => $this->when(! $esClienta, fn () => ReservaService::comision($this->precio_ofrecido)),
            'mi_oferta' => $this->when(! $esClienta && $profesional !== null, function () use ($profesional) {
                $oferta = $this->ofertas->firstWhere('profesional_id', $profesional->id);

                return $oferta ? [
                    'id' => $oferta->id,
                    'precio' => $oferta->precio,
                    'estado' => $oferta->estado,
                ] : null;
            }),
        ];
    }

    private function oferta(Oferta $oferta): array
    {
        $p = $oferta->profesional;

        return [
            'id' => $oferta->id,
            'precio' => $oferta->precio,
            'estado' => $oferta->estado,
            'contraoferta' => $oferta->precio > $this->precio_ofrecido,
            'creada_at' => $oferta->created_at->toIso8601String(),
            'profesional' => [
                'id' => $p->id,
                'nombre' => $p->user->name,
                'foto' => $p->fotos->first()?->url(),
                'anios_experiencia' => $p->anios_experiencia,
                'calificacion_promedio' => (float) $p->calificacion_promedio,
                'total_calificaciones' => $p->total_calificaciones,
                'distancia_km' => self::distanciaKm($this->resource, $p),
            ],
        ];
    }

    /** Km enteros (mínimo 1) entre el punto del pedido y la ubicación base; null si falta alguno. */
    public static function distanciaKm(Pedido $pedido, Profesional $profesional): ?int
    {
        if (! $pedido->tieneUbicacion() || ! $profesional->tieneUbicacion()) {
            return null;
        }

        $radio = 6371;
        $dLat = deg2rad($profesional->latitud - $pedido->latitud);
        $dLon = deg2rad($profesional->longitud - $pedido->longitud);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($pedido->latitud)) * cos(deg2rad($profesional->latitud)) * sin($dLon / 2) ** 2;

        return max(1, (int) ceil(2 * $radio * asin(min(1, sqrt($a)))));
    }
}
