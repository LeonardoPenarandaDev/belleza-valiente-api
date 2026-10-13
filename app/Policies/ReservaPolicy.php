<?php

namespace App\Policies;

use App\Models\Reserva;
use App\Models\User;

class ReservaPolicy
{
    /** Solo la clienta y la profesional de la cita la pueden ver. */
    public function view(User $user, Reserva $reserva): bool
    {
        return $user->id === $reserva->cliente_id
            || ($user->esProfesional() && $user->profesional?->id === $reserva->profesional_id);
    }
}
