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
        // Datos del mes con que se calculan los indicadores mínimos (Res. 0312, art. 30). Se guarda la foto del mes
        // (trabajadores, días programados) para que el histórico no cambie cuando cambia la planta de personal.
        Schema::create('indicadores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->unsignedTinyInteger('mes');
            $t->unsignedInteger('trabajadores')->default(0);
            $t->unsignedInteger('accidentes')->default(0);
            $t->unsignedInteger('mortales')->default(0);
            $t->unsignedInteger('dias_perdidos')->default(0);
            $t->unsignedInteger('el_nuevos')->default(0);
            $t->unsignedInteger('el_total')->default(0);
            $t->unsignedInteger('dias_ausencia')->default(0);
            $t->unsignedInteger('dias_programados')->default(0);
            $t->timestamps();
            $t->unique(['empresa_id', 'anio', 'mes']);
        });

        // Auditoría anual del SG-SST, planificada con el COPASST (Decreto 1072, 2.2.4.6.29 y 2.2.4.6.30).
        Schema::create('auditorias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->date('fecha');
            $t->string('auditor', 150);
            $t->string('competencia', 200)->nullable();
            $t->boolean('copasst')->default(false);
            $t->text('alcance');
            $t->text('hallazgos')->nullable();
            $t->text('conclusiones')->nullable();
            $t->string('informe_path')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Empresa::withoutGlobalScopes()->get()->each(fn ($e) => PlantillasBase::crearPara($e));
    }

    public function down(): void
    {
        Schema::dropIfExists('auditorias');
        Schema::dropIfExists('indicadores');
    }
};
