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
        // Incidentes, accidentes, enfermedades laborales y reportes de actos y condiciones inseguras (Res. 1401 de 2007).
        Schema::create('eventos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('tipo', 30);
            $t->dateTime('ocurrido_at');
            $t->foreignId('trabajador_id')->nullable()->constrained('trabajadores');
            $t->string('lugar', 200);
            $t->text('descripcion');
            $t->string('lesion', 100)->nullable();
            $t->string('parte_cuerpo', 100)->nullable();
            $t->string('agente', 100)->nullable();
            $t->string('mecanismo', 100)->nullable();
            $t->text('testigos')->nullable();
            $t->unsignedSmallInteger('dias_incapacidad')->default(0);
            $t->unsignedSmallInteger('dias_cargados')->default(0);
            $t->foreignId('reportado_por')->constrained('users');
            $t->string('furat_radicado', 60)->nullable();
            $t->dateTime('furat_at')->nullable();
            $t->string('soporte_path')->nullable();
            $t->json('equipo')->nullable();
            $t->text('causas_inmediatas')->nullable();
            $t->text('causas_basicas')->nullable();
            $t->text('conclusiones')->nullable();
            $t->foreignId('investigado_por')->nullable()->constrained('users');
            $t->timestamp('investigado_at')->nullable();
            $t->string('estado', 20)->default('reportado');
            $t->timestamp('cerrado_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        // Evaluaciones médicas ocupacionales (Res. 1843 de 2025): solo el certificado de aptitud, nunca la historia clínica.
        Schema::create('examenes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->string('tipo', 30);
            $t->date('fecha');
            $t->string('ips', 150)->nullable();
            $t->string('concepto', 30);
            $t->text('restricciones')->nullable();
            $t->text('recomendaciones')->nullable();
            $t->date('proximo')->nullable();
            $t->string('soporte_path')->nullable();
            $t->foreignId('registrado_por')->constrained('users');
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('brigadistas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->string('funcion', 40);
            $t->string('sede', 120)->nullable();
            $t->date('curso_fecha')->nullable();
            $t->date('curso_vence')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('comite_miembros', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('comite', 20);
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->string('rol', 30);
            $t->string('representa', 20);
            $t->boolean('principal')->default(true);
            $t->date('desde');
            $t->date('hasta')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('contratistas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->string('nombre', 150);
            $t->string('nit', 20);
            $t->string('actividad', 200);
            $t->string('contacto', 120)->nullable();
            $t->string('telefono', 30)->nullable();
            $t->string('arl', 60)->nullable();
            $t->unsignedSmallInteger('trabajadores')->default(0);
            $t->date('contrato_fin')->nullable();
            $t->date('arl_vence')->nullable();
            $t->date('poliza_vence')->nullable();
            $t->decimal('sgsst_puntaje', 5, 2)->nullable();
            $t->string('estado', 15)->default('activo');
            $t->text('observaciones')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        // Quejas de convivencia: confidenciales, solo las ve el comité de convivencia (Res. 652 de 2012).
        Schema::create('quejas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->text('involucrados');
            $t->text('descripcion');
            $t->text('seguimiento')->nullable();
            $t->string('estado', 15)->default('recibida');
            $t->timestamp('cerrada_at')->nullable();
            $t->timestamps();
        });

        Empresa::withoutGlobalScopes()->get()->each(fn ($e) => PlantillasBase::crearPara($e));
    }

    public function down(): void
    {
        foreach (['quejas', 'contratistas', 'comite_miembros', 'brigadistas', 'examenes', 'eventos'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
