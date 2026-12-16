<?php

namespace App\Services;

use App\Enums\EstadoRecarga;
use App\Enums\EstadoReserva;
use App\Enums\TipoMovimiento;
use App\Exceptions\ReservaException;
use App\Models\Movimiento;
use App\Models\Profesional;
use App\Models\Recarga;
use App\Models\Reserva;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Saldo prepagado de las profesionales (plan, sección 6).
 *
 * - saldo: lo que ha recargado menos las comisiones cobradas (profesionales.saldo).
 * - separado: comisiones de sus citas aceptadas, aún sin completar.
 * - disponible: saldo - separado. Para ofertar o aceptar debe alcanzar la comisión.
 *
 * Cada cambio del saldo queda en `movimientos`. Quien llame a estos métodos
 * debe tener bloqueada la fila de la profesional (lockForUpdate) dentro de su
 * transacción, para que dos aceptaciones simultáneas no gasten el mismo saldo.
 */
class BilleteraService
{
    /** Estados de transacción de Wompi que cierran la recarga sin aprobarla. */
    private const WOMPI_RECHAZADA = ['DECLINED', 'VOIDED', 'ERROR'];

    public function separado(Profesional $profesional): int
    {
        return (int) Reserva::query()
            ->where('profesional_id', $profesional->id)
            ->where('estado', EstadoReserva::Aceptada)
            ->sum('comision_separada');
    }

    public function disponible(Profesional $profesional): int
    {
        return $profesional->saldo - $this->separado($profesional);
    }

    /** ¿Le alcanza el saldo disponible para la comisión de un servicio a este precio? */
    public function alcanzaPara(Profesional $profesional, int $precio): bool
    {
        return $this->disponible($profesional) >= ReservaService::comision($precio);
    }

    /** Lanza el error que ve la profesional si no le alcanza el saldo. */
    public function exigirSaldoPara(Profesional $profesional, int $precio): void
    {
        if ($this->alcanzaPara($profesional, $precio)) {
            return;
        }

        $comision = self::pesos(ReservaService::comision($precio));
        $disponible = self::pesos(max(0, $this->disponible($profesional)));

        throw new ReservaException("Recarga tu saldo para tomar este servicio: la comisión es {$comision} y tienes {$disponible} disponibles.");
    }

    /** Cobra la comisión separada al completar la cita. Va dentro de la transacción de completar. */
    public function cobrarComision(Reserva $reserva, int $comision): void
    {
        $profesional = Profesional::whereKey($reserva->profesional_id)->lockForUpdate()->firstOrFail();

        $this->mover($profesional, TipoMovimiento::Comision, -$comision, 'Comisión de la cita #'.$reserva->id, [
            'reserva_id' => $reserva->id,
        ]);
    }

    /** Crea una recarga pendiente; la aprueba el webhook de Wompi. */
    public function crearRecarga(Profesional $profesional, int $monto): Recarga
    {
        if (! self::pagosEnLineaDisponibles()) {
            throw new ReservaException('Las recargas en línea aún no están disponibles. Comunícate con la fundación para recargar.');
        }

        return Recarga::create([
            'profesional_id' => $profesional->id,
            'referencia' => 'BV-'.$profesional->id.'-'.Str::lower((string) Str::ulid()),
            'monto' => $monto,
        ]);
    }

    /**
     * Enlace al checkout web de Wompi. La firma de integridad evita que alguien
     * cambie el monto en el enlace: sha256(referencia + centavos + moneda + secreto).
     */
    public function urlPago(Recarga $recarga): string
    {
        $centavos = $recarga->monto * 100;
        $firma = hash('sha256', $recarga->referencia.$centavos.'COP'.config('services.wompi.integrity_secret'));

        $parametros = array_filter([
            'public-key' => config('services.wompi.public_key'),
            'currency' => 'COP',
            'amount-in-cents' => $centavos,
            'reference' => $recarga->referencia,
            'signature:integrity' => $firma,
            'redirect-url' => config('services.wompi.redirect_url'),
        ]);

        return config('services.wompi.checkout_url').'?'.http_build_query($parametros);
    }

    /**
     * Evento de Wompi (POST /api/v1/webhooks/wompi). Devuelve false si la firma no es válida.
     * Es idempotente: Wompi puede enviar el mismo evento varias veces.
     */
    public function procesarEventoWompi(array $evento): bool
    {
        if (! $this->firmaWompiValida($evento)) {
            return false;
        }

        if (($evento['event'] ?? null) !== 'transaction.updated') {
            return true;
        }

        $transaccion = $evento['data']['transaction'] ?? [];
        $estado = $transaccion['status'] ?? null;

        DB::transaction(function () use ($transaccion, $estado) {
            $recarga = Recarga::where('referencia', $transaccion['reference'] ?? '')->lockForUpdate()->first();
            if ($recarga === null || $recarga->estado !== EstadoRecarga::Pendiente) {
                return;
            }

            if ((int) ($transaccion['amount_in_cents'] ?? 0) !== $recarga->monto * 100) {
                Log::warning('Wompi: el monto no coincide con la recarga', ['referencia' => $recarga->referencia]);

                return;
            }

            $recarga->forceFill([
                'wompi_id' => $transaccion['id'] ?? null,
                'metodo' => $transaccion['payment_method_type'] ?? null,
            ]);

            if ($estado === 'APPROVED') {
                $this->aprobar($recarga);
            } elseif (in_array($estado, self::WOMPI_RECHAZADA, true)) {
                $recarga->forceFill(['estado' => EstadoRecarga::Rechazada])->save();
            } else {
                $recarga->save();
            }
        });

        return true;
    }

    /** El admin registra una recarga que la profesional pagó en persona (efectivo, transferencia). */
    public function recargaManual(Profesional $profesional, int $monto, string $metodo, User $admin): Recarga
    {
        return DB::transaction(function () use ($profesional, $monto, $metodo, $admin) {
            $recarga = Recarga::create([
                'profesional_id' => $profesional->id,
                'referencia' => 'BV-'.$profesional->id.'-'.Str::lower((string) Str::ulid()),
                'monto' => $monto,
            ]);
            $recarga->forceFill(['metodo' => $metodo, 'registrada_por' => $admin->id]);
            $this->aprobar($recarga, $admin);

            return $recarga;
        });
    }

    /** Corrección del admin (o del sistema, sin admin), positiva o negativa, siempre con motivo. */
    public function ajustar(Profesional $profesional, int $monto, string $motivo, ?User $admin = null): Movimiento
    {
        if ($monto === 0) {
            throw new ReservaException('El ajuste no puede ser de $0.');
        }

        return DB::transaction(function () use ($profesional, $monto, $motivo, $admin) {
            $profesional = Profesional::whereKey($profesional->id)->lockForUpdate()->firstOrFail();

            return $this->mover($profesional, TipoMovimiento::Ajuste, $monto, $motivo, [
                'registrado_por' => $admin?->id,
            ]);
        });
    }

    public static function pagosEnLineaDisponibles(): bool
    {
        return filled(config('services.wompi.public_key')) && filled(config('services.wompi.integrity_secret'));
    }

    public static function pesos(int $valor): string
    {
        return '$'.number_format($valor, 0, ',', '.');
    }

    private function aprobar(Recarga $recarga, ?User $admin = null): void
    {
        $profesional = Profesional::whereKey($recarga->profesional_id)->lockForUpdate()->firstOrFail();

        $recarga->forceFill([
            'estado' => EstadoRecarga::Aprobada,
            'aprobada_at' => now(),
        ])->save();

        $this->mover($profesional, TipoMovimiento::Recarga, $recarga->monto, 'Recarga '.self::pesos($recarga->monto), [
            'recarga_id' => $recarga->id,
            'registrado_por' => $admin?->id,
        ]);
    }

    /** Cambia el saldo y deja la línea en el libro. La fila de la profesional ya está bloqueada. */
    private function mover(Profesional $profesional, TipoMovimiento $tipo, int $monto, string $descripcion, array $extra = []): Movimiento
    {
        $profesional->forceFill(['saldo' => $profesional->saldo + $monto])->save();

        $movimiento = new Movimiento;
        $movimiento->forceFill([
            'profesional_id' => $profesional->id,
            'tipo' => $tipo,
            'monto' => $monto,
            'saldo_despues' => $profesional->saldo,
            'descripcion' => $descripcion,
            ...$extra,
        ])->save();

        return $movimiento;
    }

    /**
     * Wompi firma cada evento: sha256 de los valores de `signature.properties`
     * (en ese orden) + timestamp + secreto de eventos, y lo envía en `signature.checksum`.
     */
    private function firmaWompiValida(array $evento): bool
    {
        $secreto = config('services.wompi.events_secret');
        $propiedades = $evento['signature']['properties'] ?? null;
        $checksum = $evento['signature']['checksum'] ?? null;

        if (blank($secreto) || ! is_array($propiedades) || ! is_string($checksum)) {
            return false;
        }

        $cadena = '';
        foreach ($propiedades as $ruta) {
            $cadena .= (string) data_get($evento['data'] ?? [], $ruta);
        }
        $cadena .= ($evento['timestamp'] ?? '').$secreto;

        return hash_equals(strtolower($checksum), hash('sha256', $cadena));
    }
}
