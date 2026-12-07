<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Support\Exportar;
use App\Support\Indicadores;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Tablero de los indicadores mínimos de la Res. 0312 con su tendencia mensual. */
class IndicadorController extends Controller
{
    public function index(Request $request)
    {
        $anio = $this->anio($request);
        $meses = Indicadores::anio(Tenant::id(), $anio);

        return view('indicadores.index', [
            'anio' => $anio, 'meses' => $meses, 'serie' => $meses->isEmpty() ? [] : Indicadores::serie($meses),
            'puedeRecalcular' => $request->user()->esRol('admin_sst'),
        ]);
    }

    public function recalcular(Request $request)
    {
        $datos = $request->validate(['anio' => 'required|integer|min:2000|max:'.now()->year, 'mes' => 'required|integer|between:1,12']);
        abort_if(now()->startOfMonth()->lte(now()->setDate($datos['anio'], $datos['mes'], 1)->startOfMonth()), 422, 'El mes en curso se calcula solo.');
        $fila = Indicadores::guardar(Tenant::id(), $datos['anio'], $datos['mes']);
        Bitacora::log('indicadores_recalculados', $fila);

        return back()->with('ok', 'Indicadores de '.Indicadores::MESES[$datos['mes']].' '.$datos['anio'].' recalculados.');
    }

    public function exportar(Request $request, string $formato)
    {
        $anio = $this->anio($request);
        $meses = Indicadores::anio(Tenant::id(), $anio);
        $serie = $meses->isEmpty() ? [] : Indicadores::serie($meses);

        $enc = array_merge(['Indicador', 'Periodicidad'], array_map(fn ($m) => Indicadores::MESES[$m], array_keys($serie)));
        $tabla = [];
        foreach (Indicadores::NOMBRES as $k => [$nombre, , $periodo]) {
            $tabla[] = array_merge([$nombre, $periodo], array_map(fn ($v) => $v[$k], array_values($serie)));
        }
        $encDatos = ['Mes', 'Trabajadores', 'Accidentes', 'Mortales', 'Días perdidos y cargados', 'EL nuevas', 'EL nuevas y antiguas', 'Días de ausencia médica', 'Días programados'];
        $datos = [];
        foreach ($meses as $m => $f) {
            $datos[] = [Indicadores::MESES[$m], $f->trabajadores, $f->accidentes, $f->mortales, $f->dias_perdidos, $f->el_nuevos, $f->el_total, $f->dias_ausencia, $f->dias_programados];
        }

        return Exportar::listado($formato, "Indicadores del SG-SST {$anio}", ['Indicadores' => [$enc, $tabla], 'Datos del mes' => [$encDatos, $datos]], 'FT-SST-IND');
    }

    private function anio(Request $request): int
    {
        return min(max((int) $request->query('anio', now()->year), 2000), now()->year);
    }
}
