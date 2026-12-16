<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TipoMovimiento: string implements HasColor, HasLabel
{
    case Recarga = 'recarga';
    case Comision = 'comision';
    case Ajuste = 'ajuste';

    public function getLabel(): string
    {
        return match ($this) {
            self::Recarga => 'Recarga',
            self::Comision => 'Comisión',
            self::Ajuste => 'Ajuste',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Recarga => 'success',
            self::Comision => 'gray',
            self::Ajuste => 'info',
        };
    }
}
