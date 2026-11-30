<?php

use App\Http\Controllers\AsistenteController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PropiedadController;
use App\Http\Controllers\TransaccionController;
use App\Http\Middleware\RechazarTextoNoUtf8;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// auth.session: la sesión guarda el hash de la contraseña; al cambiarla o restablecerla se cierran
// las sesiones abiertas en otros equipos (antes seguían entrando)
Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'auth.session', 'verified'])
    ->name('dashboard');

// RechazarTextoNoUtf8: todo lo que se guarda (propiedades, clientes, transacciones, perfil) o se
// envía al asistente pasa por aquí
Route::middleware(['auth', 'auth.session', RechazarTextoNoUtf8::class])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::resource('propiedades', PropiedadController::class)
        ->parameters(['propiedades' => 'propiedad']);

    Route::resource('clientes', ClienteController::class)
        ->except('show');

    Route::get('transacciones/exportar', [TransaccionController::class, 'exportar'])
        ->name('transacciones.exportar');

    Route::resource('transacciones', TransaccionController::class)
        ->parameters(['transacciones' => 'transaccion'])
        ->except('show');

    Route::prefix('asistente')->name('asistente.')->controller(AsistenteController::class)->group(function () {
        Route::get('/', 'index')->name('index');

        Route::middleware('throttle:asistente')->group(function () {
            Route::post('preguntar', 'preguntar')->name('preguntar');
            Route::post('describir', 'describir')->name('describir');
            Route::post('estimar', 'estimar')->name('estimar');
        });
    });
});

require __DIR__.'/auth.php';
