<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Horas extra por trabajador: las registra cualquier perfil menos el operativo y alimentan las novedades de nómina. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('horas_extra', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->date('fecha');
            $t->string('hora_inicio', 5);
            $t->string('hora_fin', 5);
            $t->string('actividad', 300);
            $t->text('observaciones')->nullable();
            // Horas por tipo, calculadas con la hora de inicio y fin (jornada nocturna, domingos y festivos).
            $t->decimal('horas', 5, 2);
            $t->decimal('diurnas', 5, 2)->default(0);
            $t->decimal('nocturnas', 5, 2)->default(0);
            $t->decimal('diurnas_festivo', 5, 2)->default(0);
            $t->decimal('nocturnas_festivo', 5, 2)->default(0);
            $t->string('estado', 12)->default('pendiente');
            $t->foreignId('user_id')->constrained();
            $t->foreignId('aprobado_por')->nullable()->constrained('users');
            $t->timestamp('aprobado_at')->nullable();
            $t->string('motivo_rechazo', 500)->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['empresa_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('horas_extra');
    }
};
