<?php

namespace App\Filament\Resources\Profesionales\RelationManagers;

use App\Filament\Resources\Profesionales\Actions\AccionesSaldo;
use App\Models\Profesional;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Libro del saldo de la profesional: solo lectura, más recargar y ajustar. */
class MovimientosRelationManager extends RelationManager
{
    protected static string $relationship = 'movimientos';

    protected static ?string $title = 'Saldo y movimientos';

    protected static ?string $modelLabel = 'movimiento';

    protected static ?string $pluralModelLabel = 'movimientos';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->description(function () {
                /** @var Profesional $profesional */
                $profesional = $this->getOwnerRecord();

                return 'Saldo actual: $'.number_format($profesional->saldo, 0, ',', '.');
            })
            ->modifyQueryUsing(fn ($query) => $query->with('registradoPor'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y h:i a'),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge(),
                TextColumn::make('descripcion')
                    ->label('Detalle')
                    ->wrap(),
                TextColumn::make('monto')
                    ->label('Monto')
                    ->money('COP', decimalPlaces: 0)
                    ->color(fn (int $state) => $state < 0 ? 'danger' : 'success'),
                TextColumn::make('saldo_despues')
                    ->label('Saldo')
                    ->money('COP', decimalPlaces: 0),
                TextColumn::make('registradoPor.name')
                    ->label('Registró')
                    ->placeholder('Sistema'),
            ])
            ->defaultSort('id', 'desc')
            ->headerActions([
                AccionesSaldo::recargar()->record(fn () => $this->getOwnerRecord()),
                AccionesSaldo::ajustar()->record(fn () => $this->getOwnerRecord()),
            ]);
    }
}
