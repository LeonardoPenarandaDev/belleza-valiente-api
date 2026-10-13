<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\FotoPortafolio;
use App\Models\Profesional;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MiPerfilProfesionalTest extends TestCase
{
    use RefreshDatabase;

    private Servicio $manicura;

    private Servicio $pedicura;

    private Zona $centro;

    private Zona $caobos;

    private Profesional $profesional;

    protected function setUp(): void
    {
        parent::setUp();

        $unas = Categoria::create(['nombre' => 'Uñas', 'slug' => 'unas']);
        $this->manicura = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Manicura']);
        $this->pedicura = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Pedicura']);
        $this->centro = Zona::create(['nombre' => 'Centro']);
        $this->caobos = Zona::create(['nombre' => 'Caobos']);
        $this->profesional = $this->crearProfesional();
    }

    private function crearProfesional(): Profesional
    {
        return Profesional::create(['user_id' => User::factory()->profesional()->create()->id, 'bio' => 'Manicurista']);
    }

    public function test_ve_su_perfil_aunque_no_este_verificada(): void
    {
        $this->actingAs($this->profesional->user)
            ->getJson('/api/v1/mi-perfil-profesional')
            ->assertOk()
            ->assertJsonPath('data.id', $this->profesional->id)
            ->assertJsonPath('data.bio', 'Manicurista')
            ->assertJsonPath('data.verificada', false)
            ->assertJsonPath('data.activa', true);
    }

    public function test_clienta_y_admin_no_tienen_perfil_profesional(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/v1/mi-perfil-profesional')
            ->assertForbidden()
            ->assertJsonPath('message', 'Esta sección es solo para profesionales.');
        $this->actingAs(User::factory()->admin()->create())->putJson('/api/v1/mi-perfil-profesional', ['bio' => 'x'])->assertForbidden();
    }

    public function test_actualiza_datos_zonas_y_servicios(): void
    {
        $this->actingAs($this->profesional->user)
            ->putJson('/api/v1/mi-perfil-profesional', [
                'bio' => 'Uñas en gel y semipermanente',
                'anios_experiencia' => 6,
                'zonas' => [$this->centro->id, $this->caobos->id],
                'servicios' => [
                    ['servicio_id' => $this->manicura->id, 'precio' => 26000],
                    ['servicio_id' => $this->pedicura->id, 'precio' => 31000, 'activo' => false],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.bio', 'Uñas en gel y semipermanente')
            ->assertJsonPath('data.anios_experiencia', 6)
            ->assertJsonCount(2, 'data.zonas')
            ->assertJsonCount(2, 'data.servicios')
            ->assertJsonPath('data.servicios.0.precio', 26000)
            ->assertJsonPath('data.servicios.1.activo', false);

        // Enviar solo un bloque no borra los demás.
        $this->actingAs($this->profesional->user)
            ->putJson('/api/v1/mi-perfil-profesional', ['zonas' => [$this->centro->id]])
            ->assertOk()
            ->assertJsonCount(1, 'data.zonas')
            ->assertJsonCount(2, 'data.servicios')
            ->assertJsonPath('data.bio', 'Uñas en gel y semipermanente');
    }

    public function test_no_puede_verificarse_ni_cambiar_su_calificacion(): void
    {
        $this->actingAs($this->profesional->user)
            ->putJson('/api/v1/mi-perfil-profesional', [
                'verificada' => true,
                'activa' => false,
                'calificacion_promedio' => 5,
                'user_id' => 999,
            ])
            ->assertOk();

        $this->profesional->refresh();
        $this->assertFalse($this->profesional->verificada);
        $this->assertTrue($this->profesional->activa);
        $this->assertSame('0.00', $this->profesional->calificacion_promedio);
    }

    public function test_valida_zonas_servicios_y_precios(): void
    {
        $cerrada = Zona::create(['nombre' => 'Cerrada', 'activa' => false]);

        $this->actingAs($this->profesional->user)
            ->putJson('/api/v1/mi-perfil-profesional', [
                'zonas' => [$cerrada->id],
                'servicios' => [['servicio_id' => 9999, 'precio' => 10]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['zonas.0', 'servicios.0.servicio_id', 'servicios.0.precio']);
    }

    public function test_sube_y_borra_fotos(): void
    {
        Storage::fake('public');

        $respuesta = $this->actingAs($this->profesional->user)
            ->post('/api/v1/mi-perfil-profesional/fotos', ['foto' => UploadedFile::fake()->image('trabajo.jpg', 800, 600)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'url']]);

        $foto = FotoPortafolio::findOrFail($respuesta->json('data.id'));
        Storage::disk('public')->assertExists($foto->ruta);
        $this->assertStringStartsWith("portafolio/{$this->profesional->id}/", $foto->ruta);

        $this->actingAs($this->profesional->user)
            ->deleteJson("/api/v1/mi-perfil-profesional/fotos/{$foto->id}")
            ->assertNoContent();

        $this->assertModelMissing($foto);
        Storage::disk('public')->assertMissing($foto->ruta);
    }

    public function test_solo_acepta_imagenes_de_hasta_5_mb(): void
    {
        Storage::fake('public');

        $this->actingAs($this->profesional->user)
            ->post('/api/v1/mi-perfil-profesional/fotos', ['foto' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('foto');

        $this->actingAs($this->profesional->user)
            ->post('/api/v1/mi-perfil-profesional/fotos', ['foto' => UploadedFile::fake()->image('grande.jpg')->size(6000)], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('foto');
    }

    public function test_maximo_10_fotos(): void
    {
        Storage::fake('public');
        for ($i = 0; $i < 10; $i++) {
            $this->profesional->fotos()->create(['ruta' => "portafolio/x/$i.jpg"]);
        }

        $this->actingAs($this->profesional->user)
            ->post('/api/v1/mi-perfil-profesional/fotos', ['foto' => UploadedFile::fake()->image('otra.jpg')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('foto');

        $this->assertSame(10, $this->profesional->fotos()->count());
    }

    public function test_no_puede_borrar_fotos_de_otra_profesional(): void
    {
        $ajena = $this->crearProfesional()->fotos()->create(['ruta' => 'portafolio/otra/a.jpg']);

        $this->actingAs($this->profesional->user)
            ->deleteJson("/api/v1/mi-perfil-profesional/fotos/{$ajena->id}")
            ->assertForbidden();

        $this->assertModelExists($ajena);
    }
}
