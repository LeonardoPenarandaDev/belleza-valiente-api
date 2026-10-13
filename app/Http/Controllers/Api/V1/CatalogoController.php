<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoriaResource;
use App\Http\Resources\ZonaResource;
use App\Models\Categoria;
use App\Models\Zona;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CatalogoController extends Controller
{
    /** Categorías con sus servicios activos, en el orden del catálogo. */
    public function categorias(): AnonymousResourceCollection
    {
        $categorias = Categoria::query()
            ->with(['servicios' => fn ($q) => $q->activos()->orderBy('nombre')])
            ->orderBy('orden')
            ->get();

        return CategoriaResource::collection($categorias);
    }

    public function zonas(): AnonymousResourceCollection
    {
        return ZonaResource::collection(Zona::activas()->orderBy('nombre')->get());
    }
}
