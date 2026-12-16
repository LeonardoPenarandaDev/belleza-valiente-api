<?php

namespace App\Filament\Resources\Profesionales\Tables;

use App\Filament\Resources\Profesionales\Actions\AccionesSaldo;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ProfesionalesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user')->withCount(['zonas', 'servicios']))
            ->columns([
                TextColumn::make('user.name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('user.email')
                    ->label('Correo')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('user.telefono')
                    ->label('Celular')
                    ->toggleable(),
                TextColumn::make('zonas_count')
                    ->label('Zonas')
                    ->numeric(),
                TextColumn::make('servicios_count')
                    ->label('Servicios')
                    ->numeric(),
                TextColumn::make('calificacion_promedio')
                    ->label('Calificación')
                    ->formatStateUsing(fn ($state, $record) => $record->total_calificaciones ? "{$state} ({$record->total_calificaciones})" : '—')
                    ->sortable(),
                TextColumn::make('saldo')
                    ->label('Saldo')
                    ->money('COP', decimalPlaces: 0)
                    ->color(fn (int $state) => $state > 0 ? null : 'danger')
                    ->sortable(),
                ToggleColumn::make('verificada')
                    ->label('Verificada'),
                ToggleColumn::make('activa')
                    ->label('Activa'),
                TextColumn::make('created_at')
                    ->label('Creada')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('verificada')->label('Verificada'),
                TernaryFilter::make('activa')->label('Activa'),
            ])
            ->recordActions([
                AccionesSaldo::recargar(),
                EditAction::make(),
            ]);
    }
}
