<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Wompi devuelve aquí a la profesional después de pagar una recarga.
Route::view('/recarga-lista', 'recarga-lista');
