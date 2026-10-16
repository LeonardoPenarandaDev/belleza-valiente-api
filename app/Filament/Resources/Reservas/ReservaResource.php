<?php

namespace App\Filament\Resources\Reservas;

use App\Filament\Resources\Reservas\Pages\ListReservas;
use App\Filament\Resources\Reservas\Schemas\ReservaInfolist;
use App\Filament\Resources\Reservas\Tables\ReservasTable;
use App\Models\Reserva;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Consulta de las citas. Solo lectura: los cambios de estado los hacen la
 * clienta y la profesional desde la app (ReservaService).
 */
class ReservaResource extends Resource
{
    protected static ?string $model = Reserva::class;

    protected static ?string $modelLabel = 'cita';

    protected static ?string $pluralModelLabel = 'citas';

    protected static ?string $slug = 'citas';

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    public static function infolist(Schema $schema): Schema
    {
        return ReservaInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ReservasTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * ReservaPolicy::view es para la API (solo la clienta y la profesional de la
     * cita); el panel ya es exclusivo del admin, que puede ver todas.
     */
    public static function getViewAuthorizationResponse(Model $record): Response
    {
        return Response::allow();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReservas::route('/'),
        ];
    }
}
