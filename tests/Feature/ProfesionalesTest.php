<?php

namespace Tests\Feature;

use App\Enums\EstadoReserva;
use App\Models\Calificacion;
use App\Models\Categoria;
use App\Models\Profesional;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfesionalesTest extends TestCase
{
    use RefreshDatabase;

    private Servicio $manicura;

    private Servicio $pedicura;

    private Zona $centro;

    private Zona $caobos;

    private User $clienta;

    protected function setUp(): void
    {
        parent::setUp();

        $unas = Categoria::create(['nombre' => 'Uñas', 'slug' => 'unas']);
        $this->manicura = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Manicura']);
        $this->pedicura = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Pedicura']);
        $this->centro = Zona::create(['nombre' => 'Centro']);
        $this->caobos = Zona::create(['nombre' => 'Caobos']);
        $this->clienta = User::factory()->create();
    }

    /** @param  array<int, int>  $precios  servicio_id => precio */
    private function profesional(string $nombre, array $precios, array $zonas, array $estado = []): Profesional
    {
        $user = User::factory()->profesional()->create(['name' => $nombre, 'telefono' => '573001112233']);
        $profesional = Profesional::create(['user_id' => $user->id, 'bio' => "Soy $nombre", 'anios_experiencia' => 3]);
        $profesional->forceFill(['verificada' => true, ...$estado])->save();
        $profesional->zonas()->attach(collect($zonas)->pluck('id'));
        $profesional->servicios()->attach(collect($precios)->map(fn (int $precio) => ['precio' => $precio]));

        return $profesional;
    }

    public function test_lista_solo_las_visibles(): void
    {
        $this->profesional('Laura', [$this->manicura->id => 25000], [$this->centro]);
        $this->profesional('Sin verificar', [$this->manicura->id => 25000], [$this->centro], ['verificada' => false]);
        $this->profesional('Inactiva', [$this->manicura->id => 25000], [$this->centro], ['activa' => false]);
        $eliminada = $this->profesional('Eliminada', [$this->manicura->id => 25000], [$this->centro]);
        $eliminada->user->forceFill(['eliminada_at' => now()])->save();

        $this->actingAs($this->clienta)
            ->getJson('/api/v1/profesionales')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Laura')
            ->assertJsonMissingPath('data.0.telefono')
            ->assertJsonMissingPath('data.0.precio');
    }

    public function test_filtra_por_servicio_y_zona_con_el_precio_del_servicio(): void
    {
        $laura = $this->profesional('Laura', [$this->manicura->id => 25000, $this->pedicura->id => 30000], [$this->centro]);
        $this->profesional('Diana', [$this->pedicura->id => 32000], [$this->centro]);
        $this->profesional('Marta', [$this->manicura->id => 28000], [$this->caobos]);

        $this->actingAs($this->clienta)
            ->getJson("/api/v1/profesionales?servicio_id={$this->manicura->id}&zona_id={$this->centro->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $laura->id)
            ->assertJsonPath('data.0.precio', 25000)
            ->assertJsonPath('data.0.zonas.0.nombre', 'Centro')
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'last_page', 'total']]);
    }

    public function test_no_lista_servicios_pausados_por_la_profesional(): void
    {
        $laura = $this->profesional('Laura', [$this->manicura->id => 25000], [$this->centro]);
        $laura->servicios()->updateExistingPivot($this->manicura->id, ['activo' => false]);

        $this->actingAs($this->clienta)
            ->getJson("/api/v1/profesionales?servicio_id={$this->manicura->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_ordena_por_calificacion(): void
    {
        $this->profesional('Baja', [$this->manicura->id => 25000], [$this->centro], ['calificacion_promedio' => 3.5]);
        $this->profesional('Alta', [$this->manicura->id => 25000], [$this->centro], ['calificacion_promedio' => 4.8]);

        $this->actingAs($this->clienta)
            ->getJson('/api/v1/profesionales')
            ->assertJsonPath('data.0.nombre', 'Alta')
            ->assertJsonPath('data.0.calificacion_promedio', 4.8)
            ->assertJsonPath('data.1.nombre', 'Baja');
    }

    public function test_perfil_publico_con_servicios_fotos_y_calificaciones(): void
    {
        $laura = $this->profesional('Laura', [$this->manicura->id => 25000, $this->pedicura->id => 30000], [$this->centro]);
        $laura->servicios()->updateExistingPivot($this->pedicura->id, ['activo' => false]);
        $laura->fotos()->create(['ruta' => 'portafolio/1/a.jpg']);

        $reserva = Reserva::create([
            'cliente_id' => $this->clienta->id,
            'profesional_id' => $laura->id,
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => now()->subDay(),
            'duracion_minutos' => 45,
            'precio' => 25000,
            'direccion' => 'Calle 1',
        ]);
        $reserva->forceFill(['estado' => EstadoReserva::Completada])->save();
        Calificacion::create([
            'reserva_id' => $reserva->id,
            'cliente_id' => $this->clienta->id,
            'profesional_id' => $laura->id,
            'estrellas' => 5,
            'comentario' => 'Excelente',
        ]);

        $this->actingAs($this->clienta)
            ->getJson("/api/v1/profesionales/{$laura->id}")
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Laura')
            ->assertJsonCount(1, 'data.servicios')
            ->assertJsonPath('data.servicios.0.precio', 25000)
            ->assertJsonPath('data.fotos.0.url', fn (string $url) => str_ends_with($url, '/storage/portafolio/1/a.jpg'))
            ->assertJsonPath('data.calificaciones.0.estrellas', 5)
            ->assertJsonPath('data.calificaciones.0.comentario', 'Excelente')
            // Datos de contacto y de quien calificó nunca salen en el perfil público.
            ->assertJsonMissingPath('data.telefono')
            ->assertJsonMissingPath('data.calificaciones.0.cliente_id')
            ->assertJsonMissingPath('data.verificada');
    }

    public function test_perfil_de_profesional_no_visible_responde_404(): void
    {
        $oculta = $this->profesional('Oculta', [$this->manicura->id => 25000], [$this->centro], ['verificada' => false]);

        $this->actingAs($this->clienta)
            ->getJson("/api/v1/profesionales/{$oculta->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'No encontrado.');
    }
}
