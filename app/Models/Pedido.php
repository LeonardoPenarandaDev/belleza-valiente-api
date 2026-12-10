<?php

namespace App\Models;

use App\Enums\EstadoPedido;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Estado, precio ofrecido, vencimiento y reserva no son asignables en masa:
// solo los cambia PedidoService.
#[Fillable([
    'cliente_id', 'servicio_id', 'zona_id', 'fecha_hora', 'duracion_minutos',
    'precio_base', 'direccion', 'latitud', 'longitud', 'notas',
])]
class Pedido extends Model
{
    protected $table = 'pedidos';

    protected $attributes = [
        'estado' => 'abierto',
    ];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
            'estado' => EstadoPedido::class,
            'latitud' => 'float',
            'longitud' => 'float',
            'expira_at' => 'datetime',
            'cancelado_at' => 'datetime',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cliente_id');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }

    public function zona(): BelongsTo
    {
        return $this->belongsTo(Zona::class);
    }

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class);
    }

    public function ofertas(): HasMany
    {
        return $this->hasMany(Oferta::class);
    }

    /** Abiertos y sin vencer: los que todavía reciben ofertas. */
    #[Scope]
    protected function vigentes(Builder $query): void
    {
        $query->where('estado', EstadoPedido::Abierto)->where('expira_at', '>', now());
    }

    public function estaVigente(): bool
    {
        return $this->estado === EstadoPedido::Abierto && $this->expira_at->isFuture();
    }

    /** Estado que ve la app: abierto, vencido, asignado o cancelado. */
    public function estadoVisible(): string
    {
        return $this->estado === EstadoPedido::Abierto && ! $this->expira_at->isFuture()
            ? 'vencido'
            : $this->estado->value;
    }

    public function tieneUbicacion(): bool
    {
        return $this->latitud !== null && $this->longitud !== null;
    }
}
