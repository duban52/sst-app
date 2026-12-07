<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Casos de los programas de vigilancia epidemiológica. Diagnóstico y seguimiento van cifrados (dato sensible).
        Schema::create('casos_vigilancia', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('programa', 30);
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->string('clasificacion', 20);
            $t->string('origen', 20)->nullable();
            $t->text('diagnostico')->nullable();
            $t->text('recomendaciones')->nullable();
            $t->text('seguimiento')->nullable();
            $t->date('ingreso');
            $t->date('proximo_control')->nullable();
            $t->string('estado', 15)->default('activo');
            $t->timestamps();
            $t->softDeletes();
        });

        // Aplicaciones de la batería de riesgo psicosocial (Res. 2764 de 2022): solo resultados consolidados por grupo (art. 5).
        Schema::create('aplicaciones_psicosociales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->date('fecha');
            $t->string('entidad', 150);
            $t->string('profesional', 150);
            $t->string('licencia', 60)->nullable();
            $t->unsignedSmallInteger('poblacion');
            $t->unsignedSmallInteger('evaluados');
            $t->string('intra_a', 15)->nullable();
            $t->string('intra_b', 15)->nullable();
            $t->string('extralaboral', 15)->nullable();
            $t->string('estres', 15)->nullable();
            $t->text('conclusiones')->nullable();
            $t->string('informe_path')->nullable();
            $t->date('proxima')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        // La Res. 3461 de 2025 derogó las Res. 652 y 1356 de 2012 (comité de convivencia laboral).
        DB::table('requisitos_legales')->where('tipo', 'Resolución')->where('numero', '652')->where('anio', 2012)->update([
            'numero' => '3461', 'anio' => 2025, 'titulo' => 'Comité de convivencia laboral', 'articulos' => 'Todo (deroga las Res. 652 y 1356 de 2012)',
            'obligacion' => 'Conformar el comité de convivencia (paritario, período de 2 años), reunirlo cada mes, tramitar las quejas en los plazos fijados y presentar informes trimestrales y anual.',
            'cumple' => null,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('aplicaciones_psicosociales');
        Schema::dropIfExists('casos_vigilancia');
    }
};
