<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identidad corporativa y opciones por empresa (pedido de Arley el 2026-12-09): colores, logo y ajustes
 * de documentos y reportes. Todo es opcional: sin valores, la empresa se ve y trabaja con el estándar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $t) {
            $t->string('color_primario', 7)->nullable()->after('arl');
            $t->string('color_secundario', 7)->nullable()->after('color_primario');
            $t->string('logo_path')->nullable()->after('color_secundario');
            $t->json('ajustes')->nullable()->after('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn(['color_primario', 'color_secundario', 'logo_path', 'ajustes']));
    }
};
