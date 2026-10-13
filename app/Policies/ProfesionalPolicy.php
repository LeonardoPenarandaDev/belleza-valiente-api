<?php

namespace App\Policies;

use App\Models\Profesional;
use App\Models\User;

class ProfesionalPolicy
{
    /** Solo la dueña edita su perfil profesional (bio, zonas, servicios y fotos). */
    public function update(User $user, Profesional $profesional): bool
    {
        return $user->esProfesional() && $user->id === $profesional->user_id;
    }
}
