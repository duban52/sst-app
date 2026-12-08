<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Matriz de formación: inducción, reinducción, cursos de alturas, capacitaciones y certificados de cada trabajador. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formaciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->string('tipo', 25);
            $t->string('nombre')->nullable();
            $t->string('entidad')->nullable();
            $t->date('fecha');
            $t->unsignedSmallInteger('horas')->nullable();
            $t->date('vence')->nullable();
            $t->string('soporte_path')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formaciones');
    }
};
