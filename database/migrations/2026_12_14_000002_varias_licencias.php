<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Varias licencias de conducción por trabajador (pedido de Arley el 2026-12-14): quien conduce moto y carro,
 * o de servicio público y particular, tiene una categoría con su propia fecha de vencimiento.
 * licencia_categoria y licencia_vence quedan como resumen (categorías y vencimiento más próximo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabajadores', function (Blueprint $t) {
            $t->json('licencias')->nullable()->after('licencia_vence');
            $t->string('licencia_categoria', 40)->nullable()->change();
        });

        DB::table('trabajadores')->where(fn ($q) => $q->whereNotNull('licencia_categoria')->orWhereNotNull('licencia_vence'))
            ->orderBy('id')->each(function ($t) {
                $vence = $t->licencia_vence ? substr($t->licencia_vence, 0, 10) : null;
                $categorias = array_filter(array_map('trim', explode(',', (string) $t->licencia_categoria))) ?: [null];
                DB::table('trabajadores')->where('id', $t->id)->update(['licencias' => json_encode(
                    array_map(fn ($c) => ['categoria' => $c, 'vence' => $vence], array_values($categorias))
                )]);
            });
    }

    public function down(): void
    {
        Schema::table('trabajadores', fn (Blueprint $t) => $t->dropColumn('licencias'));
    }
};
