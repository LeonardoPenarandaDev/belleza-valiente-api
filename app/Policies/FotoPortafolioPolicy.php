<?php

namespace App\Policies;

use App\Models\FotoPortafolio;
use App\Models\User;

class FotoPortafolioPolicy
{
    public function delete(User $user, FotoPortafolio $foto): bool
    {
        return $user->esProfesional() && $foto->profesional_id === $user->profesional?->id;
    }
}
