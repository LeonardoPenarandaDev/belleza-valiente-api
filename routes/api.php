<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BilleteraController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MiPerfilProfesionalController;
use App\Http\Controllers\Api\V1\PedidoController;
use App\Http\Controllers\Api\V1\ProfesionalController;
use App\Http\Controllers\Api\V1\ReservaController;
use App\Http\Controllers\Api\V1\WompiWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:registro');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Eventos de la pasarela de pagos: sin sesión, autenticados por la firma de Wompi.
    Route::post('/webhooks/wompi', WompiWebhookController::class)->middleware('throttle:120,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [MeController::class, 'show']);
        Route::delete('/me', [MeController::class, 'destroy'])->middleware('throttle:login');

        Route::get('/categorias', [CatalogoController::class, 'categorias']);
        Route::get('/zonas', [CatalogoController::class, 'zonas']);

        Route::get('/profesionales', [ProfesionalController::class, 'index']);
        Route::get('/profesionales/{id}', [ProfesionalController::class, 'show'])->whereNumber('id');

        Route::get('/mi-perfil-profesional', [MiPerfilProfesionalController::class, 'show']);
        Route::put('/mi-perfil-profesional', [MiPerfilProfesionalController::class, 'update']);
        Route::post('/mi-perfil-profesional/fotos', [MiPerfilProfesionalController::class, 'subirFoto'])
            ->middleware('throttle:30,1');
        Route::delete('/mi-perfil-profesional/fotos/{foto}', [MiPerfilProfesionalController::class, 'borrarFoto'])
            ->whereNumber('foto');

        Route::get('/reservas', [ReservaController::class, 'index']);
        Route::post('/reservas', [ReservaController::class, 'store'])->middleware('throttle:10,1');
        Route::prefix('/reservas/{reserva}')->whereNumber('reserva')->group(function () {
            Route::get('/', [ReservaController::class, 'show']);
            Route::post('/aceptar', [ReservaController::class, 'aceptar']);
            Route::post('/rechazar', [ReservaController::class, 'rechazar']);
            Route::post('/cancelar', [ReservaController::class, 'cancelar']);
            Route::post('/en-camino', [ReservaController::class, 'enCamino']);
            // La app la envía cada pocos segundos mientras la profesional va en camino.
            Route::post('/ubicacion', [ReservaController::class, 'ubicacion'])->middleware('throttle:60,1');
            Route::post('/completar', [ReservaController::class, 'completar']);
            Route::post('/calificar', [ReservaController::class, 'calificar']);
        });

        // Pedidos abiertos con tarifa propuesta (plan, sección 5).
        Route::get('/pedidos', [PedidoController::class, 'index']);
        Route::post('/pedidos', [PedidoController::class, 'store'])->middleware('throttle:10,1');
        Route::prefix('/pedidos/{pedido}')->whereNumber('pedido')->group(function () {
            Route::get('/', [PedidoController::class, 'show']);
            Route::post('/precio', [PedidoController::class, 'subirPrecio']);
            Route::post('/cancelar', [PedidoController::class, 'cancelar']);
            Route::post('/ofertas', [PedidoController::class, 'ofertar'])->middleware('throttle:30,1');
            Route::post('/ofertas/{oferta}/elegir', [PedidoController::class, 'elegir'])->whereNumber('oferta');
        });

        // Saldo prepagado de la profesional (plan, sección 6).
        Route::get('/billetera', [BilleteraController::class, 'show']);
        Route::post('/billetera/recargas', [BilleteraController::class, 'recargar'])->middleware('throttle:10,1');
        Route::get('/billetera/recargas/{recarga}', [BilleteraController::class, 'recarga'])->whereNumber('recarga');
    });
});
