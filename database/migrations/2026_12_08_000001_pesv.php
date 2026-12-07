<?php

use App\Models\Empresa;
use App\Models\Plantilla;
use App\Support\PlantillasBase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Plan Estratégico de Seguridad Vial (Res. 40595 de 2022). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $t) {
            $t->unsignedTinyInteger('pesv_misionalidad')->default(2);
            $t->string('representante_legal')->nullable();
        });
        Schema::table('vehiculos', function (Blueprint $t) {
            $t->string('propiedad', 15)->default('propio');
        });
        Schema::table('eventos', function (Blueprint $t) {
            $t->boolean('vial')->default(false);
            $t->foreignId('vehiculo_id')->nullable()->constrained('vehiculos');
            $t->string('ambito', 15)->nullable();
            $t->string('perdida', 15)->nullable();
            $t->unsignedBigInteger('costo_directo')->nullable();
            $t->unsignedBigInteger('costo_indirecto')->nullable();
        });
        Schema::table('actividades', function (Blueprint $t) {
            $t->string('sistema', 5)->default('sst');
            $t->boolean('formacion')->default(false);
        });
        Schema::table('auditorias', function (Blueprint $t) {
            $t->string('sistema', 5)->default('sst');
        });
        Schema::table('contratistas', function (Blueprint $t) {
            $t->boolean('pesv')->default(false);
        });
        Schema::table('mantenimientos', function (Blueprint $t) {
            $t->unsignedBigInteger('costo')->nullable()->change();
        });

        Schema::create('pesv_pasos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->unsignedTinyInteger('paso');
            $t->string('estado', 15)->default('sin_verificar');
            $t->text('evidencia')->nullable();
            $t->text('justificacion')->nullable();
            $t->timestamps();
            $t->unique(['empresa_id', 'anio', 'paso']);
        });
        Schema::create('comparendos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->foreignId('vehiculo_id')->nullable()->constrained('vehiculos');
            $t->date('fecha');
            $t->string('codigo', 10);
            $t->string('descripcion')->nullable();
            $t->unsignedInteger('valor')->nullable();
            $t->string('estado', 15);
            $t->string('soporte_path')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('pruebas_conductor', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->foreignId('trabajador_id')->constrained('trabajadores');
            $t->date('fecha');
            $t->string('tipo', 20);
            $t->string('resultado', 15);
            $t->text('observaciones')->nullable();
            $t->string('soporte_path')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('riesgos_viales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->string('actor', 20);
            $t->string('desplazamiento', 20);
            $t->string('riesgo');
            $t->unsignedTinyInteger('exposicion');
            $t->unsignedTinyInteger('probabilidad');
            $t->text('controles')->nullable();
            $t->string('programa', 20)->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('metas_pesv', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->unsignedTinyInteger('trimestre');
            $t->string('objetivo');
            $t->string('meta');
            $t->string('resultado')->nullable();
            $t->boolean('alcanzada')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('operacion_vial', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained();
            $t->unsignedSmallInteger('anio');
            $t->unsignedTinyInteger('mes');
            $t->unsignedInteger('dias_conductor');
            $t->unsignedInteger('excesos_jornada')->default(0);
            $t->unsignedInteger('dias_vehiculo');
            $t->unsignedInteger('desplazamientos')->nullable();
            $t->unsignedInteger('excesos_velocidad')->nullable();
            $t->unsignedInteger('vehiculos_laborales')->nullable();
            $t->unsignedInteger('vehiculos_velocidad')->nullable();
            $t->text('observaciones')->nullable();
            $t->timestamps();
            $t->unique(['empresa_id', 'anio', 'mes']);
        });

        foreach (Empresa::all() as $e) {
            PlantillasBase::crearPara($e);
        }
        // Formatos que ya existían y ganan campos u opciones del PESV; se respeta lo que la empresa haya cambiado.
        foreach (Plantilla::withoutGlobalScopes()->whereIn('clave', ['acta_comite', 'simulacro', 'capacitacion'])->get() as $p) {
            $def = $p->definicion;
            foreach (PlantillasBase::todas()[$p->clave][2]['secciones'] as $s => $sec) {
                if (! isset($def['secciones'][$s])) {
                    continue;
                }
                $previo = null;
                foreach ($sec['campos'] as $campo) {
                    $ids = array_column($def['secciones'][$s]['campos'], 'id');
                    $i = array_search($campo['id'], $ids, true);
                    if ($i === false) {
                        $pos = $previo !== null && ($j = array_search($previo, $ids, true)) !== false ? $j + 1 : count($ids);
                        array_splice($def['secciones'][$s]['campos'], $pos, 0, [$campo]);
                    } elseif (in_array($campo['id'], ['comite', 'amenaza'], true)) {
                        $actuales = $def['secciones'][$s]['campos'][$i]['opciones'];
                        foreach (array_diff($campo['opciones'], $actuales) as $op) {
                            $k = array_search('Otra', $actuales, true);
                            array_splice($actuales, $k === false ? count($actuales) : $k, 0, [$op]);
                        }
                        $def['secciones'][$s]['campos'][$i]['opciones'] = $actuales;
                    }
                    $previo = $campo['id'];
                }
            }
            if ($def !== $p->definicion) {
                $p->update(['definicion' => $def, 'version' => $p->version + 1]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('operacion_vial');
        Schema::dropIfExists('metas_pesv');
        Schema::dropIfExists('riesgos_viales');
        Schema::dropIfExists('pruebas_conductor');
        Schema::dropIfExists('comparendos');
        Schema::dropIfExists('pesv_pasos');
        Schema::table('contratistas', fn (Blueprint $t) => $t->dropColumn('pesv'));
        Schema::table('auditorias', fn (Blueprint $t) => $t->dropColumn('sistema'));
        Schema::table('actividades', fn (Blueprint $t) => $t->dropColumn(['sistema', 'formacion']));
        Schema::table('eventos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('vehiculo_id');
            $t->dropColumn(['vial', 'ambito', 'perdida', 'costo_directo', 'costo_indirecto']);
        });
        Schema::table('vehiculos', fn (Blueprint $t) => $t->dropColumn('propiedad'));
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn(['pesv_misionalidad', 'representante_legal']));
    }
};
