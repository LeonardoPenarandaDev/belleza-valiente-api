<?php

namespace App\Filament\Resources\Profesionales\Pages;

use App\Filament\Resources\Profesionales\ProfesionalResource;
use App\Models\Profesional;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Sin botón de borrar: las cuentas se eliminan anonimizando (CuentaService), no aquí. */
class EditProfesional extends EditRecord
{
    protected static string $resource = ProfesionalResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $user = $this->getRecord()->user;

        return [
            ...$data,
            'nombre' => $user->name,
            'email' => $user->email,
            'telefono' => substr((string) $user->telefono, 2),
        ];
    }

    /** @param  Profesional  $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            $user = $record->user;
            $user->fill([
                'name' => $data['nombre'],
                'email' => $data['email'],
                'telefono' => $data['telefono'],
            ]);
            if (filled($data['password'] ?? null)) {
                $user->password = $data['password'];
                // Cierra las sesiones abiertas con la contraseña anterior.
                $user->tokens()->delete();
            }
            $user->save();

            $record->fill([
                'bio' => $data['bio'] ?? null,
                'anios_experiencia' => $data['anios_experiencia'] ?? null,
            ]);
            $record->forceFill([
                'verificada' => (bool) ($data['verificada'] ?? false),
                'activa' => (bool) ($data['activa'] ?? true),
            ])->save();

            return $record;
        });
    }
}
