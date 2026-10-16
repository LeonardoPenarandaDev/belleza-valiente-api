<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** En el MVP el pago se hace por fuera de la app; la profesional registra cuál se usó. */
enum MetodoPago: string implements HasLabel
{
    case Efectivo = 'efectivo';
    case Nequi = 'nequi';
    case Transferencia = 'transferencia';
    case Otro = 'otro';

    public function getLabel(): string
    {
        return match ($this) {
            self::Efectivo => 'Efectivo',
            self::Nequi => 'Nequi',
            self::Transferencia => 'Transferencia',
            self::Otro => 'Otro',
        };
    }
}
