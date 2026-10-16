<?php

namespace Tests\Feature;

use App\Enums\EstadoReserva;
use App\Enums\MetodoPago;
use App\Filament\Resources\Reservas\Pages\ListReservas;
use App\Filament\Widgets\IndicadoresWidget;
use App\Models\Calificacion;
use App\Models\Categoria;
use App\Models\Profesional;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Zona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelCitasTest extends TestCase
{
    use RefreshDatabase;

    private Profesional $laura;

    private User $clienta;

    private Servicio $manicura;

    private Zona $centro;

    protected function setUp(): void
    {
        parent::setUp();

        $unas = Categoria::create(['nombre' => 'Uñas', 'slug' => 'unas']);
        $this->manicura = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Manicura', 'duracion_minutos' => 60]);
        $this->centro = Zona::create(['nombre' => 'Centro']);
        $this->clienta = User::factory()->create();
        $this->laura = Profesional::create(['user_id' => User::factory()->profesional()->create()->id]);
        $this->laura->forceFill(['verificada' => true])->save();

        $this->actingAs(User::factory()->admin()->create());
    }

    private function reserva(EstadoReserva $estado, array $pago = []): Reserva
    {
        $reserva = Reserva::create([
            'cliente_id' => $this->clienta->id,
            'profesional_id' => $this->laura->id,
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => now()->subDay(),
            'duracion_minutos' => 60,
            'precio' => 30000,
            'direccion' => 'Calle 10 # 5-20',
        ]);
        $reserva->forceFill(['estado' => $estado, ...$pago])->save();

        return $reserva;
    }

    public function test_el_admin_ve_las_citas_y_las_filtra_por_estado(): void
    {
        $solicitada = $this->reserva(EstadoReserva::Solicitada);
        $completada = $this->reserva(EstadoReserva::Completada, [
            'metodo_pago' => MetodoPago::Efectivo, 'valor_pagado' => 30000, 'comision' => 4500,
        ]);

        $this->get('/admin/citas')->assertOk()->assertSee('Citas');

        Livewire::test(ListReservas::class)
            ->assertCanSeeTableRecords([$solicitada, $completada])
            ->filterTable('estado', [EstadoReserva::Completada->value])
            ->assertCanSeeTableRecords([$completada])
            ->assertCanNotSeeTableRecords([$solicitada])
            ->assertTableActionVisible('view', $completada);
    }

    public function test_el_panel_de_citas_es_solo_para_el_admin(): void
    {
        $this->actingAs($this->clienta)->get('/admin/citas')->assertForbidden();
    }

    public function test_el_tablero_muestra_los_indicadores(): void
    {
        $this->reserva(EstadoReserva::Solicitada);
        $this->reserva(EstadoReserva::Cancelada);
        $completada = $this->reserva(EstadoReserva::Completada, [
            'metodo_pago' => MetodoPago::Nequi, 'valor_pagado' => 32500, 'comision' => 4875,
        ]);
        Calificacion::create([
            'reserva_id' => $completada->id,
            'cliente_id' => $this->clienta->id,
            'profesional_id' => $this->laura->id,
            'estrellas' => 4,
        ]);

        $this->get('/admin')->assertOk()->assertSee('Indicadores');

        Livewire::test(IndicadoresWidget::class)
            ->assertSee('Profesionales activas')
            ->assertSee('$32.500')
            ->assertSee('$4.875')
            ->assertSee('4,00');
    }
}
