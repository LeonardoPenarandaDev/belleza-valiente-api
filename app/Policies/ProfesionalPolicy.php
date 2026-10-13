<?php

namespace App\Policies;

use App\Models\Profesional;
use App\Models\User;

class ProfesionalPolicy
{
    /** El admin gestiona todas las profesionales desde el panel. */
    public function before(User $user): ?bool
    {
        return $user->esAdmin() ? true : null;
    }

    /** Solo la dueña edita su perfil profesional (bio, zonas, servicios y fotos). */
    public function update(User $user, Profesional $profesional): bool
    {
        return $user->esProfesional() && $user->id === $profesional->user_id;
    }
}
