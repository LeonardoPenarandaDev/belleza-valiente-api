<?php

namespace App\Http\Resources;

use App\Models\Profesional;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Profesional en la lista de resultados. Nunca incluye teléfono ni correo:
 * esos datos solo se ven con una cita aceptada.
 *
 * @mixin Profesional
 */
class ProfesionalResource extends JsonResource
{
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
        ];
    }
}
