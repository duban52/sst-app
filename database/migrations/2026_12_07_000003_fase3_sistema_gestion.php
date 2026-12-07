<?php

use App\Models\Empresa;
use App\Support\MatrizLegalBase;
use App\Support\PlantillasBase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gestión documental: cada versión es una fila; las anteriores quedan obsoletas pero se conservan (retención 20 años, Decreto 1072, 2.2.4.6.13).
        Schema::create('documentos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('codigo', 30);
            $t->string('nombre', 200);
            $t->string('tipo', 30);
            $t->string('proceso', 100)->nullable();
            $t->unsignedSmallInteger('version')->default(1);
            $t->string('estado', 15)->default('borrador');
            $t->string('archivo_path');
            $t->string('archivo_nombre', 200);
            $t->text('cambios')->nullable();
            $t->boolean('requiere_lectura')->default(false);
            $t->date('revisar_antes')->nullable();
            $t->foreignId('elaborado_por')->constrained('users');
            $t->foreignId('aprobado_por')->nullable()->constrained('users');
            $t->timestamp('aprobado_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['empresa_id', 'codigo']);
        });
        Schema::create('documento_lecturas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('documento_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->timestamp('leido_at');
            $t->string('ip', 45)->nullable();
            $t->unique(['documento_id', 'user_id']);
        });

        // Autoevaluación de estándares mínimos (Res. 0312 de 2019).
        Schema::create('autoevaluaciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->unsignedTinyInteger('estandares');
            $t->unsignedInteger('trabajadores');
            $t->unsignedTinyInteger('clase_riesgo');
            $t->decimal('puntaje', 5, 2)->default(0);
            $t->string('estado', 15)->default('en_curso');
            $t->timestamp('cerrada_at')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
        });
        Schema::create('autoevaluacion_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('autoevaluacion_id')->constrained('autoevaluaciones')->cascadeOnDelete();
            $t->string('codigo', 10);
            $t->string('calificacion', 15)->nullable();
            $t->text('justificacion')->nullable();
            $t->text('evidencia')->nullable();
            $t->string('archivo_path')->nullable();
            $t->timestamps();
            $t->unique(['autoevaluacion_id', 'codigo']);
        });

        // Plan de mejoramiento y acciones correctivas, preventivas y de mejora de cualquier origen.
        Schema::create('acciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('origen', 30);
            $t->unsignedBigInteger('origen_id')->nullable();
            $t->string('origen_detalle', 255)->nullable();
            $t->string('tipo', 15)->default('correctiva');
            $t->text('descripcion');
            $t->foreignId('responsable_id')->nullable()->constrained('trabajadores');
            $t->date('fecha_limite')->nullable();
            $t->string('estado', 15)->default('abierta');
            $t->text('cierre')->nullable();
            $t->timestamp('cerrada_at')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
            $t->softDeletes();
        });

        // Plan anual de trabajo (Decreto 1072, 2.2.4.6.8 num. 7; Res. 0312, ítem 2.4.1).
        Schema::create('actividades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->string('actividad', 255);
            $t->char('ciclo', 1);
            $t->string('estandar', 10)->nullable();
            $t->foreignId('responsable_id')->nullable()->constrained('trabajadores');
            $t->unsignedTinyInteger('mes');
            $t->date('fecha_ejecucion')->nullable();
            $t->string('estado', 15)->default('programada');
            $t->string('recursos', 255)->nullable();
            $t->text('evidencia')->nullable();
            $t->timestamps();
            $t->index(['empresa_id', 'anio']);
        });

        // Matriz de identificación de peligros y valoración de riesgos (GTC 45).
        Schema::create('peligros', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('proceso', 120);
            $t->string('zona', 120)->nullable();
            $t->string('actividad', 200);
            $t->string('tarea', 200)->nullable();
            $t->boolean('rutinaria')->default(true);
            $t->string('clasificacion', 40);
            $t->string('descripcion', 255);
            $t->text('efectos')->nullable();
            $t->text('ctrl_fuente')->nullable();
            $t->text('ctrl_medio')->nullable();
            $t->text('ctrl_individuo')->nullable();
            $t->unsignedTinyInteger('nd');
            $t->unsignedTinyInteger('ne');
            $t->unsignedTinyInteger('nc');
            $t->unsignedSmallInteger('expuestos')->default(1);
            $t->string('peor_consecuencia', 255)->nullable();
            $t->boolean('requisito_legal')->default(false);
            $t->text('med_eliminacion')->nullable();
            $t->text('med_sustitucion')->nullable();
            $t->text('med_ingenieria')->nullable();
            $t->text('med_administrativos')->nullable();
            $t->text('med_epp')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        // Matriz legal (Res. 0312, ítem 2.7.1).
        Schema::create('requisitos_legales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('tipo', 30);
            $t->string('numero', 30);
            $t->unsignedSmallInteger('anio');
            $t->string('emisor', 120);
            $t->string('titulo', 255);
            $t->string('tema', 120);
            $t->string('articulos', 255)->nullable();
            $t->text('obligacion');
            $t->string('cumple', 10)->nullable();
            $t->text('evidencia')->nullable();
            $t->string('responsable', 120)->nullable();
            $t->date('fecha_verificacion')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Empresa::withoutGlobalScopes()->get()->each(function ($e) {
            PlantillasBase::crearPara($e);
            MatrizLegalBase::crearPara($e);
        });
    }

    public function down(): void
    {
        foreach (['requisitos_legales', 'peligros', 'actividades', 'acciones', 'autoevaluacion_items', 'autoevaluaciones', 'documento_lecturas', 'documentos'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
