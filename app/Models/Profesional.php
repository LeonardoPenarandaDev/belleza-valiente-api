<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// 'verificada', 'activa', 'saldo' y los campos de calificación no son asignables en masa:
// los cambia solo el administrador o el sistema.
#[Fillable(['user_id', 'bio', 'anios_experiencia', 'latitud', 'longitud'])]
class Profesional extends Model
{
    protected $table = 'profesionales';

    protected function casts(): array
    {
        return [
            'verificada' => 'boolean',
            'activa' => 'boolean',
            'saldo' => 'integer',
            'calificacion_promedio' => 'decimal:2',
            'latitud' => 'float',
            'longitud' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zonas(): BelongsToMany
    {
        return $this->belongsToMany(Zona::class, 'profesional_zona');
    }

    public function servicios(): BelongsToMany
    {
        return $this->belongsToMany(Servicio::class, 'servicio_profesional')
            ->withPivot('precio', 'activo')
            ->withTimestamps();
    }

    public function fotos(): HasMany
    {
        return $this->hasMany(FotoPortafolio::class)->orderBy('orden');
    }

    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class)->latest('id');
    }

    public function recargas(): HasMany
    {
        return $this->hasMany(Recarga::class);
    }

    public function calificaciones(): HasMany
    {
        return $this->hasMany(Calificacion::class);
    }

    #[Scope]
    protected function verificadas(Builder $query): void
    {
        $query->where('verificada', true);
    }

    /** Las que ven las clientas: verificadas, activas y con la cuenta vigente. */
    #[Scope]
    protected function visibles(Builder $query): void
    {
        $query->where('verificada', true)
            ->where('activa', true)
            ->whereHas('user', fn (Builder $q) => $q->whereNull('eliminada_at'));
    }

    public function tieneUbicacion(): bool
    {
        return $this->latitud !== null && $this->longitud !== null;
    }

    /** Recalcula el promedio a partir de las calificaciones guardadas. */
    public function recalcularCalificacion(): void
    {
        $this->forceFill([
            'calificacion_promedio' => round((float) $this->calificaciones()->avg('estrellas'), 2),
            'total_calificaciones' => $this->calificaciones()->count(),
        ])->save();
    }
}
