<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $t) {
            $t->id();
            $t->string('nombre');
            $t->string('nit', 30)->unique();
            $t->string('ciudad')->nullable();
            $t->string('direccion')->nullable();
            $t->string('telefono', 30)->nullable();
            $t->string('actividad_economica')->nullable();
            $t->unsignedTinyInteger('clase_riesgo')->default(1); // I a V
            $t->string('arl')->nullable();
            $t->boolean('activo')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('empresa_id')->nullable()->after('id')->constrained();
            $t->string('rol', 20)->default('operativo')->after('email');
            $t->boolean('activo')->default(true)->after('rol');
            $t->timestamp('ultimo_acceso')->nullable();
            $t->softDeletes();
        });

        Schema::create('trabajadores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('user_id')->nullable()->unique()->constrained();
            $t->string('cedula', 20);
            $t->string('nombre');
            $t->string('cargo')->nullable();
            $t->string('telefono', 30)->nullable();
            $t->string('eps')->nullable();
            $t->string('afp')->nullable();
            $t->string('arl')->nullable();
            $t->string('licencia_categoria', 5)->nullable();
            $t->date('licencia_vence')->nullable();
            $t->date('alturas_certificado_vence')->nullable();
            $t->date('examen_medico_vence')->nullable();
            $t->boolean('apto_alturas')->default(false);
            $t->string('firma_path')->nullable();
            $t->boolean('activo')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['empresa_id', 'cedula']);
        });

        Schema::create('vehiculos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('tipo', 12); // moto, carro, motocarro
            $t->string('placa', 10);
            $t->string('marca')->nullable();
            $t->string('linea')->nullable();
            $t->unsignedSmallInteger('modelo')->nullable();
            $t->unsignedSmallInteger('cilindraje')->nullable();
            $t->date('soat_vence')->nullable();
            $t->date('tecnomecanica_vence')->nullable();
            $t->date('poliza_vence')->nullable();
            $t->unsignedInteger('kilometraje')->default(0);
            $t->foreignId('conductor_id')->nullable()->constrained('trabajadores')->nullOnDelete();
            $t->boolean('activo')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['empresa_id', 'placa']);
        });

        Schema::create('plantillas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('clave', 30); // preop_moto, preop_carro, preop_motocarro, ats, alturas
            $t->string('nombre');
            $t->string('codigo', 30)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->json('definicion');
            $t->timestamps();
            $t->unique(['empresa_id', 'clave']);
        });

        Schema::create('registros', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('plantilla_id')->constrained();
            $t->string('clave', 30);
            $t->unsignedInteger('plantilla_version');
            $t->json('definicion'); // copia de la plantilla con que se llenó
            $t->foreignId('user_id')->constrained();
            $t->foreignId('vehiculo_id')->nullable()->constrained();
            $t->json('respuestas');
            $t->string('estado', 15)->default('borrador'); // borrador, pendiente, aprobado, rechazado, cerrado
            $t->string('resultado', 10)->nullable(); // apto, no_apto (preoperacionales)
            $t->json('alertas')->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->foreignId('aprobado_por')->nullable()->constrained('users');
            $t->timestamp('aprobado_at')->nullable();
            $t->text('motivo_rechazo')->nullable();
            $t->timestamp('cerrado_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['empresa_id', 'clave', 'created_at']);
            $t->index(['vehiculo_id', 'created_at']);
        });

        Schema::create('firmas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registro_id')->constrained()->cascadeOnDelete();
            $t->foreignId('trabajador_id')->nullable()->constrained('trabajadores');
            $t->string('rol', 80);
            $t->string('nombre');
            $t->string('cedula', 20)->nullable();
            $t->string('imagen_path')->nullable();
            $t->string('hash', 64)->nullable(); // sha256 de las respuestas al firmar
            $t->timestamp('firmado_at')->nullable();
            $t->foreignId('capturado_por')->nullable()->constrained('users');
            $t->string('ip', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->timestamps();
        });

        Schema::create('bitacora', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->nullable()->constrained();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('accion', 40);
            $t->string('modelo', 40)->nullable();
            $t->unsignedBigInteger('modelo_id')->nullable();
            $t->json('detalle')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['bitacora', 'firmas', 'registros', 'plantillas', 'vehiculos', 'trabajadores'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('empresa_id');
            $t->dropColumn(['rol', 'activo', 'ultimo_acceso', 'deleted_at']);
        });
        Schema::dropIfExists('empresas');
    }
};
