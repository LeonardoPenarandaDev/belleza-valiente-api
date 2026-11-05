<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profesional\ActualizarPerfilRequest;
use App\Http\Requests\Profesional\SubirFotoRequest;
use App\Http\Resources\FotoPortafolioResource;
use App\Http\Resources\PerfilProfesionalResource;
use App\Models\FotoPortafolio;
use App\Models\Profesional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MiPerfilProfesionalController extends Controller
{
    public const MAX_FOTOS = 10;

    public function show(Request $request): PerfilProfesionalResource
    {
        return $this->perfil($this->profesional($request));
    }

    public function update(ActualizarPerfilRequest $request): PerfilProfesionalResource
    {
        $profesional = $this->profesional($request);
        $datos = $request->validated();

        DB::transaction(function () use ($profesional, $datos) {
            $profesional->fill(array_intersect_key($datos, array_flip(['bio', 'anios_experiencia', 'latitud', 'longitud'])))->save();

            if (array_key_exists('zonas', $datos)) {
                $profesional->zonas()->sync($datos['zonas']);
            }

            if (array_key_exists('servicios', $datos)) {
                $profesional->servicios()->sync(collect($datos['servicios'])->mapWithKeys(fn (array $s) => [
                    $s['servicio_id'] => ['precio' => $s['precio'], 'activo' => $s['activo'] ?? true],
                ]));
            }
        });

        return $this->perfil($profesional);
    }

    public function subirFoto(SubirFotoRequest $request): JsonResponse
    {
        $profesional = $this->profesional($request);

        if ($profesional->fotos()->count() >= self::MAX_FOTOS) {
            throw ValidationException::withMessages([
                'foto' => 'Puedes tener máximo '.self::MAX_FOTOS.' fotos. Borra una para subir otra.',
            ]);
        }

        $ruta = $request->file('foto')->store("portafolio/{$profesional->id}", 'public');

        $foto = $profesional->fotos()->create([
            'ruta' => $ruta,
            'orden' => (int) $profesional->fotos()->max('orden') + 1,
        ]);

        return (new FotoPortafolioResource($foto))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function borrarFoto(FotoPortafolio $foto): Response
    {
        Gate::authorize('delete', $foto);

        $foto->delete();
        Storage::disk('public')->delete($foto->ruta);

        return response()->noContent();
    }

    /** Perfil profesional de la usuaria autenticada; 403 si no es profesional. */
    private function profesional(Request $request): Profesional
    {
        $profesional = $request->user()->profesional;

        abort_unless($profesional, Response::HTTP_FORBIDDEN, 'Esta sección es solo para profesionales.');
        Gate::authorize('update', $profesional);

        return $profesional;
    }

    private function perfil(Profesional $profesional): PerfilProfesionalResource
    {
        $profesional->load([
            'user:id,name',
            'fotos',
            'zonas' => fn ($q) => $q->orderBy('nombre'),
            'servicios' => fn ($q) => $q->orderBy('servicios.categoria_id')->orderBy('servicios.nombre'),
        ]);

        return (new PerfilProfesionalResource($profesional))->propio();
    }
}
