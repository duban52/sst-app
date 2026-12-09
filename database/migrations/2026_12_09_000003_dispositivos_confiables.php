<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Confiar en este dispositivo": no pedir el segundo factor en ese navegador por unos días. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispositivos_confiables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();
            $t->json('redes');
            $t->string('ip', 45)->nullable();
            $t->string('agente', 200)->nullable();
            $t->timestamp('ultimo_uso')->nullable();
            $t->timestamp('vence_en');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositivos_confiables');
    }
};
