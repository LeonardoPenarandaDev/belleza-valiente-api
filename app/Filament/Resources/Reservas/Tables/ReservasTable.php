<?php

namespace App\Filament\Resources\Reservas\Tables;

use App\Enums\EstadoReserva;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ReservasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['cliente', 'profesional.user', 'servicio', 'zona']))
            ->columns([
                TextColumn::make('fecha_hora')
                    ->label('Fecha')
                    ->dateTime('d/m/Y h:i a')
                    ->sortable(),
                TextColumn::make('cliente.name')
                    ->label('Clienta')
                    ->searchable(),
                TextColumn::make('profesional.user.name')
                    ->label('Profesional')
                    ->searchable(),
                TextColumn::make('servicio.nombre')
                    ->label('Servicio'),
                TextColumn::make('zona.nombre')
                    ->label('Zona')
                    ->toggleable(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge(),
                TextColumn::make('precio')
                    ->label('Precio')
                    ->money('COP', decimalPlaces: 0)
                    ->toggleable(),
                TextColumn::make('valor_pagado')
                    ->label('Pagado')
                    ->money('COP', decimalPlaces: 0)
                    ->placeholder('—'),
                TextColumn::make('comision')
                    ->label('Comisión')
                    ->money('COP', decimalPlaces: 0)
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label('Pedida')
                    ->dateTime('d/m/Y h:i a')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('fecha_hora', 'desc')
            ->filters([
                SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(EstadoReserva::class)
                    ->multiple(),
                SelectFilter::make('profesional_id')
                    ->label('Profesional')
                    ->relationship('profesional.user', 'name')
                    ->searchable()
                    ->preload(),
                Filter::make('fecha')
                    ->schema([
                        DatePicker::make('desde')->label('Desde'),
                        DatePicker::make('hasta')->label('Hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['desde'] ?? null, fn ($q, $desde) => $q->whereDate('fecha_hora', '>=', $desde))
                        ->when($data['hasta'] ?? null, fn ($q, $hasta) => $q->whereDate('fecha_hora', '<=', $hasta))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
