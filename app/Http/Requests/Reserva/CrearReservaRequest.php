<?php

namespace App\Http\Requests\Reserva;

use App\Http\Requests\ReglasUbicacion;
use App\Models\Profesional;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Pedir una cita. Solo las clientas; precio y duración los pone el servidor. */
class CrearReservaRequest extends FormRequest
{
    public const DIAS_MAXIMOS = 60;

    private ?Profesional $profesional = null;

    public function authorize(): bool
    {
        return $this->user()->esCliente();
    }

    public function rules(): array
    {
        return [
            'profesional_id' => ['required', 'integer'],
            'servicio_id' => ['required', 'integer'],
            'zona_id' => ['required', 'integer'],
            'fecha_hora' => [
                'required',
                'date',
                'after:now',
                'before:'.now()->addDays(self::DIAS_MAXIMOS)->toIso8601String(),
            ],
            'direccion' => ['required', 'string', 'max:255'],
            // Punto que marca en el mapa. Opcional para no romper versiones viejas de la app.
            ...ReglasUbicacion::reglas(),
            'notas' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha_hora.after' => 'Elige una fecha y hora que no hayan pasado.',
            'fecha_hora.before' => 'Puedes pedir citas con máximo '.self::DIAS_MAXIMOS.' días de anticipación.',
            ...ReglasUbicacion::MENSAJES,
        ];
    }

    /** La profesional debe estar visible, ofrecer el servicio y atender la zona. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $profesional = Profesional::visibles()->find($this->integer('profesional_id'));
                if (! $profesional) {
                    $validator->errors()->add('profesional_id', 'Esta profesional ya no está disponible.');

                    return;
                }

                $ofrece = $profesional->servicios()
                    ->activos()
                    ->wherePivot('activo', true)
                    ->whereKey($this->integer('servicio_id'))
                    ->exists();
                if (! $ofrece) {
                    $validator->errors()->add('servicio_id', 'La profesional no ofrece este servicio.');
                }

                $atiende = $profesional->zonas()->activas()->whereKey($this->integer('zona_id'))->exists();
                if (! $atiende) {
                    $validator->errors()->add('zona_id', 'La profesional no atiende en esta zona.');
                }

                $this->profesional = $profesional;
            },
        ];
    }

    public function profesional(): Profesional
    {
        return $this->profesional;
    }

    protected function failedAuthorization(): never
    {
        abort(403, 'Solo las clientas pueden pedir citas.');
    }
}
