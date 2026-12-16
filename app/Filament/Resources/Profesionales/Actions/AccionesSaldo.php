<?php

namespace App\Filament\Resources\Profesionales\Actions;

use App\Models\Profesional;
use App\Services\BilleteraService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Acciones del admin sobre el saldo de una profesional (plan, sección 6):
 * registrar una recarga pagada en persona y corregir el saldo con un motivo.
 */
class AccionesSaldo
{
    public static function recargar(): Action
    {
        return Action::make('recargar')
            ->label('Recargar')
            ->icon(Heroicon::OutlinedBanknotes)
            ->modalHeading(fn (Profesional $record) => 'Recargar saldo de '.$record->user->name)
            ->modalDescription('Para pagos recibidos en persona o por transferencia. Las recargas por la app se suman solas.')
            ->schema([
                TextInput::make('monto')
                    ->label('Monto')
                    ->prefix('$')
                    ->integer()
                    ->required()
                    ->minValue(1000)
                    ->maxValue(fn () => config('belleza.recarga_maxima')),
                Select::make('metodo')
                    ->label('Cómo pagó')
                    ->options([
                        'efectivo' => 'Efectivo',
                        'transferencia' => 'Transferencia',
                        'nequi' => 'Nequi',
                    ])
                    ->default('efectivo')
                    ->required(),
            ])
            ->action(function (Profesional $record, array $data, BilleteraService $billetera) {
                $billetera->recargaManual($record, (int) $data['monto'], $data['metodo'], Auth::user());

                Notification::make()
                    ->title('Saldo recargado: '.BilleteraService::pesos((int) $data['monto']))
                    ->success()
                    ->send();
            });
    }

    public static function ajustar(): Action
    {
        return Action::make('ajustar')
            ->label('Ajustar saldo')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->modalDescription('Usa un valor negativo para descontar. Queda registrado con tu nombre.')
            ->schema([
                TextInput::make('monto')
                    ->label('Monto')
                    ->prefix('$')
                    ->integer()
                    ->required()
                    ->notIn([0])
                    ->minValue(-1000000)
                    ->maxValue(1000000),
                TextInput::make('motivo')
                    ->label('Motivo')
                    ->required()
                    ->maxLength(200),
            ])
            ->action(function (Profesional $record, array $data, BilleteraService $billetera) {
                $billetera->ajustar($record, (int) $data['monto'], $data['motivo'], Auth::user());

                Notification::make()->title('Saldo ajustado')->success()->send();
            });
    }
}
