<?php

namespace Tests\Feature;

use App\Enums\EstadoReserva;
use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Profesional;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Zona;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pedidos abiertos con tarifa propuesta (plan, sección 5). */
class PedidosTest extends TestCase
{
    use RefreshDatabase;

    private Servicio $manicura;

    private Servicio $corte;

    private Zona $centro;

    private Zona $caobos;

    private User $clienta;

    private Profesional $laura;

    private Profesional $diana;

    protected function setUp(): void
    {
        parent::setUp();

        $unas = Categoria::create(['nombre' => 'Uñas', 'slug' => 'unas']);
        $this->manicura = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Manicura', 'duracion_minutos' => 60, 'precio_referencia' => 25000]);
        $this->corte = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Corte', 'duracion_minutos' => 30, 'precio_referencia' => 20000]);
        $this->centro = Zona::create(['nombre' => 'Centro']);
        $this->caobos = Zona::create(['nombre' => 'Caobos']);
        $this->clienta = User::factory()->create(['name' => 'Ana María Pérez', 'telefono' => '573001112233']);
        $this->laura = $this->profesional(latitud: 7.8890, longitud: -72.4967);
        $this->diana = $this->profesional();
    }

    private function profesional(?Zona $zona = null, ?Servicio $servicio = null, ?float $latitud = null, ?float $longitud = null): Profesional
    {
        $user = User::factory()->profesional()->create();
        $profesional = Profesional::create(['user_id' => $user->id, 'latitud' => $latitud, 'longitud' => $longitud]);
        // Con saldo de sobra: las pruebas del saldo están en BilleteraTest.
        $profesional->forceFill(['verificada' => true, 'saldo' => 100000])->save();
        $profesional->zonas()->attach($zona ?? $this->centro);
        $profesional->servicios()->attach($servicio ?? $this->manicura, ['precio' => 30000]);

        return $profesional;
    }

    private function manana(int $hora = 10): CarbonInterface
    {
        return now()->addDay()->setTime($hora, 0);
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => $this->manana()->toIso8601String(),
            'precio_ofrecido' => 28000,
            'direccion' => 'Calle 10 # 5-20, apto 301',
            'latitud' => 7.8939,
            'longitud' => -72.5078,
            'notas' => 'Uñas cortas, color nude',
        ], $cambios);
    }

    private function publicar(array $cambios = []): Pedido
    {
        $this->actingAs($this->clienta)->postJson('/api/v1/pedidos', $this->datos($cambios))->assertCreated();

        return Pedido::latest('id')->firstOrFail();
    }

    private function ofertar(Pedido $pedido, Profesional $profesional, int $precio)
    {
        return $this->actingAs($profesional->user)->postJson("/api/v1/pedidos/{$pedido->id}/ofertas", ['precio' => $precio]);
    }

    public function test_la_clienta_publica_un_pedido_con_precio_y_vencimiento_del_servidor(): void
    {
        // Sin microsegundos: la base de datos guarda la hora al segundo.
        $this->freezeSecond();
        $respuesta = $this->actingAs($this->clienta)->postJson('/api/v1/pedidos', $this->datos());

        $respuesta->assertCreated()
            ->assertJsonPath('data.estado', 'abierto')
            ->assertJsonPath('data.precio_base', 25000)
            ->assertJsonPath('data.precio_ofrecido', 28000)
            ->assertJsonPath('data.duracion_minutos', 60)
            ->assertJsonPath('data.direccion', 'Calle 10 # 5-20, apto 301')
            ->assertJsonPath('data.ofertas', []);

        $pedido = Pedido::firstOrFail();
        // Mañana a las 10: vence 24 h después de publicado, que es antes que 30 min antes del servicio.
        $this->assertTrue($pedido->expira_at->equalTo(
            $this->manana()->subMinutes(30)->min(now()->addHours(24))
        ));
    }

    public function test_un_pedido_pronto_vence_media_hora_antes_del_servicio(): void
    {
        $fecha = now()->addHour()->startOfMinute();
        $pedido = $this->publicar(['fecha_hora' => $fecha->toIso8601String()]);

        $this->assertTrue($pedido->expira_at->equalTo($fecha->copy()->subMinutes(30)));
    }

    public function test_no_se_puede_ofrecer_menos_del_precio_base(): void
    {
        $this->actingAs($this->clienta)
            ->postJson('/api/v1/pedidos', $this->datos(['precio_ofrecido' => 20000]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['precio_ofrecido' => 'El precio mínimo de este servicio es $25.000.']);
    }

    public function test_pide_el_punto_en_el_mapa_y_anticipacion_minima(): void
    {
        $this->actingAs($this->clienta)
            ->postJson('/api/v1/pedidos', $this->datos([
                'latitud' => null,
                'longitud' => null,
                'fecha_hora' => now()->addMinutes(20)->toIso8601String(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitud', 'fecha_hora']);
    }

    public function test_maximo_dos_pedidos_abiertos_a_la_vez(): void
    {
        $this->publicar();
        $this->publicar();

        $this->actingAs($this->clienta)
            ->postJson('/api/v1/pedidos', $this->datos())
            ->assertConflict();
    }

    public function test_solo_las_clientas_publican(): void
    {
        $this->actingAs($this->laura->user)
            ->postJson('/api/v1/pedidos', $this->datos())
            ->assertForbidden();
    }

    public function test_la_profesional_ve_solo_los_pedidos_de_sus_servicios_y_zonas_sin_datos_privados(): void
    {
        $pedido = $this->publicar();
        $this->publicar(['zona_id' => $this->caobos->id]);
        $otro = User::factory()->create();
        $this->actingAs($otro)->postJson('/api/v1/pedidos', $this->datos([
            'servicio_id' => $this->corte->id,
            'precio_ofrecido' => 20000,
        ]))->assertCreated();

        $respuesta = $this->actingAs($this->laura->user)->getJson('/api/v1/pedidos');

        $respuesta->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pedido->id)
            ->assertJsonPath('data.0.cliente.nombre', 'Ana')
            ->assertJsonPath('data.0.mi_oferta', null)
            ->assertJsonPath('data.0.distancia_km', 2)
            ->assertJsonMissingPath('data.0.direccion')
            ->assertJsonMissingPath('data.0.ubicacion')
            ->assertJsonMissingPath('data.0.ofertas');
        $this->assertStringNotContainsString('573001112233', $respuesta->getContent());
    }

    public function test_la_profesional_acepta_o_contraoferta_una_sola_vez(): void
    {
        $pedido = $this->publicar();

        $this->ofertar($pedido, $this->laura, 28000)
            ->assertCreated()
            ->assertJsonPath('data.mi_oferta.precio', 28000)
            ->assertJsonPath('data.mi_oferta.estado', 'pendiente');
        $this->ofertar($pedido, $this->laura, 35000)
            ->assertConflict()
            ->assertJsonPath('message', 'Ya enviaste tu oferta para este pedido.');

        $this->ofertar($pedido, $this->diana, 27000)
            ->assertConflict()
            ->assertJsonPath('message', 'Tu precio no puede ser menor al que ofrece la clienta.');
        $this->ofertar($pedido, $this->diana, 32000)->assertCreated();

        $this->actingAs($this->clienta)->getJson("/api/v1/pedidos/{$pedido->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.ofertas')
            ->assertJsonPath('data.ofertas.0.precio', 28000)
            ->assertJsonPath('data.ofertas.0.contraoferta', false)
            ->assertJsonPath('data.ofertas.0.profesional.distancia_km', 2)
            ->assertJsonPath('data.ofertas.1.precio', 32000)
            ->assertJsonPath('data.ofertas.1.contraoferta', true)
            ->assertJsonMissingPath('data.ofertas.0.profesional.telefono');
    }

    public function test_no_puede_ofertar_quien_no_atiende_la_zona_o_no_esta_verificada(): void
    {
        $pedido = $this->publicar();
        $otraZona = $this->profesional(zona: $this->caobos);
        $sinVerificar = $this->profesional();
        $sinVerificar->forceFill(['verificada' => false])->save();

        $this->ofertar($pedido, $otraZona, 28000)->assertForbidden();
        $this->ofertar($pedido, $sinVerificar, 28000)->assertForbidden();
        $this->actingAs($otraZona->user)->getJson("/api/v1/pedidos/{$pedido->id}")->assertNotFound();
    }

    public function test_no_puede_ofertar_si_ya_tiene_una_cita_a_esa_hora(): void
    {
        $pedido = $this->publicar();
        $cita = Reserva::create([
            'cliente_id' => User::factory()->create()->id,
            'profesional_id' => $this->laura->id,
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => $this->manana()->addMinutes(30),
            'duracion_minutos' => 60,
            'precio' => 30000,
            'direccion' => 'Otra',
        ]);
        $cita->forceFill(['estado' => EstadoReserva::Aceptada])->save();

        $this->ofertar($pedido, $this->laura, 28000)
            ->assertConflict()
            ->assertJsonPath('message', 'Ya tienes una cita aceptada a esa hora.');
    }

    public function test_elegir_una_oferta_crea_la_reserva_aceptada_y_descarta_las_demas(): void
    {
        $pedido = $this->publicar();
        $this->ofertar($pedido, $this->laura, 28000)->assertCreated();
        $this->ofertar($pedido, $this->diana, 32000)->assertCreated();
        $ofertaDiana = $pedido->ofertas()->where('profesional_id', $this->diana->id)->firstOrFail();

        $respuesta = $this->actingAs($this->clienta)
            ->postJson("/api/v1/pedidos/{$pedido->id}/ofertas/{$ofertaDiana->id}/elegir");

        $respuesta->assertCreated()
            ->assertJsonPath('data.estado', 'aceptada')
            ->assertJsonPath('data.precio', 32000)
            ->assertJsonPath('data.profesional.id', $this->diana->id)
            ->assertJsonPath('data.direccion', 'Calle 10 # 5-20, apto 301');

        $reserva = Reserva::findOrFail($respuesta->json('data.id'));
        $this->assertSame(EstadoReserva::Aceptada, $reserva->estado);
        $this->assertSame(60, $reserva->duracion_minutos);
        $this->assertEqualsWithDelta(7.8939, $reserva->latitud, 0.0001);

        $this->actingAs($this->clienta)->getJson("/api/v1/pedidos/{$pedido->id}")
            ->assertJsonPath('data.estado', 'asignado')
            ->assertJsonPath('data.reserva_id', $reserva->id)
            ->assertJsonPath('data.ofertas.0.estado', 'descartada')
            ->assertJsonPath('data.ofertas.1.estado', 'elegida');

        // La profesional elegida ya ve la dirección en su cita.
        $this->actingAs($this->diana->user)->getJson("/api/v1/reservas/{$reserva->id}")
            ->assertOk()
            ->assertJsonPath('data.direccion', 'Calle 10 # 5-20, apto 301');

        // Ya no recibe más ofertas ni se puede volver a elegir.
        $otra = $this->profesional();
        $this->ofertar($pedido, $otra, 30000)->assertConflict();
        $this->actingAs($this->laura->user)->getJson('/api/v1/pedidos')->assertJsonCount(0, 'data');
    }

    public function test_solo_la_duena_del_pedido_elige_y_la_oferta_debe_ser_del_pedido(): void
    {
        $pedido = $this->publicar();
        $this->ofertar($pedido, $this->laura, 28000)->assertCreated();
        $oferta = $pedido->ofertas()->firstOrFail();

        $otraPedido = $this->publicar();

        $this->actingAs(User::factory()->create())
            ->postJson("/api/v1/pedidos/{$pedido->id}/ofertas/{$oferta->id}/elegir")
            ->assertForbidden();
        $this->actingAs($this->clienta)
            ->postJson("/api/v1/pedidos/{$otraPedido->id}/ofertas/{$oferta->id}/elegir")
            ->assertNotFound();
    }

    public function test_no_se_elige_a_una_profesional_que_quedo_ocupada(): void
    {
        $pedido = $this->publicar();
        $this->ofertar($pedido, $this->laura, 28000)->assertCreated();
        $oferta = $pedido->ofertas()->firstOrFail();
        $cita = Reserva::create([
            'cliente_id' => User::factory()->create()->id,
            'profesional_id' => $this->laura->id,
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => $this->manana(),
            'duracion_minutos' => 60,
            'precio' => 30000,
            'direccion' => 'Otra',
        ]);
        $cita->forceFill(['estado' => EstadoReserva::Aceptada])->save();

        $this->actingAs($this->clienta)
            ->postJson("/api/v1/pedidos/{$pedido->id}/ofertas/{$oferta->id}/elegir")
            ->assertConflict();
        $this->assertSame('abierto', $pedido->refresh()->estadoVisible());
    }

    public function test_la_clienta_sube_el_precio_o_cancela(): void
    {
        $pedido = $this->publicar();

        $this->actingAs($this->clienta)->postJson("/api/v1/pedidos/{$pedido->id}/precio", ['precio_ofrecido' => 27000])
            ->assertConflict();
        $this->actingAs($this->clienta)->postJson("/api/v1/pedidos/{$pedido->id}/precio", ['precio_ofrecido' => 33000])
            ->assertOk()
            ->assertJsonPath('data.precio_ofrecido', 33000);
        $this->actingAs($this->laura->user)->postJson("/api/v1/pedidos/{$pedido->id}/precio", ['precio_ofrecido' => 40000])
            ->assertForbidden();

        $this->actingAs($this->clienta)->postJson("/api/v1/pedidos/{$pedido->id}/cancelar")
            ->assertOk()
            ->assertJsonPath('data.estado', 'cancelado');
        $this->ofertar($pedido, $this->laura, 33000)->assertConflict();
    }

    public function test_un_pedido_vencido_no_recibe_ofertas(): void
    {
        $pedido = $this->publicar();
        $pedido->forceFill(['expira_at' => now()->subMinute()])->save();

        $this->actingAs($this->clienta)->getJson("/api/v1/pedidos/{$pedido->id}")
            ->assertJsonPath('data.estado', 'vencido');
        $this->ofertar($pedido, $this->laura, 28000)
            ->assertConflict()
            ->assertJsonPath('message', 'Este pedido ya no está disponible.');
        $this->actingAs($this->laura->user)->getJson('/api/v1/pedidos')->assertJsonCount(0, 'data');

        // Los vencidos no cuentan para el máximo de pedidos abiertos.
        $this->publicar();
        $this->publicar();
    }
}
