<?php

namespace App\Models;

use App\Enums\TipoMovimiento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Libro del saldo de cada profesional: cada recarga, comisión o ajuste es una
 * línea y nunca se edita. Solo lo escribe BilleteraService (todo con forceFill).
 */
class Movimiento extends Model
{
    protected $table = 'movimientos';

    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimiento::class,
        ];
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
