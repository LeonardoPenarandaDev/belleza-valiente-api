<?php

namespace App\Http\Resources;

use App\Models\Profesional;
use App\Models\Servicio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Perfil completo de una profesional. El perfil público (para clientas) y el
 * propio (mi-perfil-profesional) comparten forma; el propio añade los datos
 * que solo le interesan a ella (verificada, activa y servicios pausados).
 *
 * @mixin Profesional
 */
class PerfilProfesionalResource extends JsonResource
{
    private bool $propio = false;

    public function propio(): static
    {
        $this->propio = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->user->name,
            'bio' => $this->bio,
            'anios_experiencia' => $this->anios_experiencia,
            'calificacion_promedio' => (float) $this->calificacion_promedio,
            'total_calificaciones' => $this->total_calificaciones,
            $this->mergeWhen($this->propio, fn () => [
                'verificada' => $this->verificada,
                'activa' => $this->activa,
                // Exacta: solo la ve ella para poder corregirla.
                'ubicacion' => $this->tieneUbicacion()
                    ? ['latitud' => $this->latitud, 'longitud' => $this->longitud]
                    : null,
            ]),
            'ubicacion_aproximada' => $this->when(
                ! $this->propio && $this->tieneUbicacion(),
                fn () => ProfesionalResource::aproximada($this->resource),
            ),
            'zonas' => ZonaResource::collection($this->zonas),
            'servicios' => $this->servicios->map(fn (Servicio $s) => [
                'servicio_id' => $s->id,
                'categoria_id' => $s->categoria_id,
                'nombre' => $s->nombre,
                'duracion_minutos' => $s->duracion_minutos,
                'precio' => $s->pivot->precio,
                ...($this->propio ? ['activo' => (bool) $s->pivot->activo] : []),
            ])->values(),
            'fotos' => FotoPortafolioResource::collection($this->fotos),
            'calificaciones' => $this->whenLoaded('calificaciones', fn () => $this->calificaciones->map(fn ($c) => [
                'estrellas' => $c->estrellas,
                'comentario' => $c->comentario,
                'fecha' => $c->created_at->toIso8601String(),
            ])->values()),
        ];
    }
}
