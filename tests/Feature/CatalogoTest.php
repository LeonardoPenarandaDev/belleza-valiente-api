<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_categorias_en_orden_con_sus_servicios_activos(): void
    {
        $unas = Categoria::create(['nombre' => 'Uñas', 'slug' => 'unas', 'orden' => 2]);
        $cabello = Categoria::create(['nombre' => 'Cabello', 'slug' => 'cabello', 'orden' => 1]);
        Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Manicura', 'duracion_minutos' => 45, 'precio_referencia' => 25000]);
        Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Retirado', 'activo' => false]);
        Servicio::create(['categoria_id' => $cabello->id, 'nombre' => 'Cepillado']);

        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/categorias')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'cabello')
            ->assertJsonPath('data.1.slug', 'unas')
            ->assertJsonCount(1, 'data.1.servicios')
            ->assertJsonPath('data.1.servicios.0.nombre', 'Manicura')
            ->assertJsonPath('data.1.servicios.0.duracion_minutos', 45)
            ->assertJsonPath('data.1.servicios.0.precio_referencia', 25000);
    }

    public function test_zonas_activas_en_orden_alfabetico(): void
    {
        Zona::create(['nombre' => 'Los Patios']);
        Zona::create(['nombre' => 'Centro']);
        Zona::create(['nombre' => 'Cerrada', 'activa' => false]);

        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/zonas')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => Zona::where('nombre', 'Centro')->value('id'), 'nombre' => 'Centro'],
                ['id' => Zona::where('nombre', 'Los Patios')->value('id'), 'nombre' => 'Los Patios'],
            ]]);
    }

    public function test_el_catalogo_exige_sesion(): void
    {
        $this->getJson('/api/v1/categorias')->assertUnauthorized();
        $this->getJson('/api/v1/zonas')->assertUnauthorized();
    }
}
