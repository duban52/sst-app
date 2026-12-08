<?php

use App\Models\Empresa;
use App\Support\Mensajes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mensajes de autocuidado al terminar un formato y recordatorios programados (pausas activas), con registro de a quién llegó cada uno. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensajes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('tipo', 10)->default('tip');
            $t->string('titulo');
            $t->text('texto');
            $t->string('politica')->nullable();
            $t->string('momento', 15)->nullable();
            $t->string('hora', 5)->nullable();
            $t->string('dias', 10)->nullable();
            $t->string('grupo', 12)->default('todos');
            $t->boolean('activo')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('mensaje_entregas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('mensaje_id')->constrained('mensajes');
            $t->foreignId('user_id')->constrained();
            $t->string('origen', 30);
            $t->foreignId('registro_id')->nullable()->constrained('registros');
            $t->timestamp('entregado_at');
            $t->timestamp('leido_at')->nullable();
            $t->index(['user_id', 'leido_at']);
        });
        foreach (Empresa::all() as $e) {
            Mensajes::crearPara($e);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mensaje_entregas');
        Schema::dropIfExists('mensajes');
    }
};
