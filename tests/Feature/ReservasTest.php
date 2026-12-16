<?php

namespace Tests\Feature;

use App\Enums\EstadoReserva;
use App\Enums\MetodoPago;
use App\Models\Calificacion;
use App\Models\Categoria;
use App\Models\Profesional;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Zona;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservasTest extends TestCase
{
    use RefreshDatabase;

    private Servicio $manicura;

    private Zona $centro;

    private Zona $caobos;

    private User $clienta;

    private Profesional $laura;

    protected function setUp(): void
    {
        parent::setUp();

        $unas = Categoria::create(['nombre' => 'Uñas', 'slug' => 'unas']);
        $this->manicura = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Manicura', 'duracion_minutos' => 60, 'precio_referencia' => 25000]);
        $this->centro = Zona::create(['nombre' => 'Centro']);
        $this->caobos = Zona::create(['nombre' => 'Caobos']);
        $this->clienta = User::factory()->create(['telefono' => '573001112233']);
        $this->laura = $this->profesional();
    }

    private function profesional(): Profesional
    {
        $user = User::factory()->profesional()->create(['telefono' => '573009998877']);
        $profesional = Profesional::create(['user_id' => $user->id]);
        // Con saldo de sobra: las pruebas del saldo están en BilleteraTest.
        $profesional->forceFill(['verificada' => true, 'saldo' => 100000])->save();
        $profesional->zonas()->attach($this->centro);
        $profesional->servicios()->attach($this->manicura, ['precio' => 30000]);

        return $profesional;
    }

    private function manana(int $hora = 10, int $minuto = 0): CarbonInterface
    {
        return now()->addDay()->setTime($hora, $minuto);
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'profesional_id' => $this->laura->id,
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => $this->manana()->toIso8601String(),
            'direccion' => 'Calle 10 # 5-20, apto 301',
            'notas' => 'Timbre dañado, llamar al llegar',
        ], $cambios);
    }

    private function reserva(EstadoReserva $estado = EstadoReserva::Solicitada, ?CarbonInterface $fecha = null, ?Profesional $profesional = null, ?User $clienta = null): Reserva
    {
        $reserva = Reserva::create([
            'cliente_id' => ($clienta ?? $this->clienta)->id,
            'profesional_id' => ($profesional ?? $this->laura)->id,
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => $fecha ?? $this->manana(),
            'duracion_minutos' => 60,
            'precio' => 30000,
            'direccion' => 'Calle 10 # 5-20',
        ]);
        $reserva->forceFill(['estado' => $estado])->save();

        return $reserva;
    }

    // --- Pedir cita ---

    public function test_la_clienta_pide_una_cita_con_precio_y_duracion_del_servidor(): void
    {
        $this->actingAs($this->clienta)
            ->postJson('/api/v1/reservas', $this->datos(['precio' => 1, 'duracion_minutos' => 5, 'estado' => 'aceptada']))
            ->assertCreated()
            ->assertJsonPath('data.estado', 'solicitada')
            ->assertJsonPath('data.precio', 30000)
            ->assertJsonPath('data.duracion_minutos', 60)
            ->assertJsonPath('data.direccion', 'Calle 10 # 5-20, apto 301')
            ->assertJsonPath('data.fecha_hora', $this->manana()->toIso8601String())
            ->assertJsonPath('data.profesional.nombre', $this->laura->user->name)
            ->assertJsonMissingPath('data.profesional.telefono')
            ->assertJsonPath('data.acciones', ['cancelar']);

        $this->assertSame(EstadoReserva::Solicitada, Reserva::sole()->estado);
    }

    public function test_solo_las_clientas_piden_citas(): void
    {
        $this->actingAs($this->profesional()->user)
            ->postJson('/api/v1/reservas', $this->datos())
            ->assertForbidden()
            ->assertJsonPath('message', 'Solo las clientas pueden pedir citas.');
    }

    public function test_valida_servicio_zona_y_fecha(): void
    {
        $otro = Servicio::create(['categoria_id' => $this->manicura->categoria_id, 'nombre' => 'Pedicura']);

        $this->actingAs($this->clienta)
            ->postJson('/api/v1/reservas', $this->datos(['servicio_id' => $otro->id, 'zona_id' => $this->caobos->id]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.servicio_id.0', 'La profesional no ofrece este servicio.')
            ->assertJsonPath('errors.zona_id.0', 'La profesional no atiende en esta zona.');

        $this->actingAs($this->clienta)
            ->postJson('/api/v1/reservas', $this->datos(['fecha_hora' => now()->subHour()->toIso8601String()]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.fecha_hora.0', 'Elige una fecha y hora que no hayan pasado.');

        $this->actingAs($this->clienta)
            ->postJson('/api/v1/reservas', $this->datos(['fecha_hora' => now()->addDays(90)->toIso8601String()]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fecha_hora');
    }

    public function test_no_se_pide_cita_a_una_profesional_no_visible(): void
    {
        $this->laura->forceFill(['activa' => false])->save();

        $this->actingAs($this->clienta)
            ->postJson('/api/v1/reservas', $this->datos())
            ->assertUnprocessable()
            ->assertJsonPath('errors.profesional_id.0', 'Esta profesional ya no está disponible.');
    }

    // --- Ver citas ---

    public function test_cada_una_ve_solo_sus_citas(): void
    {
        $mia = $this->reserva();
        $otraClienta = $this->reserva(clienta: User::factory()->create());
        $deOtraProfesional = $this->reserva(profesional: $this->profesional());

        $this->actingAs($this->clienta)->getJson('/api/v1/reservas')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $otraClienta->id]);

        $this->actingAs($this->laura->user)->getJson('/api/v1/reservas')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $deOtraProfesional->id]);

        $this->actingAs(User::factory()->create())->getJson("/api/v1/reservas/{$mia->id}")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/v1/reservas')->assertForbidden();
    }

    public function test_los_datos_de_contacto_solo_se_ven_con_la_cita_aceptada(): void
    {
        $reserva = $this->reserva();

        $this->actingAs($this->laura->user)->getJson("/api/v1/reservas/{$reserva->id}")
            ->assertOk()
            ->assertJsonPath('data.cliente.nombre', $this->clienta->name)
            ->assertJsonMissingPath('data.cliente.telefono')
            ->assertJsonMissingPath('data.direccion')
            ->assertJsonPath('data.acciones', ['aceptar', 'rechazar']);

        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$reserva->id}/aceptar")
            ->assertOk()
            ->assertJsonPath('data.estado', 'aceptada')
            ->assertJsonPath('data.cliente.telefono', '573001112233')
            ->assertJsonPath('data.direccion', 'Calle 10 # 5-20')
            ->assertJsonPath('data.acciones', ['cancelar']);

        $this->actingAs($this->clienta)->getJson("/api/v1/reservas/{$reserva->id}")
            ->assertJsonPath('data.profesional.telefono', '573009998877')
            ->assertJsonMissingPath('data.cliente.telefono');
    }

    // --- Aceptar ---

    public function test_solo_la_profesional_de_la_cita_la_acepta(): void
    {
        $reserva = $this->reserva();

        $this->actingAs($this->clienta)->postJson("/api/v1/reservas/{$reserva->id}/aceptar")->assertForbidden();
        $this->actingAs($this->profesional()->user)->postJson("/api/v1/reservas/{$reserva->id}/aceptar")->assertForbidden();

        $this->assertSame(EstadoReserva::Solicitada, $reserva->fresh()->estado);
    }

    public function test_no_acepta_citas_vencidas(): void
    {
        $reserva = $this->reserva(fecha: now()->subHour());

        $this->actingAs($this->laura->user)->getJson("/api/v1/reservas/{$reserva->id}")
            ->assertJsonPath('data.vencida', true)
            ->assertJsonPath('data.acciones', ['rechazar']);

        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$reserva->id}/aceptar")
            ->assertConflict()
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'ya pasó'));
    }

    public function test_no_acepta_una_cita_que_se_cruza_con_otra_aceptada(): void
    {
        // Aceptada de 10:00 a 11:00.
        $this->reserva(EstadoReserva::Aceptada, $this->manana(10));
        $cruzada = $this->reserva(fecha: $this->manana(10, 30));
        $antes = $this->reserva(fecha: $this->manana(9, 30));
        $justoDespues = $this->reserva(fecha: $this->manana(11));

        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$cruzada->id}/aceptar")
            ->assertConflict()
            ->assertJsonPath('message', 'Esta cita se cruza con otra que ya aceptaste.');
        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$antes->id}/aceptar")
            ->assertConflict();

        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$justoDespues->id}/aceptar")
            ->assertOk();
    }

    public function test_las_citas_de_otra_profesional_no_cuentan_como_cruce(): void
    {
        $this->reserva(EstadoReserva::Aceptada, $this->manana(10), $this->profesional());
        $this->reserva(EstadoReserva::Cancelada, $this->manana(10));
        $reserva = $this->reserva(fecha: $this->manana(10));

        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$reserva->id}/aceptar")->assertOk();
    }

    // --- Rechazar ---

    public function test_rechaza_solicitadas_con_motivo_opcional(): void
    {
        $reserva = $this->reserva();

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$reserva->id}/rechazar", ['motivo' => 'No tengo disponibilidad ese día'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'rechazada')
            ->assertJsonPath('data.motivo', 'No tengo disponibilidad ese día')
            ->assertJsonPath('data.acciones', []);

        $aceptada = $this->reserva(EstadoReserva::Aceptada);
        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$aceptada->id}/rechazar")->assertConflict();
    }

    // --- Cancelar ---

    public function test_la_clienta_cancela_solicitadas_y_aceptadas(): void
    {
        $aceptada = $this->reserva(EstadoReserva::Aceptada);

        $this->actingAs($this->clienta)->postJson("/api/v1/reservas/{$aceptada->id}/cancelar")
            ->assertOk()
            ->assertJsonPath('data.estado', 'cancelada')
            ->assertJsonPath('data.cancelada_por', 'cliente');

        $completada = $this->reserva(EstadoReserva::Completada);
        $this->actingAs($this->clienta)->postJson("/api/v1/reservas/{$completada->id}/cancelar")
            ->assertConflict()
            ->assertJsonPath('message', 'Esta cita ya no se puede cancelar.');
    }

    public function test_la_profesional_cancela_aceptadas_solo_con_motivo(): void
    {
        $aceptada = $this->reserva(EstadoReserva::Aceptada);

        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$aceptada->id}/cancelar")
            ->assertConflict();
        $this->assertSame(EstadoReserva::Aceptada, $aceptada->fresh()->estado);

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$aceptada->id}/cancelar", ['motivo' => 'Tuve una calamidad'])
            ->assertOk()
            ->assertJsonPath('data.cancelada_por', 'profesional')
            ->assertJsonPath('data.motivo', 'Tuve una calamidad');

        $solicitada = $this->reserva();
        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$solicitada->id}/cancelar", ['motivo' => 'x'])
            ->assertConflict();
    }

    public function test_nadie_ajeno_cancela_una_cita(): void
    {
        $reserva = $this->reserva();

        $this->actingAs(User::factory()->create())->postJson("/api/v1/reservas/{$reserva->id}/cancelar")->assertForbidden();
        $this->actingAs($this->profesional()->user)
            ->postJson("/api/v1/reservas/{$reserva->id}/cancelar", ['motivo' => 'x'])
            ->assertForbidden();

        $this->assertSame(EstadoReserva::Solicitada, $reserva->fresh()->estado);
    }

    // --- Completar ---

    public function test_la_profesional_completa_con_pago_y_el_servidor_calcula_la_comision(): void
    {
        config(['belleza.comision_porcentaje' => 15]);
        $reserva = $this->reserva(EstadoReserva::Aceptada, now()->subHours(2));

        $this->actingAs($this->laura->user)->getJson("/api/v1/reservas/{$reserva->id}")
            ->assertJsonPath('data.acciones', ['completar', 'cancelar']);

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$reserva->id}/completar", [
                'metodo_pago' => 'nequi',
                'valor_pagado' => 32500,
                'comision' => 0,
                'estado' => 'cancelada',
            ])
            ->assertOk()
            ->assertJsonPath('data.estado', 'completada')
            ->assertJsonPath('data.metodo_pago', 'nequi')
            ->assertJsonPath('data.valor_pagado', 32500)
            ->assertJsonPath('data.comision', 4875)
            ->assertJsonPath('data.acciones', []);

        $reserva->refresh();
        $this->assertSame(MetodoPago::Nequi, $reserva->metodo_pago);
        $this->assertNotNull($reserva->completada_at);

        // La clienta no ve la comisión.
        $this->actingAs($this->clienta)->getJson("/api/v1/reservas/{$reserva->id}")
            ->assertJsonPath('data.valor_pagado', 32500)
            ->assertJsonMissingPath('data.comision');
    }

    public function test_solo_se_completan_citas_aceptadas_que_ya_empezaron(): void
    {
        $pago = ['metodo_pago' => 'efectivo', 'valor_pagado' => 30000];

        $futura = $this->reserva(EstadoReserva::Aceptada);
        $this->actingAs($this->laura->user)->getJson("/api/v1/reservas/{$futura->id}")
            ->assertJsonPath('data.acciones', ['cancelar']);
        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$futura->id}/completar", $pago)
            ->assertConflict()
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'aún no ha empezado'));

        $solicitada = $this->reserva(fecha: now()->subHour());
        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$solicitada->id}/completar", $pago)
            ->assertConflict();

        $pasada = $this->reserva(EstadoReserva::Aceptada, now()->subHour());
        $this->actingAs($this->clienta)->postJson("/api/v1/reservas/{$pasada->id}/completar", $pago)->assertForbidden();
        $this->actingAs($this->profesional()->user)->postJson("/api/v1/reservas/{$pasada->id}/completar", $pago)->assertForbidden();
        $this->assertSame(EstadoReserva::Aceptada, $pasada->fresh()->estado);
    }

    public function test_valida_metodo_y_valor_del_pago(): void
    {
        $reserva = $this->reserva(EstadoReserva::Aceptada, now()->subHour());

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$reserva->id}/completar", ['metodo_pago' => 'bitcoin', 'valor_pagado' => 0])
            ->assertUnprocessable()
            ->assertJsonPath('errors.metodo_pago.0', 'Elige cómo te pagaron.')
            ->assertJsonValidationErrors('valor_pagado');

        $this->assertSame(EstadoReserva::Aceptada, $reserva->fresh()->estado);
    }

    // --- Calificar ---

    public function test_la_clienta_califica_una_vez_y_se_recalcula_el_promedio(): void
    {
        $primera = $this->reserva(EstadoReserva::Completada, now()->subDays(2));
        $segunda = $this->reserva(EstadoReserva::Completada, now()->subDay());

        $this->actingAs($this->clienta)->getJson("/api/v1/reservas/{$primera->id}")
            ->assertJsonPath('data.acciones', ['calificar'])
            ->assertJsonPath('data.calificacion', null);

        $this->actingAs($this->clienta)
            ->postJson("/api/v1/reservas/{$primera->id}/calificar", ['estrellas' => 5, 'comentario' => 'Excelente, muy puntual'])
            ->assertOk()
            ->assertJsonPath('data.calificacion.estrellas', 5)
            ->assertJsonPath('data.calificacion.comentario', 'Excelente, muy puntual')
            ->assertJsonPath('data.acciones', []);

        $this->actingAs($this->clienta)
            ->postJson("/api/v1/reservas/{$segunda->id}/calificar", ['estrellas' => 4])
            ->assertOk();

        $this->laura->refresh();
        $this->assertSame('4.50', $this->laura->calificacion_promedio);
        $this->assertSame(2, $this->laura->total_calificaciones);

        $this->actingAs($this->clienta)
            ->postJson("/api/v1/reservas/{$primera->id}/calificar", ['estrellas' => 1])
            ->assertConflict()
            ->assertJsonPath('message', 'Ya calificaste esta cita.');
        $this->assertSame(2, Calificacion::count());

        // La opinión aparece en el perfil público.
        $this->actingAs($this->clienta)->getJson("/api/v1/profesionales/{$this->laura->id}")
            ->assertJsonFragment(['comentario' => 'Excelente, muy puntual']);
    }

    public function test_solo_la_clienta_califica_citas_completadas(): void
    {
        $aceptada = $this->reserva(EstadoReserva::Aceptada, now()->subHour());
        $this->actingAs($this->clienta)->postJson("/api/v1/reservas/{$aceptada->id}/calificar", ['estrellas' => 5])
            ->assertConflict()
            ->assertJsonPath('message', 'Solo se pueden calificar citas completadas.');

        $completada = $this->reserva(EstadoReserva::Completada, now()->subHour());
        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$completada->id}/calificar", ['estrellas' => 5])
            ->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson("/api/v1/reservas/{$completada->id}/calificar", ['estrellas' => 5])
            ->assertForbidden();

        $this->actingAs($this->clienta)->postJson("/api/v1/reservas/{$completada->id}/calificar", ['estrellas' => 6])
            ->assertUnprocessable()
            ->assertJsonPath('errors.estrellas.0', 'Elige de 1 a 5 estrellas.');

        $this->assertSame(0, Calificacion::count());
    }
}
