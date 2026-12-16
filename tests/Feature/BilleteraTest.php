<?php

namespace Tests\Feature;

use App\Enums\EstadoRecarga;
use App\Enums\EstadoReserva;
use App\Enums\TipoMovimiento;
use App\Filament\Resources\Profesionales\Pages\EditProfesional;
use App\Filament\Resources\Profesionales\Pages\ListProfesionales;
use App\Filament\Resources\Profesionales\RelationManagers\MovimientosRelationManager;
use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Profesional;
use App\Models\Recarga;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Zona;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Saldo prepagado de las profesionales (plan, sección 6). */
class BilleteraTest extends TestCase
{
    use RefreshDatabase;

    private const EVENTOS = 'test_events_secreto';

    private Servicio $manicura;

    private Zona $centro;

    private User $clienta;

    private Profesional $laura;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'belleza.comision_porcentaje' => 15,
            'services.wompi.public_key' => 'pub_test_llave',
            'services.wompi.integrity_secret' => 'test_integrity_secreto',
            'services.wompi.events_secret' => self::EVENTOS,
            'services.wompi.redirect_url' => 'https://api.test/recarga-lista',
        ]);

        $unas = Categoria::create(['nombre' => 'Uñas', 'slug' => 'unas']);
        $this->manicura = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Manicura', 'duracion_minutos' => 60, 'precio_referencia' => 25000]);
        $this->centro = Zona::create(['nombre' => 'Centro']);
        $this->clienta = User::factory()->create();
        $this->laura = $this->profesional();
    }

    private function profesional(int $saldo = 0): Profesional
    {
        $user = User::factory()->profesional()->create();
        $profesional = Profesional::create(['user_id' => $user->id]);
        $profesional->forceFill(['verificada' => true, 'saldo' => $saldo])->save();
        $profesional->zonas()->attach($this->centro);
        $profesional->servicios()->attach($this->manicura, ['precio' => 30000]);

        return $profesional;
    }

    private function conSaldo(int $saldo): void
    {
        $this->laura->forceFill(['saldo' => $saldo])->save();
    }

    private function reserva(int $hora = 10, EstadoReserva $estado = EstadoReserva::Solicitada, ?CarbonInterface $fecha = null): Reserva
    {
        $reserva = Reserva::create([
            'cliente_id' => $this->clienta->id,
            'profesional_id' => $this->laura->id,
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => $fecha ?? now()->addDay()->setTime($hora, 0),
            'duracion_minutos' => 60,
            'precio' => 30000,
            'direccion' => 'Calle 10 # 5-20',
        ]);
        $reserva->forceFill(['estado' => $estado])->save();

        return $reserva;
    }

    private function aceptar(Reserva $reserva)
    {
        return $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$reserva->id}/aceptar");
    }

    private function billetera()
    {
        return $this->actingAs($this->laura->user)->getJson('/api/v1/billetera');
    }

    /** Evento firmado como lo envía Wompi. */
    private function eventoWompi(Recarga $recarga, string $estado = 'APPROVED', ?int $centavos = null, ?string $secreto = null): array
    {
        $transaccion = [
            'id' => '1234-1610641025-49201',
            'amount_in_cents' => $centavos ?? $recarga->monto * 100,
            'reference' => $recarga->referencia,
            'currency' => 'COP',
            'payment_method_type' => 'NEQUI',
            'status' => $estado,
        ];
        $timestamp = 1734361200;
        $checksum = hash('sha256', $transaccion['id'].$transaccion['status'].$transaccion['amount_in_cents'].$timestamp.($secreto ?? self::EVENTOS));

        return [
            'event' => 'transaction.updated',
            'data' => ['transaction' => $transaccion],
            'environment' => 'test',
            'signature' => [
                'properties' => ['transaction.id', 'transaction.status', 'transaction.amount_in_cents'],
                'checksum' => $checksum,
            ],
            'timestamp' => $timestamp,
            'sent_at' => now()->toIso8601String(),
        ];
    }

    // --- Separar al aceptar, cobrar al completar ---

    public function test_sin_saldo_no_acepta_citas(): void
    {
        $reserva = $this->reserva();

        $this->aceptar($reserva)
            ->assertConflict()
            ->assertJsonPath('message', 'Recarga tu saldo para tomar este servicio: la comisión es $4.500 y tienes $0 disponibles.');

        $this->assertSame(EstadoReserva::Solicitada, $reserva->fresh()->estado);
    }

    public function test_al_aceptar_se_separa_la_comision_del_saldo(): void
    {
        $this->conSaldo(20000);

        $this->aceptar($this->reserva())->assertOk();

        $this->billetera()->assertOk()
            ->assertJsonPath('data.saldo', 20000)
            ->assertJsonPath('data.separado', 4500)
            ->assertJsonPath('data.disponible', 15500);
        // Separar no es un movimiento: el saldo no cambia hasta completar.
        $this->assertSame(0, $this->laura->movimientos()->count());
    }

    public function test_lo_separado_no_se_puede_usar_en_otra_cita(): void
    {
        $this->conSaldo(5000);

        $this->aceptar($this->reserva(10))->assertOk();
        $this->aceptar($this->reserva(14))
            ->assertConflict()
            ->assertJsonPath('message', 'Recarga tu saldo para tomar este servicio: la comisión es $4.500 y tienes $500 disponibles.');
    }

    public function test_al_completar_se_cobra_lo_separado_aunque_reporte_otro_valor(): void
    {
        $this->conSaldo(20000);
        $reserva = $this->reserva(fecha: now()->addHour());
        $this->aceptar($reserva)->assertOk();
        $this->travel(2)->hours();

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$reserva->id}/completar", ['metodo_pago' => 'efectivo', 'valor_pagado' => 20000])
            ->assertOk()
            ->assertJsonPath('data.comision', 4500);

        $this->billetera()
            ->assertJsonPath('data.saldo', 15500)
            ->assertJsonPath('data.separado', 0)
            ->assertJsonPath('data.disponible', 15500)
            ->assertJsonPath('data.movimientos.0.tipo', 'comision')
            ->assertJsonPath('data.movimientos.0.monto', -4500)
            ->assertJsonPath('data.movimientos.0.saldo_despues', 15500);
    }

    public function test_si_se_cancela_lo_separado_vuelve_a_estar_disponible(): void
    {
        $this->conSaldo(20000);
        $reserva = $this->reserva();
        $this->aceptar($reserva)->assertOk();

        $this->actingAs($this->clienta)->postJson("/api/v1/reservas/{$reserva->id}/cancelar")->assertOk();

        $this->billetera()
            ->assertJsonPath('data.saldo', 20000)
            ->assertJsonPath('data.separado', 0)
            ->assertJsonPath('data.disponible', 20000);
    }

    // --- Pedidos abiertos ---

    private function pedido(int $precio = 30000): Pedido
    {
        $this->actingAs($this->clienta)->postJson('/api/v1/pedidos', [
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => now()->addDay()->setTime(10, 0)->toIso8601String(),
            'precio_ofrecido' => $precio,
            'direccion' => 'Calle 10 # 5-20',
            'latitud' => 7.89,
            'longitud' => -72.5,
        ])->assertCreated();

        return Pedido::latest('id')->firstOrFail();
    }

    public function test_sin_saldo_no_oferta_y_ve_la_comision_del_pedido(): void
    {
        $pedido = $this->pedido(40000);

        $this->actingAs($this->laura->user)->getJson('/api/v1/pedidos')
            ->assertJsonPath('data.0.comision', 6000);

        $this->actingAs($this->laura->user)->postJson("/api/v1/pedidos/{$pedido->id}/ofertas", ['precio' => 40000])
            ->assertConflict()
            ->assertJsonPath('message', 'Recarga tu saldo para tomar este servicio: la comisión es $6.000 y tienes $0 disponibles.');
    }

    public function test_al_elegir_una_oferta_se_separa_la_comision_de_su_precio(): void
    {
        $this->conSaldo(10000);
        $pedido = $this->pedido();
        $this->actingAs($this->laura->user)->postJson("/api/v1/pedidos/{$pedido->id}/ofertas", ['precio' => 36000])->assertCreated();
        $oferta = $pedido->ofertas()->firstOrFail();

        $this->actingAs($this->clienta)->postJson("/api/v1/pedidos/{$pedido->id}/ofertas/{$oferta->id}/elegir")->assertCreated();

        $this->assertSame(5400, Reserva::firstOrFail()->comision_separada);
        $this->billetera()->assertJsonPath('data.disponible', 4600);
    }

    public function test_no_se_elige_a_quien_ya_no_tiene_saldo(): void
    {
        $this->conSaldo(5000);
        $pedido = $this->pedido();
        $this->actingAs($this->laura->user)->postJson("/api/v1/pedidos/{$pedido->id}/ofertas", ['precio' => 30000])->assertCreated();
        $oferta = $pedido->ofertas()->firstOrFail();
        // Mientras tanto aceptó otra cita y lo separó.
        $this->aceptar($this->reserva(16))->assertOk();

        $this->actingAs($this->clienta)->postJson("/api/v1/pedidos/{$pedido->id}/ofertas/{$oferta->id}/elegir")
            ->assertConflict()
            ->assertJsonPath('message', 'Esta profesional ya no está disponible a esa hora. Elige otra oferta.');
    }

    // --- Recargas por Wompi ---

    public function test_la_recarga_devuelve_el_enlace_de_wompi_firmado(): void
    {
        $respuesta = $this->actingAs($this->laura->user)->postJson('/api/v1/billetera/recargas', ['monto' => 50000]);

        $respuesta->assertCreated()
            ->assertJsonPath('data.monto', 50000)
            ->assertJsonPath('data.estado', 'pendiente');

        $recarga = Recarga::firstOrFail();
        parse_str(parse_url($respuesta->json('data.url_pago'), PHP_URL_QUERY), $query);
        $this->assertStringStartsWith('https://checkout.wompi.co/p/?', $respuesta->json('data.url_pago'));
        $this->assertSame('pub_test_llave', $query['public-key']);
        $this->assertSame('5000000', $query['amount-in-cents']);
        $this->assertSame($recarga->referencia, $query['reference']);
        $this->assertSame(
            hash('sha256', $recarga->referencia.'5000000COPtest_integrity_secreto'),
            $query['signature:integrity'],
        );
    }

    public function test_valida_el_monto_y_que_sea_profesional(): void
    {
        $this->actingAs($this->laura->user)->postJson('/api/v1/billetera/recargas', ['monto' => 5000])
            ->assertJsonValidationErrors(['monto' => 'La recarga mínima es $10.000.']);
        $this->actingAs($this->clienta)->postJson('/api/v1/billetera/recargas', ['monto' => 50000])->assertForbidden();
        $this->actingAs($this->clienta)->getJson('/api/v1/billetera')->assertForbidden();
    }

    public function test_sin_llaves_de_wompi_no_hay_recargas_en_linea(): void
    {
        config(['services.wompi.public_key' => null]);

        $this->billetera()->assertJsonPath('data.recargas_en_linea', false);
        $this->actingAs($this->laura->user)->postJson('/api/v1/billetera/recargas', ['monto' => 50000])
            ->assertConflict();
    }

    public function test_el_evento_aprobado_suma_el_saldo_una_sola_vez(): void
    {
        $this->actingAs($this->laura->user)->postJson('/api/v1/billetera/recargas', ['monto' => 50000])->assertCreated();
        $recarga = Recarga::firstOrFail();
        $evento = $this->eventoWompi($recarga);

        $this->postJson('/api/v1/webhooks/wompi', $evento)->assertOk();
        // Wompi reintenta: el mismo evento no suma dos veces.
        $this->postJson('/api/v1/webhooks/wompi', $evento)->assertOk();

        $recarga->refresh();
        $this->assertSame(EstadoRecarga::Aprobada, $recarga->estado);
        $this->assertSame('NEQUI', $recarga->metodo);
        $this->assertSame(50000, $this->laura->fresh()->saldo);
        $this->assertSame(1, $this->laura->movimientos()->where('tipo', TipoMovimiento::Recarga)->count());

        $this->actingAs($this->laura->user)->getJson("/api/v1/billetera/recargas/{$recarga->id}")
            ->assertJsonPath('data.estado', 'aprobada');
    }

    public function test_el_webhook_rechaza_firmas_falsas_y_montos_cambiados(): void
    {
        $this->actingAs($this->laura->user)->postJson('/api/v1/billetera/recargas', ['monto' => 50000])->assertCreated();
        $recarga = Recarga::firstOrFail();

        $this->postJson('/api/v1/webhooks/wompi', $this->eventoWompi($recarga, secreto: 'otro'))->assertUnauthorized();
        $this->postJson('/api/v1/webhooks/wompi', $this->eventoWompi($recarga, centavos: 100))->assertOk();

        $this->assertSame(EstadoRecarga::Pendiente, $recarga->fresh()->estado);
        $this->assertSame(0, $this->laura->fresh()->saldo);
    }

    public function test_el_pago_rechazado_cierra_la_recarga_sin_saldo(): void
    {
        $this->actingAs($this->laura->user)->postJson('/api/v1/billetera/recargas', ['monto' => 50000])->assertCreated();
        $recarga = Recarga::firstOrFail();

        $this->postJson('/api/v1/webhooks/wompi', $this->eventoWompi($recarga, 'DECLINED'))->assertOk();

        $this->assertSame(EstadoRecarga::Rechazada, $recarga->fresh()->estado);
        $this->assertSame(0, $this->laura->fresh()->saldo);
    }

    public function test_cada_profesional_ve_solo_sus_recargas(): void
    {
        $this->actingAs($this->laura->user)->postJson('/api/v1/billetera/recargas', ['monto' => 50000])->assertCreated();
        $recarga = Recarga::firstOrFail();

        $this->actingAs($this->profesional()->user)->getJson("/api/v1/billetera/recargas/{$recarga->id}")->assertNotFound();
    }

    // --- Panel ---

    public function test_el_admin_recarga_en_persona_y_ajusta_el_saldo(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(ListProfesionales::class)
            ->callTableAction('recargar', $this->laura, ['monto' => 30000, 'metodo' => 'efectivo'])
            ->assertHasNoTableActionErrors();

        Livewire::test(MovimientosRelationManager::class, ['ownerRecord' => $this->laura, 'pageClass' => EditProfesional::class])
            ->callTableAction('ajustar', data: ['monto' => -2000, 'motivo' => 'Cobro de una cita por fuera'])
            ->assertHasNoTableActionErrors()
            ->assertCanSeeTableRecords($this->laura->movimientos);

        $this->assertSame(28000, $this->laura->fresh()->saldo);
        $recarga = Recarga::firstOrFail();
        $this->assertSame('efectivo', $recarga->metodo);
        $this->assertSame($admin->id, $recarga->registrada_por);
        $this->assertSame(
            ['ajuste', 'recarga'],
            $this->laura->movimientos()->pluck('tipo')->map->value->all(),
        );
    }
}
