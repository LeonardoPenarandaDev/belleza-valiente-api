<?php

namespace App\Http\Requests\Pedido;

use App\Http\Requests\ReglasUbicacion;
use App\Http\Requests\Reserva\CrearReservaRequest;
use App\Models\Servicio;
use App\Models\Zona;
use App\Services\PedidoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Publicar un pedido abierto (plan, sección 5). Solo las clientas. */
class CrearPedidoRequest extends FormRequest
{
    /** Tiempo mínimo antes del servicio, para que alguna profesional alcance a responder y llegar. */
    public const MINUTOS_MINIMOS = 45;

    public function authorize(): bool
    {
        return $this->user()->esCliente();
    }

    public function rules(): array
    {
        return [
            'servicio_id' => ['required', 'integer'],
            'zona_id' => ['required', 'integer'],
            'fecha_hora' => [
                'required',
                'date',
                'after:'.now()->addMinutes(self::MINUTOS_MINIMOS)->toIso8601String(),
                'before:'.now()->addDays(CrearReservaRequest::DIAS_MAXIMOS)->toIso8601String(),
            ],
            'precio_ofrecido' => ['required', 'integer', 'min:1', 'max:'.PedidoService::PRECIO_MAXIMO],
            'direccion' => ['required', 'string', 'max:255'],
            ...ReglasUbicacion::reglas('required'),
            'notas' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha_hora.after' => 'Elige una hora con al menos '.self::MINUTOS_MINIMOS.' minutos de anticipación.',
            'fecha_hora.before' => 'Puedes pedir con máximo '.CrearReservaRequest::DIAS_MAXIMOS.' días de anticipación.',
            'precio_ofrecido.*' => 'Escribe cuánto ofreces, en pesos y sin puntos.',
            'latitud.required' => 'Marca en el mapa dónde es el servicio.',
            'longitud.required' => 'Marca en el mapa dónde es el servicio.',
            ...ReglasUbicacion::MENSAJES,
        ];
    }

    /** El servicio y la zona deben estar activos; el precio, ser al menos el precio base. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $servicio = Servicio::activos()->find($this->integer('servicio_id'));
                if (! $servicio) {
                    $validator->errors()->add('servicio_id', 'Este servicio ya no está disponible.');

                    return;
                }

                if (! Zona::activas()->whereKey($this->integer('zona_id'))->exists()) {
                    $validator->errors()->add('zona_id', 'Elige una zona de la lista.');
                }

                if ($this->integer('precio_ofrecido') < $servicio->precio_referencia) {
                    $validator->errors()->add(
                        'precio_ofrecido',
                        'El precio mínimo de este servicio es $'.number_format($servicio->precio_referencia, 0, ',', '.').'.',
                    );
                }
            },
        ];
    }

    protected function failedAuthorization(): never
    {
        abort(403, 'Solo las clientas pueden publicar pedidos.');
    }
}
