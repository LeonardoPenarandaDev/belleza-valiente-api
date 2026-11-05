<?php

namespace App\Http\Requests;

/** Validación de un punto del mapa: latitud y longitud van juntas. */
final class ReglasUbicacion
{
    public const MENSAJES = [
        'latitud.*' => 'La ubicación no es válida.',
        'longitud.*' => 'La ubicación no es válida.',
    ];

    /** @param  string  $presencia  'required', 'nullable' o 'sometimes' */
    public static function reglas(string $presencia = 'nullable'): array
    {
        $extra = $presencia === 'sometimes' ? ['nullable'] : [];

        return [
            'latitud' => [$presencia, ...$extra, 'numeric', 'between:-90,90', 'required_with:longitud'],
            'longitud' => [$presencia, ...$extra, 'numeric', 'between:-180,180', 'required_with:latitud'],
        ];
    }
}
