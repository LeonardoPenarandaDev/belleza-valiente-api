<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Filament\Resources\Profesionales\Pages\CreateProfesional;
use App\Filament\Resources\Profesionales\Pages\EditProfesional;
use App\Filament\Resources\Profesionales\Pages\ListProfesionales;
use App\Filament\Resources\Profesionales\RelationManagers\ServiciosRelationManager;
use App\Filament\Resources\Usuarios\Pages\ListUsuarios;
use App\Models\Categoria;
use App\Models\Profesional;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Zona;
use Filament\Actions\AttachAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class PanelProfesionalesTest extends TestCase
{
    use RefreshDatabase;

    private Zona $centro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centro = Zona::create(['nombre' => 'Centro']);
        $this->actingAs(User::factory()->admin()->create());
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Laura Gómez',
            'email' => 'Laura@Ejemplo.com',
            'telefono' => '300 123 4567',
            'password' => 'secreta123',
            'bio' => 'Manicurista',
            'anios_experiencia' => 5,
            'zonas' => [$this->centro->id],
            'verificada' => true,
            'activa' => true,
        ], $cambios);
    }

    public function test_el_admin_crea_una_profesional_con_su_cuenta(): void
    {
        Livewire::test(CreateProfesional::class)
            ->fillForm($this->datos())
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'laura@ejemplo.com')->firstOrFail();
        $this->assertSame(Rol::Profesional, $user->rol);
        $this->assertSame('573001234567', $user->telefono);
        $this->assertTrue(Hash::check('secreta123', $user->password));

        $profesional = $user->profesional;
        $this->assertTrue($profesional->verificada);
        $this->assertTrue($profesional->activa);
        $this->assertSame(['Centro'], $profesional->zonas->pluck('nombre')->all());

        // La profesional puede iniciar sesión en la app.
        $this->postJson('/api/v1/auth/login', ['email' => 'laura@ejemplo.com', 'password' => 'secreta123'])
            ->assertOk()
            ->assertJsonPath('user.rol', 'profesional');
    }

    public function test_valida_correo_repetido_y_celular(): void
    {
        User::factory()->create(['email' => 'laura@ejemplo.com']);

        Livewire::test(CreateProfesional::class)
            ->fillForm($this->datos(['email' => 'laura@ejemplo.com', 'telefono' => '12345']))
            ->call('create')
            ->assertHasFormErrors(['email', 'telefono']);
    }

    public function test_edita_datos_sin_cambiar_la_contrasena(): void
    {
        Livewire::test(CreateProfesional::class)->fillForm($this->datos())->call('create');
        $profesional = Profesional::sole();
        $hash = $profesional->user->password;

        Livewire::test(EditProfesional::class, ['record' => $profesional->getRouteKey()])
            ->assertFormSet(['nombre' => 'Laura Gómez', 'telefono' => '3001234567'])
            ->fillForm(['nombre' => 'Laura M. Gómez', 'password' => '', 'verificada' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $profesional->refresh();
        $this->assertSame('Laura M. Gómez', $profesional->user->name);
        $this->assertSame($hash, $profesional->user->password);
        $this->assertFalse($profesional->verificada);
    }

    public function test_agrega_servicios_con_precio(): void
    {
        Livewire::test(CreateProfesional::class)->fillForm($this->datos())->call('create');
        $profesional = Profesional::sole();
        $categoria = Categoria::create(['nombre' => 'Uñas', 'slug' => 'unas']);
        $manicura = Servicio::create(['categoria_id' => $categoria->id, 'nombre' => 'Manicura']);

        Livewire::test(ServiciosRelationManager::class, [
            'ownerRecord' => $profesional,
            'pageClass' => EditProfesional::class,
        ])
            ->callTableAction(AttachAction::class, data: [
                'recordId' => $manicura->id,
                'precio' => 28000,
                'activo' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(28000, $profesional->servicios()->first()->pivot->precio);
    }

    public function test_verifica_y_pausa_desde_la_tabla(): void
    {
        Livewire::test(CreateProfesional::class)->fillForm($this->datos(['verificada' => false]))->call('create');
        $profesional = Profesional::sole();

        Livewire::test(ListProfesionales::class)
            ->assertCanSeeTableRecords([$profesional])
            ->call('updateTableColumnState', 'verificada', (string) $profesional->getKey(), true)
            ->call('updateTableColumnState', 'activa', (string) $profesional->getKey(), false);

        $profesional->refresh();
        $this->assertTrue($profesional->verificada);
        $this->assertFalse($profesional->activa);
    }

    public function test_lista_de_usuarios(): void
    {
        $clienta = User::factory()->create();

        Livewire::test(ListUsuarios::class)
            ->assertCanSeeTableRecords([$clienta])
            ->filterTable('rol', 'profesional')
            ->assertCanNotSeeTableRecords([$clienta]);

        $this->get('/admin/profesionales')->assertOk();
        $this->get('/admin/profesionales/create')->assertOk();
        $this->get('/admin/usuarios')->assertOk();
    }
}
