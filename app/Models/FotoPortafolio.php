<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['profesional_id', 'ruta', 'orden'])]
class FotoPortafolio extends Model
{
    protected $table = 'fotos_portafolio';

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class);
    }

    /**
     * URL pública de la foto. Usa el host de la petición (no APP_URL) para que
     * funcione igual desde el emulador, un teléfono en la red local o el VPS.
     */
    public function url(): string
    {
        return asset('storage/'.$this->ruta);
    }
}
