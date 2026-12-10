<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Estado guardado de un pedido. "Vencido" no se guarda: es abierto con expira_at pasado. */
enum EstadoPedido: string implements HasColor, HasLabel
{
    case Abierto = 'abierto';
    case Asignado = 'asignado';
    case Cancelado = 'cancelado';

    public function getLabel(): string
    {
        return match ($this) {
            self::Abierto => 'Abierto',
            self::Asignado => 'Asignado',
            self::Cancelado => 'Cancelado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Abierto => 'warning',
            self::Asignado => 'success',
            self::Cancelado => 'gray',
        };
    }
}
