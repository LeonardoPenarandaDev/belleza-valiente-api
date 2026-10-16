<?php

namespace App\Filament\Widgets;

use App\Enums\EstadoReserva;
use App\Models\Calificacion;
use App\Models\Profesional;
use App\Models\Reserva;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Indicadores del tablero (plan, sección 1.3). */
class IndicadoresWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Indicadores';

    protected int|array|null $columns = 4;

    protected function getStats(): array
    {
        $porEstado = Reserva::query()
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');
        $total = fn (EstadoReserva ...$estados) => collect($estados)->sum(fn ($e) => (int) ($porEstado[$e->value] ?? 0));

        $pagos = Reserva::where('estado', EstadoReserva::Completada)
            ->selectRaw('coalesce(sum(valor_pagado), 0) as valor, coalesce(sum(comision), 0) as comision')
            ->first();
        $promedio = Calificacion::avg('estrellas');

        return [
            Stat::make('Profesionales activas', Profesional::visibles()->count())
                ->description(Profesional::count().' registradas'),
            Stat::make('Citas solicitadas', $total(EstadoReserva::Solicitada)),
            Stat::make('Citas aceptadas', $total(EstadoReserva::Aceptada)),
            Stat::make('Citas completadas', $total(EstadoReserva::Completada)),
            Stat::make('Citas rechazadas o canceladas', $total(EstadoReserva::Rechazada, EstadoReserva::Cancelada)),
            Stat::make('Valor total pagado', self::pesos((int) $pagos->valor))
                ->description('Citas completadas'),
            Stat::make('Comisión', self::pesos((int) $pagos->comision))
                ->description('Solo para reportes: el pago es por fuera de la app'),
            Stat::make('Calificación promedio', $promedio === null ? '—' : number_format((float) $promedio, 2, ',', '.'))
                ->description(Calificacion::count().' calificaciones'),
        ];
    }

    private static function pesos(int $valor): string
    {
        return '$'.number_format($valor, 0, ',', '.');
    }
}
