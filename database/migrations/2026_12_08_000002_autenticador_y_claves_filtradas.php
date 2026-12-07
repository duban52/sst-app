<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Verificación en dos pasos con app autenticadora (TOTP) y cambio obligado de contraseñas filtradas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('totp_secret')->nullable();
            $t->timestamp('totp_activado_at')->nullable();
            $t->unsignedBigInteger('totp_paso')->nullable();
            $t->boolean('debe_cambiar_clave')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['totp_secret', 'totp_activado_at', 'totp_paso', 'debe_cambiar_clave']));
    }
};
