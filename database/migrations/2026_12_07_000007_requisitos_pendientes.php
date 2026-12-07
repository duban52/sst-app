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
        Schema::create('responsables_sst', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->string('formacion', 20);
            $t->string('licencia', 60);
            $t->date('licencia_vence');
            $t->date('curso_50h');
            $t->date('actualizacion_vence')->nullable();
            $t->date('designado')->nullable();
            $t->string('soporte_path')->nullable();
            $t->string('estado', 15)->default('activo');
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('mantenimientos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->foreignId('vehiculo_id')->constrained('vehiculos');
            $t->date('fecha');
            $t->string('tipo', 15);
            $t->unsignedInteger('kilometraje')->nullable();
            $t->string('taller', 150)->nullable();
            $t->text('descripcion');
            $t->unsignedInteger('costo')->nullable();
            $t->unsignedInteger('proximo_km')->nullable();
            $t->date('proxima_fecha')->nullable();
            $t->string('soporte_path')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        // Autorización de tratamiento de datos personales y sensibles (Ley 1581 de 2012), aceptada en el primer ingreso.
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('datos_aceptados_at')->nullable();
        });

        Empresa::withoutGlobalScopes()->get()->each(fn ($e) => PlantillasBase::crearPara($e));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('datos_aceptados_at'));
        Schema::dropIfExists('mantenimientos');
        Schema::dropIfExists('responsables_sst');
    }
};
