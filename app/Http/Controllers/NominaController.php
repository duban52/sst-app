<?php

namespace App\Http\Controllers;

use App\Models\Registro;
use App\Models\Trabajador;
use App\Support\Exportar;
use App\Support\Novedades;
use App\Support\NovedadesExcel;
use Illuminate\Http\Request;

/** Reporte de novedades de nómina: horas extra aprobadas, permisos laborales e incapacidades del período. */
class NominaController extends Controller
{
    public function index(Request $request)
    {
        [$desde, $hasta, $trabajador] = $this->filtros($request);

        return view('nomina.index', [
            'desde' => $desde, 'hasta' => $hasta, 'trabajador' => $trabajador,
            'datos' => Novedades::periodo($desde, $hasta, $trabajador),
            'trabajadores' => Trabajador::orderBy('nombre')->pluck('nombre', 'id'),
        ]);
    }

    public function exportar(Request $request, string $formato)
    {
        abort_unless(in_array($formato, ['excel', 'pdf'], true), 404);
        [$desde, $hasta, $trabajador] = $this->filtros($request);
        $datos = Novedades::periodo($desde, $hasta, $trabajador);
        $archivo = 'Novedades de nomina '.$desde->format('Ymd').'-'.$hasta->format('Ymd');
        $empresa = Registro::empresaActual();

        return $formato === 'excel'
            ? NovedadesExcel::descargar($empresa, $desde, $hasta, $datos, $request->user(), $archivo)
            : Exportar::pdf('pdf.nomina', ['empresa' => $empresa, 'titulo' => 'Novedades de nómina', 'codigo' => 'FT-GH-NOV-01',
                'desde' => $desde, 'hasta' => $hasta, 'datos' => $datos, 'elaboro' => $request->user()], $archivo, 'landscape');
    }

    private function filtros(Request $request): array
    {
        $t = $request->validate(['trabajador' => ['nullable', 'integer']])['trabajador'] ?? null;

        return [...Novedades::rango($request->query('desde'), $request->query('hasta')), $t ? (int) $t : null];
    }
}
