<?php

namespace App\Http\Resources;

use App\Models\Profesional;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Profesional en la lista de resultados. Nunca incluye teléfono ni correo:
 * esos datos solo se ven con una cita aceptada. Su ubicación base se muestra
 * redondeada (~1 km) y la distancia en km enteros, para no revelar dónde vive.
 *
 * @mixin Profesional
 */
class ProfesionalResource extends JsonResource
{
    /** Punto redondeado a 2 decimales (~1 km), que no permite ubicar la casa. */
    public static function aproximada(Profesional $profesional): array
    {
        return [
            'latitud' => round($profesional->latitud, 2),
            'longitud' => round($profesional->longitud, 2),
        ];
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
            'foto_principal' => $this->whenLoaded('fotos', fn () => $this->fotos->first()?->url()),
            // Precio del servicio buscado (solo cuando se filtra por servicio).
            'precio' => $this->when(isset($this->precio), fn () => (int) $this->precio),
            'zonas' => ZonaResource::collection($this->whenLoaded('zonas')),
            'ubicacion_aproximada' => $this->when($this->tieneUbicacion(), fn () => self::aproximada($this->resource)),
            // Solo al buscar por cercanía (ver ProfesionalController::index).
            'distancia_km' => $this->when(
                isset($this->distancia_km),
                fn () => max(1, (int) ceil((float) $this->distancia_km)),
            ),
        ];
    }
}
