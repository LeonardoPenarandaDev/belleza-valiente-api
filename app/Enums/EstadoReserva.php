<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EstadoReserva: string implements HasColor, HasLabel
{
    case Solicitada = 'solicitada';
    case Aceptada = 'aceptada';
    case Rechazada = 'rechazada';
    case Completada = 'completada';
    case Cancelada = 'cancelada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Solicitada => 'Solicitada',
            self::Aceptada => 'Aceptada',
            self::Rechazada => 'Rechazada',
            self::Completada => 'Completada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Solicitada => 'warning',
            self::Aceptada => 'info',
            self::Completada => 'success',
            self::Rechazada, self::Cancelada => 'gray',
        };
    }

    /** Estados en los que la cita ocupa la agenda de la profesional. */
    public function ocupaAgenda(): bool
    {
        return $this === self::Aceptada;
    }

    /** Estados desde los que ya no se puede pasar a otro. */
    public function esFinal(): bool
    {
        return in_array($this, [self::Rechazada, self::Completada, self::Cancelada], true);
    }
}
