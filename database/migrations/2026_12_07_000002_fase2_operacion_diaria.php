<?php

use App\Models\Empresa;
use App\Support\PlantillasBase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('dos_factores')->default(false)->after('activo');
        });

        // Formatos llenados sin conexión: cuándo se llenaron realmente (created_at es cuándo llegaron).
        Schema::table('registros', function (Blueprint $t) {
            $t->timestamp('diligenciado_at')->nullable()->after('cerrado_at');
        });

        Schema::create('incapacidades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->string('origen', 40);
            $t->date('desde');
            $t->date('hasta');
            $t->unsignedSmallInteger('dias');
            $t->boolean('prorroga')->default(false);
            $t->text('diagnostico')->nullable(); // cifrado: dato sensible de salud (Ley 1581 de 2012)
            $t->string('soporte_path')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('registrado_por')->constrained('users');
            $t->timestamps();
            $t->softDeletes();
            $t->index(['empresa_id', 'desde']);
        });

        // Las empresas existentes reciben los formatos nuevos (permiso, EPP, inspecciones).
        Empresa::withoutGlobalScopes()->get()->each(fn ($e) => PlantillasBase::crearPara($e));
    }

    public function down(): void
    {
        Schema::dropIfExists('incapacidades');
        Schema::table('registros', fn (Blueprint $t) => $t->dropColumn('diligenciado_at'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('dos_factores'));
    }
};
