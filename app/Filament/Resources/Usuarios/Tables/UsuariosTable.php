<?php

namespace App\Filament\Resources\Usuarios\Tables;

use App\Enums\Rol;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsuariosTable
{
    private const ROLES = [
        'cliente' => 'Clienta',
        'profesional' => 'Profesional',
        'admin' => 'Administradora',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Correo')
                    ->searchable(),
                TextColumn::make('telefono')
                    ->label('Celular'),
                TextColumn::make('rol')
                    ->label('Rol')
                    ->badge()
                    ->formatStateUsing(fn (Rol $state) => self::ROLES[$state->value])
                    ->color(fn (Rol $state) => match ($state) {
                        Rol::Cliente => 'info',
                        Rol::Profesional => 'success',
                        Rol::Admin => 'warning',
                    }),
                TextColumn::make('created_at')
                    ->label('Registro')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('eliminada_at')
                    ->label('Eliminada')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('rol')
                    ->label('Rol')
                    ->options(self::ROLES),
                TernaryFilter::make('eliminada_at')
                    ->label('Cuenta eliminada')
                    ->nullable(),
            ]);
    }
}
