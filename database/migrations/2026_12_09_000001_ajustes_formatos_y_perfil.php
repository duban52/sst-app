<?php

use App\Models\Empresa;
use App\Models\Plantilla;
use App\Support\PlantillasBase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajustes pedidos por Arley el 2026-12-08: ATS seleccionable y enlazado con el permiso de alturas (con sus firmas),
 * preoperacional con estado del conductor y mantenimientos, capacitaciones por categoría y ligadas al plan,
 * quién diligencia cada formato y perfil con foto.
 */
return new class extends Migration
{
    private const ACTUALIZAR = ['ats', 'alturas', 'preop_moto', 'preop_carro', 'preop_motocarro', 'epp', 'capacitacion', 'insp_emergencias'];

    public function up(): void
    {
        Schema::table('registros', fn (Blueprint $t) => $t->foreignId('origen_id')->nullable()->after('vehiculo_id')->constrained('registros')->nullOnDelete());
        Schema::table('firmas', fn (Blueprint $t) => $t->foreignId('trasladada_de')->nullable()->after('hash')->constrained('firmas')->nullOnDelete());
        Schema::table('formaciones', fn (Blueprint $t) => $t->foreignId('registro_id')->nullable()->constrained('registros')->nullOnDelete());
        Schema::table('users', function (Blueprint $t) {
            $t->string('foto_path')->nullable();
            $t->string('telefono', 30)->nullable();
            $t->string('direccion', 200)->nullable();
            $t->date('fecha_nacimiento')->nullable();
            $t->string('rh', 3)->nullable();
            $t->string('contacto_emergencia', 120)->nullable();
            $t->string('telefono_emergencia', 30)->nullable();
            $t->string('presentacion', 500)->nullable();
        });

        // Los formatos sin editar pasan a la versión nueva; los que la empresa personalizó solo reciben quién los diligencia.
        $base = PlantillasBase::todas();
        foreach (Empresa::all() as $e) {
            PlantillasBase::crearPara($e);
            foreach (Plantilla::withoutGlobalScopes()->where('empresa_id', $e->id)->whereIn('clave', self::ACTUALIZAR)->get() as $p) {
                $nueva = $base[$p->clave][2];
                $def = $p->version === 1 ? $nueva : array_filter(['crean' => $nueva['crean'] ?? null]) + $p->definicion;
                $p->update(['definicion' => $def, 'version' => $p->version + 1]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['foto_path', 'telefono', 'direccion', 'fecha_nacimiento', 'rh', 'contacto_emergencia', 'telefono_emergencia', 'presentacion']));
        Schema::table('formaciones', fn (Blueprint $t) => $t->dropConstrainedForeignId('registro_id'));
        Schema::table('firmas', fn (Blueprint $t) => $t->dropConstrainedForeignId('trasladada_de'));
        Schema::table('registros', fn (Blueprint $t) => $t->dropConstrainedForeignId('origen_id'));
    }
};
