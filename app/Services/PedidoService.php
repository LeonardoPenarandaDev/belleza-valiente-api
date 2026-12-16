<?php

namespace App\Services;

use App\Enums\EstadoOferta;
use App\Enums\EstadoPedido;
use App\Enums\EstadoReserva;
use App\Exceptions\ReservaException;
use App\Models\Oferta;
use App\Models\Pedido;
use App\Models\Profesional;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pedidos abiertos con tarifa propuesta (plan, sección 5).
 *
 * | Acción       | Quién       | Condición                                              |
 * |--------------|-------------|--------------------------------------------------------|
 * | publicar     | clienta     | precio >= precio base; máximo N pedidos vigentes       |
 * | subir precio | clienta     | vigente; solo hacia arriba                             |
 * | cancelar     | clienta     | vigente                                                |
 * | ofertar      | profesional | vigente; lo puede tomar; precio >= ofrecido; sin cruce; saldo |
 * | elegir       | clienta     | vigente; oferta pendiente; la profesional sigue libre y con saldo |
 *
 * Elegir crea una reserva ya aceptada, le separa la comisión a la profesional
 * (plan, sección 6) y descarta las demás ofertas.
 */
class PedidoService
{
    public const PRECIO_MAXIMO = 10_000_000;

    public function __construct(
        private ReservaService $reservas,
        private BilleteraService $billetera,
    ) {}

    /** Los datos ya vienen validados (CrearPedidoRequest). */
    public function publicar(User $clienta, array $datos): Pedido
    {
        $abiertos = Pedido::vigentes()->where('cliente_id', $clienta->id)->count();
        if ($abiertos >= config('belleza.pedidos_abiertos_maximos')) {
            throw new ReservaException('Ya tienes '.$abiertos.' pedidos buscando profesional. Espera respuesta o cancela alguno.');
        }

        $servicio = Servicio::activos()->findOrFail($datos['servicio_id']);
        $fecha = Carbon::parse($datos['fecha_hora']);

        $pedido = new Pedido([
            'cliente_id' => $clienta->id,
            'servicio_id' => $servicio->id,
            'zona_id' => $datos['zona_id'],
            'fecha_hora' => $fecha,
            'duracion_minutos' => $servicio->duracion_minutos,
            'precio_base' => $servicio->precio_referencia,
            'direccion' => $datos['direccion'],
            'latitud' => $datos['latitud'] ?? null,
            'longitud' => $datos['longitud'] ?? null,
            'notas' => $datos['notas'] ?? null,
        ]);
        $pedido->forceFill([
            'precio_ofrecido' => (int) $datos['precio_ofrecido'],
            'expira_at' => self::vencimiento($fecha),
        ])->save();

        return $pedido;
    }

    public function subirPrecio(Pedido $pedido, User $user, int $precio): Pedido
    {
        $this->exigirClienta($pedido, $user);

        return $this->conPedidoVigente($pedido, function (Pedido $pedido) use ($precio) {
            if ($precio <= $pedido->precio_ofrecido) {
                throw new ReservaException('El nuevo precio debe ser mayor al que ya ofreciste.');
            }
            $pedido->forceFill(['precio_ofrecido' => $precio])->save();

            return $pedido;
        });
    }

    public function cancelar(Pedido $pedido, User $user): Pedido
    {
        $this->exigirClienta($pedido, $user);

        return $this->conPedidoVigente($pedido, function (Pedido $pedido) {
            $pedido->forceFill([
                'estado' => EstadoPedido::Cancelado,
                'cancelado_at' => now(),
            ])->save();
            $pedido->ofertas()->update(['estado' => EstadoOferta::Descartada]);

            return $pedido;
        });
    }

    /** La profesional acepta al precio ofrecido o contraoferta un precio mayor (una sola vez). */
    public function ofertar(Pedido $pedido, User $user, int $precio): Oferta
    {
        $profesional = $this->profesionalQuePuedeTomar($pedido, $user);

        return DB::transaction(function () use ($pedido, $profesional, $precio) {
            $pedido = Pedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->exigirVigente($pedido);

            if ($precio < $pedido->precio_ofrecido) {
                throw new ReservaException('Tu precio no puede ser menor al que ofrece la clienta.');
            }

            if ($pedido->ofertas()->where('profesional_id', $profesional->id)->exists()) {
                throw new ReservaException('Ya enviaste tu oferta para este pedido.');
            }

            if ($this->reservas->profesionalOcupada($profesional->id, $pedido->fecha_hora, $pedido->duracion_minutos)) {
                throw new ReservaException('Ya tienes una cita aceptada a esa hora.');
            }

            // Ofertar no gasta saldo, pero sin saldo no podría tomar la cita si la eligen.
            $this->billetera->exigirSaldoPara($profesional->refresh(), $precio);

            return Oferta::create([
                'pedido_id' => $pedido->id,
                'profesional_id' => $profesional->id,
                'precio' => $precio,
            ]);
        });
    }

    /** La clienta elige una oferta: se crea la reserva aceptada con el precio de la oferta. */
    public function elegir(Pedido $pedido, Oferta $oferta, User $user): Reserva
    {
        $this->exigirClienta($pedido, $user);

        if ($oferta->pedido_id !== $pedido->id) {
            throw new ModelNotFoundException;
        }

        return DB::transaction(function () use ($pedido, $oferta) {
            // Bloquear a la profesional serializa sus citas, igual que al aceptar una reserva.
            $profesional = Profesional::visibles()->whereKey($oferta->profesional_id)->lockForUpdate()->first();
            $pedido = Pedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $oferta = Oferta::whereKey($oferta->id)->lockForUpdate()->firstOrFail();

            $this->exigirVigente($pedido);

            if ($oferta->estado !== EstadoOferta::Pendiente) {
                throw new ReservaException('Esta oferta ya no está disponible.');
            }

            if ($profesional === null
                || $this->reservas->profesionalOcupada($profesional->id, $pedido->fecha_hora, $pedido->duracion_minutos)
                || ! $this->billetera->alcanzaPara($profesional, $oferta->precio)) {
                throw new ReservaException('Esta profesional ya no está disponible a esa hora. Elige otra oferta.');
            }

            $reserva = new Reserva([
                'cliente_id' => $pedido->cliente_id,
                'profesional_id' => $profesional->id,
                'servicio_id' => $pedido->servicio_id,
                'zona_id' => $pedido->zona_id,
                'fecha_hora' => $pedido->fecha_hora,
                'duracion_minutos' => $pedido->duracion_minutos,
                'precio' => $oferta->precio,
                'direccion' => $pedido->direccion,
                'latitud' => $pedido->latitud,
                'longitud' => $pedido->longitud,
                'notas' => $pedido->notas,
            ]);
            $reserva->forceFill([
                'estado' => EstadoReserva::Aceptada,
                'aceptada_at' => now(),
                'comision_separada' => ReservaService::comision($oferta->precio),
            ])->save();

            $pedido->forceFill([
                'estado' => EstadoPedido::Asignado,
                'reserva_id' => $reserva->id,
            ])->save();
            $oferta->forceFill(['estado' => EstadoOferta::Elegida])->save();
            $pedido->ofertas()->whereKeyNot($oferta->id)->update(['estado' => EstadoOferta::Descartada]);

            return $reserva;
        });
    }

    /**
     * Pedidos vigentes que la profesional puede tomar: de servicios que ofrece
     * (activos) en zonas que atiende (activas).
     */
    public function paraProfesional(Profesional $profesional): Builder
    {
        $servicios = $profesional->servicios()
            ->activos()
            ->wherePivot('activo', true)
            ->pluck('servicios.id');
        $zonas = $profesional->zonas()->activas()->pluck('zonas.id');

        return Pedido::vigentes()
            ->whereIn('servicio_id', $servicios)
            ->whereIn('zona_id', $zonas)
            ->where('cliente_id', '!=', $profesional->user_id);
    }

    /** ¿Puede esta usuaria ver el pedido? La clienta, el suyo; la profesional, los que puede tomar o en los que ofertó. */
    public function puedeVer(Pedido $pedido, User $user): bool
    {
        if ($user->id === $pedido->cliente_id) {
            return true;
        }

        $profesional = $user->esProfesional() ? $user->profesional : null;
        if ($profesional === null) {
            return false;
        }

        return $pedido->ofertas()->where('profesional_id', $profesional->id)->exists()
            || $this->paraProfesional($profesional)->whereKey($pedido->id)->exists();
    }

    /** Vence N minutos antes del servicio, o N horas después de publicado si eso es antes. */
    public static function vencimiento(CarbonInterface $fecha): CarbonInterface
    {
        $antesDelServicio = $fecha->copy()->subMinutes(config('belleza.pedido_minutos_antes'));
        $maximo = now()->addHours(config('belleza.pedido_horas_maximas'));

        return $antesDelServicio->min($maximo);
    }

    private function profesionalQuePuedeTomar(Pedido $pedido, User $user): Profesional
    {
        $profesional = $user->esProfesional() ? $user->profesional : null;
        if ($profesional === null || ! Profesional::visibles()->whereKey($profesional->id)->exists()) {
            throw new AuthorizationException('Solo las profesionales verificadas pueden ofertar.');
        }

        if (! $this->paraProfesional($profesional)->whereKey($pedido->id)->exists()) {
            $pedido->refresh();
            if (! $pedido->estaVigente()) {
                throw new ReservaException('Este pedido ya no está disponible.');
            }
            throw new AuthorizationException('Este pedido no es de un servicio o zona que atiendas.');
        }

        return $profesional;
    }

    private function conPedidoVigente(Pedido $pedido, callable $cambio): Pedido
    {
        return DB::transaction(function () use ($pedido, $cambio) {
            $pedido = Pedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->exigirVigente($pedido);

            return $cambio($pedido);
        });
    }

    private function exigirVigente(Pedido $pedido): void
    {
        if (! $pedido->estaVigente()) {
            throw new ReservaException(match ($pedido->estadoVisible()) {
                'vencido' => 'Este pedido ya venció.',
                'asignado' => 'Este pedido ya tiene profesional.',
                default => 'Este pedido fue cancelado.',
            });
        }
    }

    private function exigirClienta(Pedido $pedido, User $user): void
    {
        if ($user->id !== $pedido->cliente_id) {
            throw new AuthorizationException;
        }
    }
}
