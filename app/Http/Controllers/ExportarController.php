<?php

namespace App\Http\Controllers;

use App\Models\Incapacidad;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Exportar;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Exportación a Excel y PDF de los listados maestros que no son formatos: trabajadores, vehículos y ausentismo. */
class ExportarController extends Controller
{
    public function trabajadores(string $formato)
    {
        $t = Trabajador::with('user')->orderByDesc('activo')->orderBy('nombre')->get();
        $cols = ['Nombre', 'Cédula', 'Cargo', 'Teléfono', 'EPS', 'AFP', 'ARL', 'Licencias de conducción', 'Próximo vencimiento de licencia', 'Cert. alturas vence', 'Examen médico vence', 'Apto alturas', 'Usuario', 'Rol', 'Activo'];
        $filas = $t->map(fn ($x) => [$x->nombre, $x->cedula, $x->cargo, $x->telefono, $x->eps, $x->afp, $x->arl, $x->licenciasTexto(), $x->licencia_vence,
            $x->alturas_certificado_vence, $x->examen_medico_vence, $x->apto_alturas, $x->user?->email, $x->user ? User::ROLES[$x->user->rol] : '', $x->activo])->all();
        if ($formato === 'pdf') { // el PDF carta no da para 15 columnas
            $elegir = fn ($f) => array_values(array_intersect_key($f, array_flip([0, 1, 2, 6, 8, 9, 10, 14])));
            [$cols, $filas] = [$elegir($cols), array_map($elegir, $filas)];
        }

        return Exportar::listado($formato, 'Trabajadores', ['Trabajadores' => [$cols, $filas]]);
    }

    public function vehiculos(string $formato)
    {
        $v = Vehiculo::with('conductor')->orderByDesc('activo')->orderBy('tipo')->orderBy('placa')->get();

        return Exportar::listado($formato, 'Vehículos', ['Vehículos' => [
            ['Placa', 'Tipo', 'Marca', 'Línea', 'Modelo', 'Cilindraje', 'Conductor', 'SOAT vence', 'Técnico-mecánica vence', 'Póliza vence', 'Kilometraje', 'Activo'],
            $v->map(fn ($x) => [$x->placa, Vehiculo::TIPOS[$x->tipo], $x->marca, $x->linea, $x->modelo, $x->cilindraje, $x->conductor?->nombre,
                $x->soat_vence, $x->tecnomecanica_vence, $x->poliza_vence, $x->kilometraje, $x->activo])->all(),
        ]]);
    }

    /** El diagnóstico (dato de salud) solo sale para SST y gestión humana. */
    public function ausentismo(Request $request, string $formato)
    {
        $inicio = Carbon::createFromFormat('Y-m', $request->query('mes', now()->format('Y-m')))->startOfMonth();
        $fin = $inicio->copy()->endOfMonth();
        $ve = $request->user()->esRol('admin_sst', 'gestion_humana');
        $i = Incapacidad::with('trabajador')->where('desde', '<=', $fin)->where('hasta', '>=', $inicio)->orderBy('desde')->get();

        return Exportar::listado($formato, 'Ausentismo '.$inicio->format('Y-m'), ['Incapacidades' => [
            ['Trabajador', 'Cédula', 'Origen', 'Desde', 'Hasta', 'Días', 'Días en el mes', 'Prórroga', ...($ve ? ['Diagnóstico'] : [])],
            $i->map(fn ($x) => [$x->trabajador->nombre, $x->trabajador->cedula, Incapacidad::ORIGENES[$x->origen], $x->desde, $x->hasta, $x->dias,
                $x->diasEntre($inicio, $fin), $x->prorroga, ...($ve ? [$x->diagnostico] : [])])->all(),
        ]]);
    }
}
