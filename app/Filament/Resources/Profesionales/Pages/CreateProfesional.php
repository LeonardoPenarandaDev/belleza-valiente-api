<?php

namespace App\Filament\Resources\Profesionales\Pages;

use App\Enums\Rol;
use App\Filament\Resources\Profesionales\ProfesionalResource;
use App\Models\Profesional;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateProfesional extends CreateRecord
{
    protected static string $resource = ProfesionalResource::class;

    /** Crea la cuenta con rol profesional y su perfil en una sola transacción. */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $user = new User([
                'name' => $data['nombre'],
                'email' => $data['email'],
                'telefono' => $data['telefono'],
                'password' => $data['password'],
            ]);
            $user->forceFill(['rol' => Rol::Profesional, 'email_verified_at' => now()])->save();

            $profesional = new Profesional([
                'user_id' => $user->id,
                'bio' => $data['bio'] ?? null,
                'anios_experiencia' => $data['anios_experiencia'] ?? null,
            ]);
            $profesional->forceFill([
                'verificada' => (bool) ($data['verificada'] ?? false),
                'activa' => (bool) ($data['activa'] ?? true),
            ])->save();

            return $profesional;
        });
    }

    /** Tras crearla, se agregan sus servicios y precios en la misma pantalla de edición. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
