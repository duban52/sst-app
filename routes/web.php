<?php

use App\Http\Controllers\AusentismoController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PlantillaController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\TrabajadorController;
use App\Http\Controllers\VehiculoController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('ingresar', [AuthController::class, 'loginForm'])->name('login');
    Route::post('ingresar', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('olvide-clave', [AuthController::class, 'olvideForm'])->name('password.request');
    Route::post('olvide-clave', [AuthController::class, 'enviarEnlace'])->middleware('throttle:correo')->name('password.email');
    Route::get('restablecer/{token}', [AuthController::class, 'resetForm'])->name('password.reset');
    Route::post('restablecer', [AuthController::class, 'reset'])->middleware('throttle:login')->name('password.update');
    Route::get('verificar', [AuthController::class, 'codigoForm'])->name('2fa');
    Route::post('verificar', [AuthController::class, 'verificarCodigo'])->middleware('throttle:login');
    Route::post('verificar/reenviar', [AuthController::class, 'reenviarCodigo'])->middleware('throttle:correo')->name('2fa.reenviar');
});

Route::middleware('auth')->group(function () {
    Route::post('salir', [AuthController::class, 'logout'])->name('logout');

    Route::middleware('rol:superadmin')->group(function () {
        Route::resource('empresas', EmpresaController::class)->except(['show', 'destroy']);
        Route::post('empresas/{empresa}/entrar', [EmpresaController::class, 'entrar'])->name('empresas.entrar');
    });

    Route::middleware('empresa')->group(function () {
        Route::get('/', DashboardController::class)->name('inicio');

        Route::get('perfil', [PerfilController::class, 'show'])->name('perfil');
        Route::post('perfil/firma', [PerfilController::class, 'firma'])->name('perfil.firma');
        Route::get('perfil/firma', [PerfilController::class, 'verFirma'])->name('perfil.firma.ver');
        Route::put('perfil/clave', [PerfilController::class, 'clave'])->name('perfil.clave');
        Route::post('perfil/dos-factores', [PerfilController::class, 'dosFactores'])->middleware('throttle:login')->name('perfil.2fa');

        Route::middleware('rol:admin_sst')->group(function () {
            Route::resource('trabajadores', TrabajadorController::class)->except(['show', 'destroy'])->parameters(['trabajadores' => 'trabajador']);
            Route::resource('vehiculos', VehiculoController::class)->except(['show', 'destroy', 'index']);
            Route::get('formatos', [PlantillaController::class, 'index'])->name('plantillas.index');
            Route::post('formatos', [PlantillaController::class, 'store'])->name('plantillas.store');
            Route::get('formatos/{plantilla}', [PlantillaController::class, 'edit'])->name('plantillas.edit');
            Route::put('formatos/{plantilla}', [PlantillaController::class, 'update'])->name('plantillas.update');
            Route::post('formatos/{plantilla}/restaurar', [PlantillaController::class, 'restaurar'])->name('plantillas.restaurar');
        });
        Route::middleware('rol:admin_sst,gestion_humana')->group(function () {
            Route::resource('ausentismo', AusentismoController::class)->only(['create', 'store', 'edit', 'update'])->parameters(['ausentismo' => 'incapacidad']);
            Route::get('ausentismo/{incapacidad}/soporte', [AusentismoController::class, 'soporte'])->name('ausentismo.soporte');
        });
        Route::get('ausentismo', [AusentismoController::class, 'index'])->middleware('rol:admin_sst,gestion_humana,gerencia,auditor')->name('ausentismo.index');
        Route::get('vehiculos', [VehiculoController::class, 'index'])->middleware('rol:admin_sst,supervisor,gerencia,auditor')->name('vehiculos.index');

        Route::get('listado/{lista}', [RegistroController::class, 'index'])->name('registros.index');
        Route::get('registro/{registro}', [RegistroController::class, 'show'])->name('registros.show');
        Route::get('registro/{registro}/imprimir', [RegistroController::class, 'imprimir'])->name('registros.imprimir');
        Route::get('firma/{firma}', [RegistroController::class, 'imagenFirma'])->name('firmas.imagen');

        Route::middleware('rol:operativo,supervisor,admin_sst,gerencia,gestion_humana')->group(function () {
            Route::get('preoperacional', [RegistroController::class, 'elegirVehiculo'])->name('preop.elegir');
            Route::get('nuevo/{clave}', [RegistroController::class, 'create'])->name('registros.create');
            Route::post('nuevo/{clave}', [RegistroController::class, 'store'])->middleware('throttle:30,1')->name('registros.store');
            Route::post('registro/{registro}/firmas/{firma}', [RegistroController::class, 'firmar'])->name('registros.firmar');
            Route::post('registro/{registro}/cerrar', [RegistroController::class, 'cerrar'])->name('registros.cerrar');
        });
        Route::middleware('rol:supervisor,admin_sst,gestion_humana')->group(function () {
            Route::post('registro/{registro}/aprobar', [RegistroController::class, 'aprobar'])->name('registros.aprobar');
            Route::post('registro/{registro}/rechazar', [RegistroController::class, 'rechazar'])->name('registros.rechazar');
        });
    });
});
