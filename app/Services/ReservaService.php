<?php

namespace App\Services;

use App\Enums\EstadoReserva;
use App\Enums\MetodoPago;
use App\Exceptions\ReservaException;
use App\Models\Calificacion;
use App\Models\Profesional;
use App\Models\Reserva;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Todos los cambios de estado de las citas pasan por aquí (plan, sección 1.5).
 *
 * | Acción    | Quién       | Desde                                  |
 * |-----------|-------------|----------------------------------------|
 * | aceptar   | profesional | solicitada, con fecha futura y sin cruce |
 * | rechazar  | profesional | solicitada                             |
 * | cancelar  | clienta     | solicitada o aceptada                  |
 * | cancelar  | profesional | aceptada, con motivo obligatorio       |
 * | completar | profesional | aceptada, ya empezada, con método y valor de pago |
 * | calificar | clienta     | completada, una sola vez               |
 */
class ReservaService
{
    public const CANCELADA_POR_CLIENTE = 'cliente';

    public const CANCELADA_POR_PROFESIONAL = 'profesional';

    /**
     * Crea la cita en estado solicitada. Precio y duración se copian del servidor;
     * la app nunca los envía. Los datos ya vienen validados (CrearReservaRequest).
     */
    public function crear(User $clienta, Profesional $profesional, array $datos): Reserva
    {
        $servicio = $profesional->servicios()->findOrFail($datos['servicio_id']);

        return Reserva::create([
            'cliente_id' => $clienta->id,
            'profesional_id' => $profesional->id,
            'servicio_id' => $servicio->id,
            'zona_id' => $datos['zona_id'],
            'fecha_hora' => $datos['fecha_hora'],
            'duracion_minutos' => $servicio->duracion_minutos,
            'precio' => $servicio->pivot->precio,
            'direccion' => $datos['direccion'],
            'notas' => $datos['notas'] ?? null,
        ]);
    }

    public function aceptar(Reserva $reserva, User $user): Reserva
    {
        $this->exigirProfesional($reserva, $user);

        return DB::transaction(function () use ($reserva) {
            // Bloquear a la profesional serializa las aceptaciones de sus citas:
            // dos aceptaciones simultáneas no pueden saltarse el control de cruces.
            Profesional::whereKey($reserva->profesional_id)->lockForUpdate()->first();
            $reserva = Reserva::whereKey($reserva->id)->lockForUpdate()->firstOrFail();

            $this->exigirEstado($reserva, [EstadoReserva::Solicitada], 'Solo se pueden aceptar citas solicitadas.');

            if ($reserva->fecha_hora->isPast()) {
                throw new ReservaException('La fecha de esta cita ya pasó. Recházala o pídele a la clienta una nueva.');
            }

            if ($this->seCruza($reserva)) {
                throw new ReservaException('Esta cita se cruza con otra que ya aceptaste.');
            }

            $reserva->forceFill([
                'estado' => EstadoReserva::Aceptada,
                'aceptada_at' => now(),
            ])->save();

            return $reserva;
        });
    }

    public function rechazar(Reserva $reserva, User $user, ?string $motivo): Reserva
    {
        $this->exigirProfesional($reserva, $user);

        return $this->cambiar($reserva, [EstadoReserva::Solicitada], 'Solo se pueden rechazar citas solicitadas.', [
            'estado' => EstadoReserva::Rechazada,
            'motivo_rechazo' => $motivo,
        ]);
    }

    public function cancelar(Reserva $reserva, User $user, ?string $motivo): Reserva
    {
        if ($user->id === $reserva->cliente_id) {
            return $this->cambiar(
                $reserva,
                [EstadoReserva::Solicitada, EstadoReserva::Aceptada],
                'Esta cita ya no se puede cancelar.',
                $this->datosCancelacion(self::CANCELADA_POR_CLIENTE, $motivo),
            );
        }

        $this->exigirProfesional($reserva, $user);

        if (blank($motivo)) {
            throw new ReservaException('Escribe el motivo de la cancelación para avisarle a la clienta.');
        }

        return $this->cambiar(
            $reserva,
            [EstadoReserva::Aceptada],
            'Solo puedes cancelar citas aceptadas. Si aún está solicitada, recházala.',
            $this->datosCancelacion(self::CANCELADA_POR_PROFESIONAL, $motivo),
        );
    }

    /**
     * La profesional registra cómo le pagaron. La comisión la calcula el servidor
     * (config belleza.comision_porcentaje); en el MVP solo sirve para los reportes.
     */
    public function completar(Reserva $reserva, User $user, MetodoPago $metodo, int $valor): Reserva
    {
        $this->exigirProfesional($reserva, $user);

        return DB::transaction(function () use ($reserva, $metodo, $valor) {
            $reserva = Reserva::whereKey($reserva->id)->lockForUpdate()->firstOrFail();
            $this->exigirEstado($reserva, [EstadoReserva::Aceptada], 'Solo se pueden completar citas aceptadas.');

            if ($reserva->fecha_hora->isFuture()) {
                throw new ReservaException('Esta cita aún no ha empezado. Márcala como completada después de prestar el servicio.');
            }

            $reserva->forceFill([
                'estado' => EstadoReserva::Completada,
                'completada_at' => now(),
                'metodo_pago' => $metodo,
                'valor_pagado' => $valor,
                'comision' => self::comision($valor),
            ])->save();

            return $reserva;
        });
    }

    /** Califica una cita completada (una sola vez) y recalcula el promedio de la profesional. */
    public function calificar(Reserva $reserva, User $user, int $estrellas, ?string $comentario): Reserva
    {
        if ($user->id !== $reserva->cliente_id) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($reserva, $estrellas, $comentario) {
            // Bloquear a la profesional evita que dos calificaciones simultáneas
            // dejen el promedio desactualizado.
            $profesional = Profesional::whereKey($reserva->profesional_id)->lockForUpdate()->firstOrFail();
            $reserva = Reserva::whereKey($reserva->id)->lockForUpdate()->firstOrFail();

            $this->exigirEstado($reserva, [EstadoReserva::Completada], 'Solo se pueden calificar citas completadas.');

            if ($reserva->calificacion()->exists()) {
                throw new ReservaException('Ya calificaste esta cita.');
            }

            Calificacion::create([
                'reserva_id' => $reserva->id,
                'cliente_id' => $reserva->cliente_id,
                'profesional_id' => $reserva->profesional_id,
                'estrellas' => $estrellas,
                'comentario' => $comentario,
            ]);

            $profesional->recalcularCalificacion();

            return $reserva;
        });
    }

    /** Comisión de la plataforma sobre el valor pagado, redondeada al peso. */
    public static function comision(int $valor): int
    {
        return (int) round($valor * config('belleza.comision_porcentaje') / 100);
    }

    /**
     * Acciones que puede hacer esta usuaria sobre la cita ahora mismo.
     * La app solo muestra estos botones; el servidor vuelve a validar al ejecutarlas.
     *
     * @return list<string>
     */
    public function acciones(Reserva $reserva, User $user): array
    {
        $estado = $reserva->estado;

        if ($user->id === $reserva->cliente_id) {
            return match ($estado) {
                EstadoReserva::Solicitada, EstadoReserva::Aceptada => ['cancelar'],
                EstadoReserva::Completada => $reserva->calificacion === null ? ['calificar'] : [],
                default => [],
            };
        }

        if ($user->esProfesional() && $user->profesional?->id === $reserva->profesional_id) {
            return match ($estado) {
                EstadoReserva::Solicitada => $reserva->fecha_hora->isPast() ? ['rechazar'] : ['aceptar', 'rechazar'],
                EstadoReserva::Aceptada => $reserva->fecha_hora->isPast() ? ['completar', 'cancelar'] : ['cancelar'],
                default => [],
            };
        }

        return [];
    }

    /** ¿Hay otra cita aceptada de la profesional cuyo horario se solape con este? */
    public function seCruza(Reserva $reserva): bool
    {
        return $this->citasQueSeCruzan(
            $reserva->profesional_id,
            $reserva->fecha_hora,
            $reserva->fechaHoraFin(),
            $reserva->id,
        )->exists();
    }

    /** Intervalos [inicio, fin) que se solapan: inicio_a < fin_b y fin_a > inicio_b. */
    private function citasQueSeCruzan(int $profesionalId, CarbonInterface $inicio, CarbonInterface $fin, ?int $excepto)
    {
        return Reserva::query()
            ->where('profesional_id', $profesionalId)
            ->where('estado', EstadoReserva::Aceptada)
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto))
            ->where('fecha_hora', '<', $fin)
            ->whereRaw('DATE_ADD(fecha_hora, INTERVAL duracion_minutos MINUTE) > ?', [$inicio]);
    }

    /** @param list<EstadoReserva> $desde */
    private function cambiar(Reserva $reserva, array $desde, string $mensaje, array $cambios): Reserva
    {
        return DB::transaction(function () use ($reserva, $desde, $mensaje, $cambios) {
            $reserva = Reserva::whereKey($reserva->id)->lockForUpdate()->firstOrFail();
            $this->exigirEstado($reserva, $desde, $mensaje);
            $reserva->forceFill($cambios)->save();

            return $reserva;
        });
    }

    private function datosCancelacion(string $por, ?string $motivo): array
    {
        return [
            'estado' => EstadoReserva::Cancelada,
            'cancelada_at' => now(),
            'cancelada_por' => $por,
            'motivo_rechazo' => $motivo,
        ];
    }

    /** @param list<EstadoReserva> $permitidos */
    private function exigirEstado(Reserva $reserva, array $permitidos, string $mensaje): void
    {
        if (! in_array($reserva->estado, $permitidos, true)) {
            throw new ReservaException($mensaje);
        }
    }

    private function exigirProfesional(Reserva $reserva, User $user): void
    {
        if (! $user->esProfesional() || $user->profesional?->id !== $reserva->profesional_id) {
            throw new AuthorizationException;
        }
    }
}
