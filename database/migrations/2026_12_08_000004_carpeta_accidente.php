<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Carpeta del accidente de trabajo (10 etapas) y fotos de cualquier reporte. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eventos', function (Blueprint $t) {
            $t->text('version_implicado')->nullable();
            $t->date('eps_reportado_at')->nullable();
            $t->text('leccion')->nullable();
            $t->text('preventivos')->nullable();
            $t->date('arl_cierre_at')->nullable();
            $t->foreignId('peligro_id')->nullable()->constrained('peligros');
        });
        Schema::create('evento_archivos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('evento_id')->constrained('eventos');
            $t->string('etapa', 20);
            $t->string('path');
            $t->string('nombre');
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evento_archivos');
        Schema::table('eventos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('peligro_id');
            $t->dropColumn(['version_implicado', 'eps_reportado_at', 'leccion', 'preventivos', 'arl_cierre_at']);
        });
    }
};
