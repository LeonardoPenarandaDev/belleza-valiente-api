<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReglasUbicacion;
use App\Http\Resources\PerfilProfesionalResource;
use App\Http\Resources\ProfesionalResource;
use App\Models\Profesional;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ProfesionalController extends Controller
{
    /**
     * Profesionales visibles, opcionalmente filtradas por servicio y zona.
     *
     * Con `latitud` y `longitud` (el punto de la clienta) se busca por cercanía:
     * solo las que tienen ubicación base dentro de config('belleza.radio_cercania_km'),
     * de la más cercana a la más lejana.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'servicio_id' => ['nullable', 'integer'],
            'zona_id' => ['nullable', 'integer'],
            ...ReglasUbicacion::reglas(),
        ], ReglasUbicacion::MENSAJES);
        $servicioId = $filtros['servicio_id'] ?? null;
        $zonaId = $filtros['zona_id'] ?? null;
        $cerca = isset($filtros['latitud'])
            ? [(float) $filtros['longitud'], (float) $filtros['latitud']]
            : null;

        // Distancia en km por la superficie de la Tierra (MySQL 8). POINT va en orden (longitud, latitud).
        $distancia = 'ST_Distance_Sphere(POINT(profesionales.longitud, profesionales.latitud), POINT(?, ?)) / 1000';

        $profesionales = Profesional::visibles()
            ->select('profesionales.*')
            ->with(['user:id,name', 'fotos', 'zonas' => fn ($q) => $q->activas()->orderBy('nombre')])
            ->when($servicioId, fn (Builder $q) => $q
                ->whereHas('servicios', fn (Builder $s) => $s
                    ->where('servicios.id', $servicioId)
                    ->where('servicios.activo', true)
                    ->where('servicio_profesional.activo', true))
                ->addSelect(['precio' => DB::table('servicio_profesional')
                    ->select('precio')
                    ->whereColumn('profesional_id', 'profesionales.id')
                    ->where('servicio_id', $servicioId)
                    ->limit(1)]))
            ->when($zonaId, fn (Builder $q) => $q->whereHas('zonas', fn (Builder $z) => $z->where('zonas.id', $zonaId)))
            ->when($cerca, fn (Builder $q) => $q
                ->whereNotNull('profesionales.latitud')
                ->whereNotNull('profesionales.longitud')
                ->selectRaw("$distancia AS distancia_km", $cerca)
                ->whereRaw("$distancia <= ?", [...$cerca, config('belleza.radio_cercania_km')])
                ->orderBy('distancia_km'))
            ->orderByDesc('calificacion_promedio')
            ->orderByDesc('total_calificaciones')
            ->orderBy('id')
            ->paginate(20);

        return ProfesionalResource::collection($profesionales);
    }

    /** Perfil público. Las no visibles responden 404 para no revelar que existen. */
    public function show(int $id): PerfilProfesionalResource
    {
        $profesional = Profesional::visibles()
            ->with([
                'user:id,name',
                'fotos',
                'zonas' => fn ($q) => $q->activas()->orderBy('nombre'),
                'servicios' => fn ($q) => $q->activos()
                    ->wherePivot('activo', true)
                    ->orderBy('servicios.categoria_id')
                    ->orderBy('servicios.nombre'),
                'calificaciones' => fn ($q) => $q->latest()->limit(10),
            ])
            ->findOrFail($id);

        return new PerfilProfesionalResource($profesional);
    }
}
