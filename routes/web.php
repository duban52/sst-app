<?php

use App\Http\Controllers\AusentismoController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutoevaluacionController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentoController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\EventoController;
use App\Http\Controllers\ExamenController;
use App\Http\Controllers\ExportarController;
use App\Http\Controllers\FormacionController;
use App\Http\Controllers\HoraExtraController;
use App\Http\Controllers\IndicadorController;
use App\Http\Controllers\MatrizController;
use App\Http\Controllers\MensajeController;
use App\Http\Controllers\NominaController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PesvController;
use App\Http\Controllers\PlantillaController;
use App\Http\Controllers\QuejaController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RevisionController;
use App\Http\Controllers\SeguridadController;
use App\Http\Controllers\SistemaController;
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
    Route::get('autorizacion-datos', [PerfilController::class, 'autorizacion'])->name('autorizacion');
    Route::post('autorizacion-datos', [PerfilController::class, 'aceptarDatos']);
    Route::get('seguridad/autenticador', [SeguridadController::class, 'autenticador'])->name('seguridad.autenticador');
    Route::post('seguridad/autenticador', [SeguridadController::class, 'activar'])->middleware('throttle:login');
    Route::delete('seguridad/autenticador', [SeguridadController::class, 'desactivar'])->middleware('throttle:login');
    Route::get('seguridad/clave', [SeguridadController::class, 'clave'])->name('seguridad.clave');
    Route::put('seguridad/clave', [SeguridadController::class, 'cambiarClave'])->middleware('throttle:login');
    Route::get('marca/logo/{empresa}', [EmpresaController::class, 'logo'])->name('marca.logo');
    // Créditos del software: visible para todos los roles, también para el superadministrador sin empresa elegida.
    Route::view('acerca-de', 'acerca')->middleware('seguridad')->name('acerca');

    Route::middleware(['seguridad', 'rol:superadmin'])->group(function () {
        Route::resource('empresas', EmpresaController::class)->except(['show', 'destroy']);
        Route::post('empresas/{empresa}/entrar', [EmpresaController::class, 'entrar'])->name('empresas.entrar');
    });

    Route::middleware(['empresa', 'seguridad'])->group(function () {
        Route::get('/', DashboardController::class)->name('inicio');

        Route::get('perfil', [PerfilController::class, 'show'])->name('perfil');
        Route::post('mensajes/{entrega}/leido', [MensajeController::class, 'leido'])->name('mensajes.leido');
        Route::post('perfil/firma', [PerfilController::class, 'firma'])->name('perfil.firma');
        Route::get('perfil/firma', [PerfilController::class, 'verFirma'])->name('perfil.firma.ver');
        Route::put('perfil/clave', [PerfilController::class, 'clave'])->name('perfil.clave');
        Route::put('perfil/datos', [PerfilController::class, 'datos'])->name('perfil.datos');
        Route::get('perfil/foto/{user}', [PerfilController::class, 'foto'])->name('perfil.foto');
        Route::post('perfil/dos-factores', [PerfilController::class, 'dosFactores'])->middleware('throttle:login')->name('perfil.2fa');
        Route::delete('perfil/dispositivos', [PerfilController::class, 'olvidarDispositivos'])->name('perfil.dispositivos');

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

        // Sistema de gestión (fase 3): admin_sst gestiona; gerencia y auditor consultan.
        Route::middleware('rol:admin_sst,gerencia,auditor')->group(function () {
            Route::get('sistema', SistemaController::class)->name('sistema');
            Route::get('bitacora', [BitacoraController::class, 'index'])->name('bitacora');
            Route::get('bitacora/exportar/{formato}', [BitacoraController::class, 'exportar'])->name('bitacora.exportar');
            Route::get('indicadores', [IndicadorController::class, 'index'])->name('indicadores.index');
            Route::get('indicadores/exportar/{formato}', [IndicadorController::class, 'exportar'])->name('indicadores.exportar');
            Route::get('pesv', [PesvController::class, 'index'])->name('pesv.index');
            Route::get('pesv/exportar/{formato}', [PesvController::class, 'exportar'])->name('pesv.exportar');
            Route::get('revision-direccion', [RevisionController::class, 'index'])->name('revision.index');
            Route::get('revision-direccion/exportar/{formato}', [RevisionController::class, 'exportar'])->name('revision.exportar');
            Route::get('estandares', [AutoevaluacionController::class, 'index'])->name('estandares.index');
            Route::get('estandares/{autoevaluacion}', [AutoevaluacionController::class, 'show'])->name('estandares.show');
            Route::get('estandares/{autoevaluacion}/exportar/{formato}', [AutoevaluacionController::class, 'exportar'])->name('estandares.exportar');
            Route::get('estandares/{autoevaluacion}/evidencia/{item}', [AutoevaluacionController::class, 'archivo'])->name('estandares.archivo');
            Route::get('matriz/{tipo}', [MatrizController::class, 'index'])->name('matrices.index');
            Route::get('matriz/{tipo}/exportar/{formato}', [MatrizController::class, 'exportar'])->name('matrices.exportar');
            Route::get('matriz/{tipo}/{id}/archivo/{campo}', [MatrizController::class, 'archivo'])->whereNumber('id')->name('matrices.archivo');
            Route::get('documentos/exportar/{formato}', [DocumentoController::class, 'exportar'])->name('documentos.exportar');
            Route::get('mensajes/entregas/{formato}', [MensajeController::class, 'entregas'])->name('mensajes.entregas');
            Route::get('formacion/consolidado/{formato}', [FormacionController::class, 'consolidado'])->middleware('rol:admin_sst')->name('formacion.consolidado');
            Route::get('documentos/{documento}/lecturas/{formato}', [DocumentoController::class, 'lecturas'])->name('documentos.lecturas');
        });
        Route::middleware('rol:admin_sst')->group(function () {
            Route::post('estandares', [AutoevaluacionController::class, 'store'])->name('estandares.store');
            Route::post('pesv/pasos', [PesvController::class, 'guardar'])->name('pesv.guardar');
            Route::put('pesv/configurar', [PesvController::class, 'configurar'])->name('pesv.configurar');
            Route::post('indicadores/recalcular', [IndicadorController::class, 'recalcular'])->name('indicadores.recalcular');
            Route::put('estandares/{autoevaluacion}', [AutoevaluacionController::class, 'update'])->name('estandares.update');
            Route::post('estandares/{autoevaluacion}/cerrar', [AutoevaluacionController::class, 'cerrar'])->name('estandares.cerrar');
            Route::get('matriz/{tipo}/nuevo', [MatrizController::class, 'create'])->name('matrices.create');
            Route::post('matriz/{tipo}', [MatrizController::class, 'store'])->name('matrices.store');
            Route::get('matriz/{tipo}/{id}', [MatrizController::class, 'edit'])->whereNumber('id')->name('matrices.edit');
            Route::put('matriz/{tipo}/{id}', [MatrizController::class, 'update'])->whereNumber('id')->name('matrices.update');
            Route::delete('matriz/{tipo}/{id}', [MatrizController::class, 'destroy'])->whereNumber('id')->name('matrices.destroy');
            Route::get('documentos/nuevo', [DocumentoController::class, 'create'])->name('documentos.create');
            Route::post('documentos', [DocumentoController::class, 'store'])->name('documentos.store');
            Route::post('documentos/{documento}/rechazar', [DocumentoController::class, 'rechazar'])->name('documentos.rechazar');
        });
        Route::post('documentos/{documento}/aprobar', [DocumentoController::class, 'aprobar'])->middleware('rol:admin_sst,gerencia')->name('documentos.aprobar');
        Route::get('documentos', [DocumentoController::class, 'index'])->name('documentos.index');
        Route::get('documentos/{documento}', [DocumentoController::class, 'show'])->whereNumber('documento')->name('documentos.show');
        Route::get('documentos/{documento}/descargar', [DocumentoController::class, 'descargar'])->name('documentos.descargar');
        Route::post('documentos/{documento}/leer', [DocumentoController::class, 'leer'])->name('documentos.leer');

        // Fase 4: eventos (todos reportan; SST investiga y cierra), evaluaciones médicas y quejas de convivencia.
        Route::get('eventos', [EventoController::class, 'index'])->name('eventos.index');
        Route::get('eventos/reportar', [EventoController::class, 'create'])->name('eventos.create');
        Route::post('eventos', [EventoController::class, 'store'])->middleware('throttle:10,1')->name('eventos.store');
        Route::get('eventos/exportar/{formato}', [EventoController::class, 'exportar'])->name('eventos.exportar');
        Route::get('eventos/{evento}', [EventoController::class, 'show'])->whereNumber('evento')->name('eventos.show');
        Route::get('eventos/{evento}/informe/{formato}', [EventoController::class, 'informe'])->name('eventos.informe');
        Route::get('eventos/{evento}/archivos/{archivo}', [EventoController::class, 'archivo'])->name('eventos.archivo');
        Route::post('eventos/{evento}/fotos', [EventoController::class, 'fotos'])->middleware('throttle:10,1')->name('eventos.fotos');
        Route::middleware('rol:admin_sst')->group(function () {
            Route::put('eventos/{evento}/furat', [EventoController::class, 'furat'])->name('eventos.furat');
            Route::put('eventos/{evento}/investigacion', [EventoController::class, 'investigar'])->name('eventos.investigar');
            Route::post('eventos/{evento}/acciones', [EventoController::class, 'accion'])->name('eventos.accion');
            Route::post('eventos/{evento}/cerrar', [EventoController::class, 'cerrar'])->name('eventos.cerrar');
            Route::put('eventos/{evento}/carpeta', [EventoController::class, 'carpeta'])->name('eventos.carpeta');
            Route::post('eventos/{evento}/divulgar', [EventoController::class, 'divulgar'])->name('eventos.divulgar');
            Route::get('eventos/{evento}/soporte', [EventoController::class, 'soporte'])->name('eventos.soporte');
        });
        Route::middleware('rol:admin_sst,gestion_humana')->group(function () {
            Route::get('examenes/exportar/{formato}', [ExamenController::class, 'exportar'])->name('examenes.exportar');
            Route::resource('examenes', ExamenController::class)->except(['show', 'destroy'])->parameters(['examenes' => 'examen']);
            Route::get('examenes/{examen}/soporte', [ExamenController::class, 'soporte'])->name('examenes.soporte');
        });
        Route::view('guias', 'guias')->name('guias');
        Route::get('convivencia/queja', [QuejaController::class, 'create'])->name('quejas.create');
        Route::post('convivencia/queja', [QuejaController::class, 'store'])->middleware('throttle:5,1')->name('quejas.store');
        Route::get('convivencia/quejas', [QuejaController::class, 'index'])->name('quejas.index');
        Route::put('convivencia/quejas/{queja}', [QuejaController::class, 'update'])->name('quejas.update');
        Route::get('convivencia/quejas/exportar/{formato}', [QuejaController::class, 'exportar'])->name('quejas.exportar');

        Route::get('exportar/trabajadores/{formato}', [ExportarController::class, 'trabajadores'])->middleware('rol:admin_sst,gerencia,auditor')->name('exportar.trabajadores');
        Route::get('exportar/vehiculos/{formato}', [ExportarController::class, 'vehiculos'])->middleware('rol:admin_sst,supervisor,gerencia,auditor')->name('exportar.vehiculos');
        Route::get('exportar/ausentismo/{formato}', [ExportarController::class, 'ausentismo'])->middleware('rol:admin_sst,gestion_humana,gerencia,auditor')->name('exportar.ausentismo');

        // Reportes de cumplimiento: gerencia, SST, supervisor y auditor; gestión humana solo el del preoperacional (lo valida el controlador).
        Route::middleware('rol:gerencia,admin_sst,supervisor,auditor,gestion_humana')->group(function () {
            Route::get('reportes/{reporte}/exportar/{formato}', [ReporteController::class, 'exportar'])->whereIn('reporte', array_keys(ReporteController::REPORTES))->middleware('throttle:20,1')->name('reportes.exportar');
            Route::get('reportes/{reporte?}', [ReporteController::class, 'index'])->whereIn('reporte', array_keys(ReporteController::REPORTES))->name('reportes.index');
        });

        // Horas extra y novedades de nómina: registran y aprueban todos los perfiles menos el operativo; el auditor consulta.
        Route::middleware('rol:gerencia,admin_sst,supervisor,gestion_humana')->group(function () {
            Route::post('horas-extra/aprobar', [HoraExtraController::class, 'aprobar'])->name('horas-extra.aprobar');
            Route::post('horas-extra/{horaExtra}/rechazar', [HoraExtraController::class, 'rechazar'])->name('horas-extra.rechazar');
            Route::post('horas-extra/{horaExtra}/reabrir', [HoraExtraController::class, 'reabrir'])->name('horas-extra.reabrir');
            Route::resource('horas-extra', HoraExtraController::class)->except(['index', 'show'])->parameters(['horas-extra' => 'horaExtra']);
        });
        Route::middleware('rol:gerencia,admin_sst,supervisor,gestion_humana,auditor')->group(function () {
            Route::get('horas-extra', [HoraExtraController::class, 'index'])->name('horas-extra.index');
            Route::get('nomina', [NominaController::class, 'index'])->name('nomina.index');
            Route::get('nomina/exportar/{formato}', [NominaController::class, 'exportar'])->middleware('throttle:20,1')->name('nomina.exportar');
        });

        Route::get('listado/{lista}', [RegistroController::class, 'index'])->name('registros.index');
        Route::get('registro/{registro}', [RegistroController::class, 'show'])->name('registros.show');
        Route::get('registro/{registro}/imprimir', [RegistroController::class, 'imprimir'])->name('registros.imprimir');
        Route::get('registro/{registro}/pdf', [RegistroController::class, 'pdf'])->name('registros.pdf');
        Route::get('registro/{registro}/excel', [RegistroController::class, 'excel'])->name('registros.excel');
        Route::get('registro/{registro}/archivo/{campo}/{n}', [RegistroController::class, 'archivo'])->whereNumber('n')->name('registros.archivo');
        Route::get('listado/{lista}/exportar/{formato}', [RegistroController::class, 'exportar'])->middleware('throttle:20,1')->name('registros.exportar');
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
