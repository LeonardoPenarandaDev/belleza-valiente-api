<?php

namespace App\Filament\Resources\Reservas\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ReservaInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Cita')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('estado')->label('Estado')->badge(),
                        TextEntry::make('fecha_hora')->label('Fecha')->dateTime('d/m/Y h:i a'),
                        TextEntry::make('servicio.nombre')->label('Servicio'),
                        TextEntry::make('duracion_minutos')->label('Duración')->suffix(' min'),
                        TextEntry::make('cliente.name')->label('Clienta'),
                        TextEntry::make('profesional.user.name')->label('Profesional'),
                        TextEntry::make('zona.nombre')->label('Zona'),
                        TextEntry::make('direccion')->label('Dirección'),
                        TextEntry::make('latitud')
                            ->label('Punto en el mapa')
                            ->formatStateUsing(fn ($state, $record) => "{$record->latitud}, {$record->longitud}")
                            ->url(fn ($record) => $record->latitud === null ? null
                                : "https://www.openstreetmap.org/?mlat={$record->latitud}&mlon={$record->longitud}#map=17/{$record->latitud}/{$record->longitud}")
                            ->openUrlInNewTab()
                            ->placeholder('—'),
                        TextEntry::make('notas')->label('Notas')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('motivo_rechazo')->label('Motivo')->placeholder('—'),
                        TextEntry::make('cancelada_por')
                            ->label('Cancelada por')
                            ->formatStateUsing(fn (string $state) => $state === 'cliente' ? 'Clienta' : 'Profesional')
                            ->placeholder('—'),
                    ]),
                Section::make('Pago')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('precio')->label('Precio acordado')->money('COP', decimalPlaces: 0),
                        TextEntry::make('metodo_pago')->label('Método')->placeholder('—'),
                        TextEntry::make('valor_pagado')->label('Valor pagado')->money('COP', decimalPlaces: 0)->placeholder('—'),
                        TextEntry::make('comision')->label('Comisión')->money('COP', decimalPlaces: 0)->placeholder('—'),
                    ]),
                Section::make('Calificación')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('calificacion.estrellas')->label('Estrellas')->placeholder('Sin calificar'),
                        TextEntry::make('calificacion.comentario')->label('Comentario')->placeholder('—'),
                    ]),
            ]);
    }
}
