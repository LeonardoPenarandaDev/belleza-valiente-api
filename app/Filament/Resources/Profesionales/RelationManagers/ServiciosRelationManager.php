<?php

namespace App\Filament\Resources\Profesionales\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Servicios que ofrece la profesional y su precio (tabla servicio_profesional). */
class ServiciosRelationManager extends RelationManager
{
    protected static string $relationship = 'servicios';

    protected static ?string $inverseRelationship = 'profesionales';

    protected static ?string $title = 'Servicios y precios';

    protected static ?string $modelLabel = 'servicio';

    protected static ?string $pluralModelLabel = 'servicios';

    /** Campos de la tabla intermedia, al agregar y al editar. */
    private static function camposPivot(): array
    {
        return [
            TextInput::make('precio')
                ->label('Precio')
                ->prefix('$')
                ->integer()
                ->required()
                ->minValue(1000)
                ->maxValue(5000000),
            Toggle::make('activo')
                ->label('Ofrecido')
                ->helperText('Desactívalo para pausar el servicio sin borrar el precio.')
                ->default(true),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::camposPivot());
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nombre')
            ->columns([
                TextColumn::make('categoria.nombre')
                    ->label('Categoría'),
                TextColumn::make('nombre')
                    ->label('Servicio')
                    ->searchable(),
                TextColumn::make('precio')
                    ->label('Precio')
                    ->formatStateUsing(fn ($state) => '$'.number_format((int) $state, 0, ',', '.')),
                TextColumn::make('duracion_minutos')
                    ->label('Duración')
                    ->suffix(' min'),
                IconColumn::make('activo')
                    ->label('Ofrecido')
                    ->state(fn ($record) => (bool) $record->pivot->activo)
                    ->boolean(),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label('Agregar servicio')
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(fn ($query) => $query->activos()->orderBy('nombre'))
                    ->schema(fn (AttachAction $action) => [
                        $action->getRecordSelect()->label('Servicio'),
                        ...self::camposPivot(),
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DetachAction::make()->label('Quitar'),
            ]);
    }
}
