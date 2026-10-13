<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PerfilProfesionalResource;
use App\Http\Resources\ProfesionalResource;
use App\Models\Profesional;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ProfesionalController extends Controller
{
    /** Profesionales visibles, opcionalmente filtradas por servicio y zona. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'servicio_id' => ['nullable', 'integer'],
            'zona_id' => ['nullable', 'integer'],
        ]);
        $servicioId = $filtros['servicio_id'] ?? null;
        $zonaId = $filtros['zona_id'] ?? null;

        $profesionales = Profesional::visibles()
            ->with(['user:id,name', 'fotos', 'zonas' => fn ($q) => $q->activas()->orderBy('nombre')])
            ->when($servicioId, fn (Builder $q) => $q
                ->whereHas('servicios', fn (Builder $s) => $s
                    ->where('servicios.id', $servicioId)
                    ->where('servicios.activo', true)
                    ->where('servicio_profesional.activo', true))
                ->select('profesionales.*')
                ->addSelect(['precio' => DB::table('servicio_profesional')
                    ->select('precio')
                    ->whereColumn('profesional_id', 'profesionales.id')
                    ->where('servicio_id', $servicioId)
                    ->limit(1)]))
            ->when($zonaId, fn (Builder $q) => $q->whereHas('zonas', fn (Builder $z) => $z->where('zonas.id', $zonaId)))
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
