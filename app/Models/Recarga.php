<?php

namespace App\Models;

use App\Enums\EstadoRecarga;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// El estado y los datos de Wompi solo los cambia BilleteraService.
#[Fillable(['profesional_id', 'referencia', 'monto'])]
class Recarga extends Model
{
    protected $table = 'recargas';

    protected $attributes = [
        'estado' => 'pendiente',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoRecarga::class,
            'aprobada_at' => 'datetime',
        ];
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }
}
