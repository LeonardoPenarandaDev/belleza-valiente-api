<?php

namespace App\Http\Requests\Profesional;

use App\Http\Requests\ReglasUbicacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edición del perfil propio. Cada bloque es opcional; el que se envía reemplaza
 * al anterior (p. ej. "zonas" con la lista completa de zonas que atiende).
 */
class ActualizarPerfilRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'anios_experiencia' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
            // Ubicación base para la búsqueda por cercanía; null la borra.
            ...ReglasUbicacion::reglas('sometimes'),
            'zonas' => ['sometimes', 'array', 'min:1'],
            'zonas.*' => ['integer', 'distinct', Rule::exists('zonas', 'id')->where('activa', true)],
            'servicios' => ['sometimes', 'array', 'min:1'],
            'servicios.*.servicio_id' => ['required', 'integer', 'distinct', Rule::exists('servicios', 'id')->where('activo', true)],
            // Pesos colombianos, sin decimales.
            'servicios.*.precio' => ['required', 'integer', 'min:1000', 'max:5000000'],
            'servicios.*.activo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ReglasUbicacion::MENSAJES;
    }

    public function attributes(): array
    {
        return [
            'zonas.*' => 'zona',
            'servicios.*.servicio_id' => 'servicio',
            'servicios.*.precio' => 'precio',
            'servicios.*.activo' => 'activo',
        ];
    }
}
