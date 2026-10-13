<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MiPerfilProfesionalController;
use App\Http\Controllers\Api\V1\ProfesionalController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:registro');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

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
    });
});
