<?php

namespace Tests\Feature;

use App\Enums\EstadoReserva;
use App\Models\Categoria;
use App\Models\Profesional;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Zona;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mapa: punto de la cita, "voy en camino", seguimiento y búsqueda por cercanía. */
class UbicacionTest extends TestCase
{
    use RefreshDatabase;

    // Parque Santander, Cúcuta.
    private const CENTRO = ['latitud' => 7.8835, 'longitud' => -72.5050];

    private Servicio $manicura;

    private Zona $centro;

    private User $clienta;

    private Profesional $laura;

    protected function setUp(): void
    {
        parent::setUp();

        $unas = Categoria::create(['nombre' => 'Uñas', 'slug' => 'unas']);
        $this->manicura = Servicio::create(['categoria_id' => $unas->id, 'nombre' => 'Manicura', 'duracion_minutos' => 60]);
        $this->centro = Zona::create(['nombre' => 'Centro']);
        $this->clienta = User::factory()->create();
        $this->laura = $this->profesional('Laura');
    }

    private function profesional(string $nombre, ?array $ubicacion = null): Profesional
    {
        $user = User::factory()->profesional()->create(['name' => $nombre]);
        $profesional = Profesional::create(['user_id' => $user->id, ...($ubicacion ?? [])]);
        // Con saldo de sobra: las pruebas del saldo están en BilleteraTest.
        $profesional->forceFill(['verificada' => true, 'saldo' => 100000])->save();
        $profesional->zonas()->attach($this->centro);
        $profesional->servicios()->attach($this->manicura, ['precio' => 30000]);

        return $profesional;
    }

    private function reserva(EstadoReserva $estado, CarbonInterface $fecha): Reserva
    {
        $reserva = Reserva::create([
            'cliente_id' => $this->clienta->id,
            'profesional_id' => $this->laura->id,
            'servicio_id' => $this->manicura->id,
            'zona_id' => $this->centro->id,
            'fecha_hora' => $fecha,
            'duracion_minutos' => 60,
            'precio' => 30000,
            'direccion' => 'Calle 10 # 5-20',
            ...self::CENTRO,
        ]);
        $reserva->forceFill(['estado' => $estado])->save();

        return $reserva;
    }

    // --- Punto de la cita ---

    public function test_la_clienta_marca_su_ubicacion_y_la_profesional_la_ve_al_aceptar(): void
    {
        $id = $this->actingAs($this->clienta)
            ->postJson('/api/v1/reservas', [
                'profesional_id' => $this->laura->id,
                'servicio_id' => $this->manicura->id,
                'zona_id' => $this->centro->id,
                'fecha_hora' => now()->addDay()->setTime(10, 0)->toIso8601String(),
                'direccion' => 'Calle 10 # 5-20',
                ...self::CENTRO,
            ])
            ->assertCreated()
            ->assertJsonPath('data.ubicacion', self::CENTRO)
            ->json('data.id');

        $this->actingAs($this->laura->user)
            ->getJson("/api/v1/reservas/$id")
            ->assertOk()
            ->assertJsonMissingPath('data.ubicacion');

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/$id/aceptar")
            ->assertOk()
            ->assertJsonPath('data.ubicacion', self::CENTRO);
    }

    public function test_latitud_y_longitud_van_juntas(): void
    {
        $this->actingAs($this->clienta)
            ->postJson('/api/v1/reservas', [
                'profesional_id' => $this->laura->id,
                'servicio_id' => $this->manicura->id,
                'zona_id' => $this->centro->id,
                'fecha_hora' => now()->addDay()->toIso8601String(),
                'direccion' => 'Calle 10 # 5-20',
                'latitud' => 7.88,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.longitud.0', 'La ubicación no es válida.');
    }

    // --- En camino y seguimiento ---

    public function test_en_camino_solo_desde_unas_horas_antes(): void
    {
        $manana = $this->reserva(EstadoReserva::Aceptada, now()->addDay());
        $enUnaHora = $this->reserva(EstadoReserva::Aceptada, now()->addHour());

        $this->actingAs($this->laura->user)
            ->getJson("/api/v1/reservas/{$manana->id}")
            ->assertJsonPath('data.acciones', ['cancelar']);

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$manana->id}/en-camino")
            ->assertConflict()
            ->assertJsonPath('message', 'Puedes avisar que vas en camino desde 3 horas antes de la cita y hasta la hora en que termina.');

        $this->actingAs($this->laura->user)
            ->getJson("/api/v1/reservas/{$enUnaHora->id}")
            ->assertJsonPath('data.acciones', ['en_camino', 'cancelar']);
    }

    public function test_la_clienta_sigue_a_la_profesional_en_camino(): void
    {
        $this->freezeSecond();
        $reserva = $this->reserva(EstadoReserva::Aceptada, now()->addHour());

        $this->actingAs($this->clienta)
            ->getJson("/api/v1/reservas/{$reserva->id}")
            ->assertJsonMissingPath('data.seguimiento');

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$reserva->id}/en-camino", ['latitud' => 7.90, 'longitud' => -72.50])
            ->assertOk()
            ->assertJsonPath('data.acciones', ['cancelar'])
            ->assertJsonPath('data.seguimiento.latitud', 7.9);

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$reserva->id}/ubicacion", ['latitud' => 7.89, 'longitud' => -72.505])
            ->assertOk();

        $this->actingAs($this->clienta)
            ->getJson("/api/v1/reservas/{$reserva->id}")
            ->assertJsonPath('data.estado', 'aceptada')
            ->assertJsonPath('data.seguimiento.latitud', 7.89)
            ->assertJsonPath('data.seguimiento.longitud', -72.505)
            ->assertJsonPath('data.seguimiento.en_camino_at', now()->toIso8601String());
    }

    public function test_solo_la_profesional_de_la_cita_envia_ubicacion_y_estando_en_camino(): void
    {
        $reserva = $this->reserva(EstadoReserva::Aceptada, now()->addHour());
        $otra = $this->profesional('Otra');

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$reserva->id}/ubicacion", self::CENTRO)
            ->assertConflict()
            ->assertJsonPath('message', 'Esta cita ya no está en camino.');

        $this->actingAs($this->laura->user)->postJson("/api/v1/reservas/{$reserva->id}/en-camino")->assertOk();

        $this->actingAs($otra->user)->postJson("/api/v1/reservas/{$reserva->id}/ubicacion", self::CENTRO)->assertForbidden();
        $this->actingAs($this->clienta)->postJson("/api/v1/reservas/{$reserva->id}/ubicacion", self::CENTRO)->assertForbidden();
        $this->actingAs($this->clienta)->postJson("/api/v1/reservas/{$reserva->id}/en-camino")->assertForbidden();

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$reserva->id}/ubicacion", ['latitud' => 120, 'longitud' => -72.5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('latitud');
    }

    public function test_al_completar_o_cancelar_se_borra_la_ubicacion_de_la_profesional(): void
    {
        $completada = $this->reserva(EstadoReserva::Aceptada, now()->subMinutes(10));
        $cancelada = $this->reserva(EstadoReserva::Aceptada, now()->addHour());

        foreach ([$completada, $cancelada] as $reserva) {
            $this->actingAs($this->laura->user)
                ->postJson("/api/v1/reservas/{$reserva->id}/en-camino", self::CENTRO)
                ->assertOk();
        }

        $this->actingAs($this->laura->user)
            ->postJson("/api/v1/reservas/{$completada->id}/completar", ['metodo_pago' => 'efectivo', 'valor_pagado' => 30000])
            ->assertOk()
            ->assertJsonMissingPath('data.seguimiento');
        $this->actingAs($this->clienta)
            ->postJson("/api/v1/reservas/{$cancelada->id}/cancelar")
            ->assertOk()
            ->assertJsonMissingPath('data.seguimiento');

        foreach ([$completada, $cancelada] as $reserva) {
            $reserva->refresh();
            $this->assertNull($reserva->profesional_latitud);
            $this->assertNull($reserva->profesional_longitud);
            $this->assertNull($reserva->profesional_ubicacion_at);
        }
    }

    // --- Cercanía ---

    public function test_busca_profesionales_cercanas_de_la_mas_cercana_a_la_mas_lejana(): void
    {
        $this->laura->update(['latitud' => 7.9000, 'longitud' => -72.5050]); // ~1,8 km
        $this->profesional('Ana', ['latitud' => 7.8840, 'longitud' => -72.5055]); // ~0,1 km
        $this->profesional('Lejos', ['latitud' => 8.2000, 'longitud' => -72.5050]); // ~35 km
        $this->profesional('Sin ubicación');

        $this->actingAs($this->clienta)
            ->getJson('/api/v1/profesionales?'.http_build_query([...self::CENTRO, 'servicio_id' => $this->manicura->id]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nombre', 'Ana')
            ->assertJsonPath('data.0.distancia_km', 1)
            ->assertJsonPath('data.0.ubicacion_aproximada', ['latitud' => 7.88, 'longitud' => -72.51])
            ->assertJsonPath('data.0.precio', 30000)
            ->assertJsonPath('data.1.nombre', 'Laura')
            ->assertJsonPath('data.1.distancia_km', 2);
    }

    public function test_sin_punto_la_lista_no_trae_distancia(): void
    {
        $this->laura->update(['latitud' => 7.9, 'longitud' => -72.5]);
        $this->profesional('Sin ubicación');

        $this->actingAs($this->clienta)
            ->getJson('/api/v1/profesionales')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.distancia_km');
    }

    // --- Ubicación base de la profesional ---

    public function test_la_profesional_guarda_y_borra_su_ubicacion_base(): void
    {
        $this->actingAs($this->laura->user)
            ->putJson('/api/v1/mi-perfil-profesional', ['latitud' => 7.912345, 'longitud' => -72.498765])
            ->assertOk()
            ->assertJsonPath('data.ubicacion', ['latitud' => 7.912345, 'longitud' => -72.498765]);

        // Las clientas solo ven el punto aproximado.
        $this->actingAs($this->clienta)
            ->getJson("/api/v1/profesionales/{$this->laura->id}")
            ->assertJsonPath('data.ubicacion_aproximada', ['latitud' => 7.91, 'longitud' => -72.5])
            ->assertJsonMissingPath('data.ubicacion');

        $this->actingAs($this->laura->user)
            ->putJson('/api/v1/mi-perfil-profesional', ['latitud' => null, 'longitud' => null])
            ->assertOk()
            ->assertJsonPath('data.ubicacion', null);
    }
}
