<?php

namespace App\Filament\Resources\Profesionales;

use App\Filament\Resources\Profesionales\Pages\CreateProfesional;
use App\Filament\Resources\Profesionales\Pages\EditProfesional;
use App\Filament\Resources\Profesionales\Pages\ListProfesionales;
use App\Filament\Resources\Profesionales\RelationManagers\MovimientosRelationManager;
use App\Filament\Resources\Profesionales\RelationManagers\ServiciosRelationManager;
use App\Filament\Resources\Profesionales\Schemas\ProfesionalForm;
use App\Filament\Resources\Profesionales\Tables\ProfesionalesTable;
use App\Models\Profesional;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * La fundación crea aquí las cuentas de profesional tras verificarlas en
 * persona (el registro público de la app es solo para clientas).
 */
class ProfesionalResource extends Resource
{
    protected static ?string $model = Profesional::class;

    protected static ?string $modelLabel = 'profesional';

    protected static ?string $pluralModelLabel = 'profesionales';

    protected static ?string $slug = 'profesionales';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    public static function form(Schema $schema): Schema
    {
        return ProfesionalForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProfesionalesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ServiciosRelationManager::class,
            MovimientosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProfesionales::route('/'),
            'create' => CreateProfesional::route('/create'),
            'edit' => EditProfesional::route('/{record}/edit'),
        ];
    }
}
