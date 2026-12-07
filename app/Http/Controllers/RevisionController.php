<?php

namespace App\Http\Controllers;

use App\Models\Accion;
use App\Models\Registro;
use App\Support\Exportar;
use App\Support\Indicadores;
use App\Support\Tenant;

/** Revisión por la alta dirección (Decreto 1072, 2.2.4.6.31): el sistema arma los insumos y la gerencia firma el acta. */
class RevisionController extends Controller
{
    public function index()
    {
        return view('revision.index', $this->insumos() + [
            'actas' => Registro::where('clave', 'revision_direccion')->with('firmas')->latest()->get(),
            'puedeRegistrar' => request()->user()->esRol('admin_sst', 'gerencia'),
        ]);
    }

    public function exportar(string $formato)
    {
        $i = $this->insumos();
        $componentes = array_map(fn ($t) => [$t[0], $t[2], $t[3]], $i['tarjetas']);
        $indicadores = array_map(fn ($k, $n) => [$n[0], $n[2], $i['indicadores'][$k] ?? '—'], array_keys(Indicadores::NOMBRES), Indicadores::NOMBRES);
        $acciones = $i['acciones']->map(fn ($g, $o) => [Accion::ORIGENES[$o] ?? $o, $g->where('estado', 'abierta')->count(), $g->where('estado', 'cerrada')->count()])->values()->all();

        return Exportar::listado($formato, 'Insumos para la revisión por la dirección '.now()->year, [
            'Componentes' => [['Componente', 'Resultado', 'Detalle'], $componentes],
            'Indicadores' => [['Indicador', 'Periodicidad', 'Acumulado del año'], $indicadores],
            'Acciones' => [['Origen', 'Abiertas', 'Cerradas'], $acciones],
        ], 'FT-SST-REV');
    }

    private function insumos(): array
    {
        $meses = Indicadores::anio(Tenant::id(), now()->year);

        return [
            'tarjetas' => SistemaController::tarjetas(),
            'indicadores' => $meses->isEmpty() ? [] : Indicadores::valores($meses),
            'acciones' => Accion::all()->groupBy('origen'),
        ];
    }
}
