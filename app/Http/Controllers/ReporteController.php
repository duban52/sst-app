<?php

namespace App\Http\Controllers;

use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\Vehiculo;
use App\Support\Cumplimiento;
use App\Support\Exportar;
use Illuminate\Http\Request;

/**
 * Reportes de cumplimiento (en pantalla, Excel y PDF): preoperacional por día, actividad por trabajador y pendientes.
 * Gerencia, SST, supervisores y auditores ven los tres; gestión humana solo el del preoperacional (para nómina).
 */
class ReporteController extends Controller
{
    public const REPORTES = [
        'preoperacional' => 'Cumplimiento del preoperacional',
        'actividad' => 'Formatos por trabajador',
        'pendientes' => 'Registros pendientes',
    ];

    public function index(Request $request, string $reporte = 'preoperacional')
    {
        [$desde, $hasta, $filtros] = $this->filtros($request, $reporte);

        return view('reportes.index', [
            'reporte' => $reporte, 'desde' => $desde, 'hasta' => $hasta, 'filtros' => $filtros,
            'reportes' => $this->disponibles($request),
            'datos' => $this->datos($reporte, $desde, $hasta, $filtros),
            'trabajadores' => Trabajador::where('activo', true)->orderBy('nombre')->pluck('nombre', 'id'),
        ]);
    }

    public function exportar(Request $request, string $reporte, string $formato)
    {
        abort_unless(in_array($formato, ['excel', 'pdf'], true), 404);
        [$desde, $hasta, $filtros] = $this->filtros($request, $reporte);
        $datos = $this->datos($reporte, $desde, $hasta, $filtros);
        $periodo = $desde->format('d/m/Y').' a '.$hasta->format('d/m/Y');
        $titulo = self::REPORTES[$reporte].' '.$periodo;

        return match ($reporte) {
            'preoperacional' => $formato === 'excel'
                ? Exportar::excel(self::REPORTES[$reporte].' '.$desde->format('Ymd').'-'.$hasta->format('Ymd'), $this->hojasPreop($datos))
                : Exportar::pdf('pdf.cumplimiento', ['empresa' => Registro::empresaActual(), 'titulo' => self::REPORTES[$reporte], 'periodo' => $periodo, 'datos' => $datos, 'filtros' => $this->textoFiltros($filtros)],
                    self::REPORTES[$reporte].' '.$desde->format('Ymd'), 'landscape'),
            'actividad' => Exportar::listado($formato, $titulo, ['Formatos por trabajador' => [
                ['Trabajador', 'Cédula', 'Cargo', ...array_values($datos['tipos']), 'Total', 'Firmas pendientes'],
                $datos['filas']->map(fn ($f) => [$f['trabajador']->nombre, $f['trabajador']->cedula, $f['trabajador']->cargo, ...array_values($f['conteo']), $f['total'], $f['pendientes']])->all(),
            ]]),
            'pendientes' => Exportar::listado($formato, $titulo, ['Pendientes' => [
                ['No.', 'Fecha', 'Formato', 'Diligenció', 'Vehículo', 'Estado', 'Novedad'],
                $datos->map(fn ($p) => [$p['registro']->id, $p['registro']->diligenciado_at ?? $p['registro']->created_at, $p['registro']->titulo(),
                    $p['registro']->user->name, $p['registro']->vehiculo?->placa, Registro::ESTADOS[$p['registro']->estado] ?? $p['registro']->estado, $p['novedad']])->all(),
            ]]),
        };
    }

    /** Fechas acotadas y filtros válidos; gestión humana solo entra al del preoperacional. */
    private function filtros(Request $request, string $reporte): array
    {
        abort_unless(isset($this->disponibles($request)[$reporte]), $request->user()->rol === 'gestion_humana' && isset(self::REPORTES[$reporte]) ? 403 : 404);
        [$desde, $hasta] = Cumplimiento::rango($request->query('desde'), $request->query('hasta'));
        $q = $request->validate([
            'trabajador' => ['nullable', 'integer'],
            'jornada' => ['nullable', 'in:'.implode(',', array_keys(Cumplimiento::JORNADAS))],
            'vehiculo_tipo' => ['nullable', 'in:'.implode(',', array_keys(Vehiculo::TIPOS))],
            'tipo' => ['nullable', 'in:'.implode(',', array_keys(RegistroController::LISTAS))],
            'festivos' => ['nullable', 'in:0,1'],
            'solo_sin' => ['nullable', 'in:0,1'],
        ]);
        // Sin filtro elegido, la jornada y los festivos son los que la empresa definió (o el estándar: lunes a sábado sin festivos).
        $empresa = Registro::empresaActual();
        $q['jornada'] ??= $empresa?->ajuste('jornada') ?? 'lun-sab';
        $q['festivos'] = isset($q['festivos']) ? $q['festivos'] === '1' : (bool) ($empresa?->ajuste('festivos') ?? true);

        return [$desde, $hasta, $q];
    }

    private function disponibles(Request $request): array
    {
        return $request->user()->esRol('gerencia', 'admin_sst', 'supervisor', 'auditor')
            ? self::REPORTES
            : ['preoperacional' => self::REPORTES['preoperacional']];
    }

    private function datos(string $reporte, $desde, $hasta, array $filtros)
    {
        return match ($reporte) {
            'preoperacional' => Cumplimiento::preoperacional($desde, $hasta, $filtros),
            'actividad' => Cumplimiento::actividad($desde, $hasta, $filtros),
            'pendientes' => Cumplimiento::pendientes($desde, $hasta, $filtros),
        };
    }

    /** Resumen, detalle de incumplimientos (el que usa nómina) y la matriz día a día. */
    private function hojasPreop(array $d): array
    {
        $sim = fn ($e) => Cumplimiento::ESTADOS[$e][0];

        return [
            'Resumen' => [
                ['Trabajador', 'Cédula', 'Cargo', 'Vehículo(s)', 'Días exigidos', 'Diligenciados', 'No diligenciados', 'Justificados', 'No aptos', '% cumplimiento'],
                $d['filas']->map(fn ($f) => [$f['trabajador']->nombre, $f['trabajador']->cedula, $f['trabajador']->cargo, $f['placas'],
                    $f['exigidos'], $f['cumplidos'], $f['faltas'], $f['justificados'], $f['no_aptos'], $f['pct']])->all(),
            ],
            'Incumplimientos' => [
                ['Fecha', 'Día', 'Trabajador', 'Cédula', 'Cargo', 'Vehículo(s)'],
                $d['detalle']->map(fn ($x) => [$x['fecha'], ucfirst($x['fecha']->locale('es')->dayName), $x['trabajador']->nombre, $x['trabajador']->cedula, $x['trabajador']->cargo, $x['placas']])->all(),
            ],
            'Matriz diaria' => [
                ['Trabajador', 'Cédula', ...$d['dias']->map(fn ($x) => $x->format('d/m'))->all()],
                $d['filas']->map(fn ($f) => [$f['trabajador']->nombre, $f['trabajador']->cedula, ...array_map($sim, array_values($f['dias']))])->all(),
            ],
            'Convenciones' => [
                ['Símbolo', 'Significado'],
                collect(Cumplimiento::ESTADOS)->filter(fn ($e) => $e[0] !== '')->map(fn ($e) => [$e[0], $e[1]])->values()
                    ->push(['Jornada', $d['totales']['jornada'].($d['totales']['festivos'] ? ', sin festivos' : ', festivos incluidos')])->all(),
            ],
        ];
    }

    private function textoFiltros(array $f): string
    {
        return collect([
            Cumplimiento::JORNADAS[$f['jornada'] ?? 'lun-sab'].($f['festivos'] ? ', sin festivos' : ', con festivos'),
            ! empty($f['vehiculo_tipo']) ? 'Vehículos: '.Vehiculo::TIPOS[$f['vehiculo_tipo']] : null,
            ! empty($f['trabajador']) ? 'Trabajador: '.Trabajador::find($f['trabajador'])?->nombre : null,
        ])->filter()->implode(' · ');
    }
}
