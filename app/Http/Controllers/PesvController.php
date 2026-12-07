<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Bitacora;
use App\Models\Comparendo;
use App\Models\Contratista;
use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Mantenimiento;
use App\Models\MetaPesv;
use App\Models\PesvPaso;
use App\Models\PruebaConductor;
use App\Models\Registro;
use App\Models\RiesgoVial;
use App\Models\Trabajador;
use App\Models\Vehiculo;
use App\Support\Exportar;
use App\Support\Pesv;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Plan Estratégico de Seguridad Vial: tablero, evaluación de los 24 pasos, indicadores y reporte de autogestión (Res. 40595 de 2022). */
class PesvController extends Controller
{
    public function index(Request $request)
    {
        $anio = min((int) $request->query('anio', now()->year), now()->year);
        $empresa = Empresa::findOrFail(Tenant::id());
        $datos = Pesv::datos($empresa);

        return view('pesv.index', $datos + [
            'anio' => $anio, 'empresa' => $empresa, 'pasos' => PesvPaso::where('anio', $anio)->get()->keyBy('paso'),
            'cumplimiento' => $this->cumplimiento($anio, $datos['nivel']), 'indicadores' => Pesv::indicadores($anio),
            'pendientes' => $this->pendientes($anio, $datos), 'puedeEditar' => $request->user()->esRol('admin_sst'),
        ]);
    }

    public function guardar(Request $request)
    {
        $datos = $request->validate([
            'anio' => 'required|integer|min:2000|max:'.now()->year,
            'pasos' => 'required|array', 'pasos.*.estado' => ['required', Rule::in(array_keys(Pesv::ESTADOS))],
            'pasos.*.evidencia' => 'nullable|string|max:2000', 'pasos.*.justificacion' => 'nullable|string|max:2000',
        ]);
        $errores = [];
        foreach ($datos['pasos'] as $n => $p) {
            abort_unless(isset(Pesv::PASOS[$n]), 422);
            if ($p['estado'] === 'no_aplica' && blank($p['justificacion'] ?? null)) {
                $errores["pasos.$n.justificacion"] = "Paso $n: un paso que no aplica necesita la justificación documentada.";
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        foreach ($datos['pasos'] as $n => $p) {
            $fila = PesvPaso::where(['anio' => $datos['anio'], 'paso' => $n])->first() ?? new PesvPaso(['anio' => $datos['anio'], 'paso' => $n]);
            $fila->fill(['estado' => $p['estado'], 'evidencia' => $p['evidencia'] ?? null, 'justificacion' => $p['justificacion'] ?? null])->save();
        }
        Bitacora::log('pesv_pasos_evaluados', null, ['anio' => $datos['anio']]);

        return redirect()->route('pesv.index', ['anio' => $datos['anio']])->with('ok', 'Evaluación de los pasos guardada.');
    }

    public function configurar(Request $request)
    {
        $datos = $request->validate(['pesv_misionalidad' => 'required|in:1,2', 'representante_legal' => 'nullable|string|max:150']);
        $empresa = Empresa::findOrFail(Tenant::id());
        $empresa->update($datos);
        Bitacora::log('pesv_configurado', $empresa);

        return back()->with('ok', 'Datos del PESV guardados.');
    }

    /** Reporte de autogestión (paso 20, literales a-l), evaluación de pasos, indicadores y diagnóstico (paso 5) en un solo archivo. */
    public function exportar(Request $request, string $formato)
    {
        $anio = min((int) $request->query('anio', now()->year), now()->year);
        $empresa = Empresa::findOrFail(Tenant::id());
        $d = Pesv::datos($empresa);
        $pasos = PesvPaso::where('anio', $anio)->get()->keyBy('paso');
        $si = fn ($b) => $b ? 'Sí' : 'No';
        $vehiculos = Vehiculo::where('activo', true)->orderBy('placa')->get();
        $comparendos = Comparendo::where('anio', $anio)->get();
        $siniestros = Evento::where('vial', true)->whereYear('ocurrido_at', $anio)->with('vehiculo', 'trabajador')->orderBy('ocurrido_at')->get();
        $auditoria = Auditoria::where('sistema', 'pesv')->where('anio', $anio)->latest('fecha')->first();
        $cumplimiento = $this->cumplimiento($anio, $d['nivel']);
        $metas = MetaPesv::where('anio', $anio)->get();
        $riesgos = RiesgoVial::where('anio', $anio)->get();
        $contratistas = Contratista::where('estado', 'activo')->orderBy('nombre')->get();
        $capacitados = Registro::where('clave', 'capacitacion')->whereYear('created_at', $anio)->get(['respuestas'])
            ->filter(fn ($r) => ($r->respuestas['seguridad_vial'] ?? null) === 'Si')->flatMap(fn ($r) => (array) ($r->respuestas['asistentes'] ?? []))->countBy();
        // Actor vial de cada colaborador según la última encuesta sociodemográfica (medio de transporte al trabajo).
        $actores = ['Moto' => 'Motociclistas', 'Carro' => 'Conductores de carro', 'Bicicleta' => 'Ciclistas', 'Transporte público' => 'Pasajeros', 'A pie' => 'Peatones'];
        $transporte = Registro::where('clave', 'sociodemografica')->latest()->get(['respuestas'])->unique(fn ($r) => $r->respuestas['trabajador'] ?? null)
            ->countBy(fn ($r) => $actores[$r->respuestas['transporte'] ?? ''] ?? 'Sin dato');
        $lider = $d['lider'];

        $reporte = [
            ['a) Organización', "{$empresa->nombre} · NIT {$empresa->nit} · ".collect([$empresa->direccion, $empresa->ciudad, $empresa->telefono])->filter()->implode(' · ')],
            ['b) Líder del PESV', $lider ? "{$lider->nombre} · {$lider->cargo} · ".($lider->user?->email ?? 'sin correo') : 'Sin designar'],
            ['c) Auditores del último año', Auditoria::where('sistema', 'pesv')->where('anio', $anio)->get()->map(fn ($a) => "{$a->auditor} ({$a->competencia})")->implode('; ') ?: 'Sin auditoría registrada'],
            ['d) Representante legal', $empresa->representante_legal ?: 'Sin registrar'],
            ['e) Misionalidad y tamaño', ($empresa->pesv_misionalidad == 1 ? 'Misionalidad 1 (transporte)' : 'Misionalidad 2 (otra actividad)').' · nivel '.(Pesv::NIVELES[$d['nivel']] ?? 'no obligada')." · {$d['flota']} vehículos · {$d['conductores']->count()} conductores"],
            ['f) Vehículos', $vehiculos->groupBy(fn ($v) => (Pesv::PROPIEDAD[$v->propiedad] ?? $v->propiedad).' - '.Vehiculo::TIPOS[$v->tipo])->map->count()->map(fn ($n, $k) => "$k: $n")->implode(' · ') ?: 'Ninguno'],
            ['g) Colaboradores por actor vial', "Conductores al servicio de la empresa: {$d['conductores']->count()} · ".$transporte->map(fn ($n, $k) => "$k: $n")->implode(' · ')],
            ['h) Contratistas', $contratistas->count().' activos: '.$contratistas->map(fn ($k) => $k->nombre.($k->pesv ? '' : ' (seguridad vial sin verificar)'))->implode(', ')],
            ['i) Objetivos y metas', $metas->count().' metas, '.$metas->where('alcanzada', true)->count().' alcanzadas: '.$metas->pluck('meta')->implode('; ')],
            ['j) Programas de gestión de riesgos', $riesgos->whereNotNull('programa')->countBy('programa')->map(fn ($n, $k) => "$k: $n riesgos")->implode(' · ') ?: 'Sin programas asociados a riesgos'],
            ['k) Infracciones de tránsito por código', $comparendos->countBy('codigo')->map(fn ($n, $k) => "$k: $n")->implode(' · ') ?: 'Ninguna registrada'],
            ['l) Última auditoría', $auditoria ? "{$auditoria->fecha->format('d/m/Y')} por {$auditoria->auditor} · cumplimiento de los pasos: {$cumplimiento}%" : "Sin auditoría del PESV en $anio · cumplimiento de los pasos: {$cumplimiento}%"],
        ];

        $ind = Pesv::indicadores($anio);
        $hojas = [
            "Reporte de autogestión $anio" => [['Literal', 'Dato'], $reporte],
            'Evaluación de los 24 pasos' => [['Paso', 'Nombre', 'Fase', 'Aplica', 'Estado', 'Evidencia', 'Justificación'],
                collect(Pesv::PASOS)->map(fn ($p, $n) => [$n, $p[0], $p[1], $si(Pesv::aplica($n, $d['nivel'])), Pesv::ESTADOS[$pasos[$n]->estado ?? 'sin_verificar'],
                    $pasos[$n]->evidencia ?? '', $pasos[$n]->justificacion ?? ''])->values()->all()],
            'Indicadores' => [['No.', 'Indicador', 'T1', 'T2', 'T3', 'T4', 'Año', 'Unidad'],
                array_map(fn ($i) => [$i['numero'], $i['nombre'], ...array_map(fn ($q) => $i['trimestres'][$q] ?? '', [1, 2, 3, 4]), $i['anio'], $i['unidad']], $ind)],
            'Diagnóstico: conductores' => [['Conductor', 'Cédula', 'Cargo', 'Licencia', 'Licencia vence', 'Infracciones', 'Pendientes de pago', 'Siniestros viales', 'Capacitaciones viales', 'Pruebas'],
                $d['conductores']->map(fn ($t) => [$t->nombre, $t->cedula, $t->cargo, $t->licencia_categoria, $t->licencia_vence,
                    $comparendos->where('trabajador_id', $t->id)->count(), $comparendos->where('trabajador_id', $t->id)->where('estado', 'pendiente')->count(),
                    $siniestros->where('trabajador_id', $t->id)->count(), $capacitados[$t->id] ?? 0,
                    PruebaConductor::where('anio', $anio)->where('trabajador_id', $t->id)->count()])->all()],
            'Diagnóstico: vehículos' => [['Placa', 'Tipo', 'Propiedad', 'Marca y línea', 'Modelo', 'Kilometraje', 'SOAT', 'Técnico-mecánica', 'Próximo mantenimiento', 'Siniestros'],
                $vehiculos->map(fn ($v) => [$v->placa, Vehiculo::TIPOS[$v->tipo], Pesv::PROPIEDAD[$v->propiedad] ?? $v->propiedad, trim("{$v->marca} {$v->linea}"), $v->modelo, $v->kilometraje,
                    $v->soat_vence, $v->tecnomecanica_vence, Mantenimiento::where('vehiculo_id', $v->id)->latest('fecha')->value('proxima_fecha'),
                    $siniestros->where('vehiculo_id', $v->id)->count()])->all()],
            'Contratistas' => [['Contratista', 'NIT', 'Actividad', 'ARL hasta', 'Seguridad vial verificada'],
                $contratistas->map(fn ($k) => [$k->nombre, $k->nit, $k->actividad, $k->arl_vence, $si($k->pesv)])->all()],
            'Siniestros viales' => [['Fecha', 'Desplazamiento', 'Nivel de pérdida', 'Vehículo', 'Colaborador', 'Costos', 'Estado'],
                $siniestros->map(fn ($e) => [$e->ocurrido_at, Pesv::AMBITOS[$e->ambito] ?? '', Pesv::PERDIDAS[$e->perdida] ?? '', $e->vehiculo?->placa, $e->trabajador?->nombre,
                    $e->costo_directo + $e->costo_indirecto, Evento::ESTADOS[$e->estado]])->all()],
        ];
        Bitacora::log('pesv_exportado', null, ['anio' => $anio, 'formato' => $formato]);

        return Exportar::listado($formato, "PESV $anio - reporte de autogestión y diagnóstico", $hojas, 'FT-PESV-RAG');
    }

    /** % de pasos que cumplen sobre los que aplican al nivel (los no aplicables justificados salen de la base). */
    private function cumplimiento(int $anio, ?string $nivel): int
    {
        $evaluados = PesvPaso::where('anio', $anio)->pluck('estado', 'paso');
        $aplican = collect(array_keys(Pesv::PASOS))->filter(fn ($n) => Pesv::aplica($n, $nivel) && ($evaluados[$n] ?? null) !== 'no_aplica');

        return $aplican->count() ? (int) round(100 * $aplican->filter(fn ($n) => ($evaluados[$n] ?? null) === 'cumple')->count() / $aplican->count()) : 0;
    }

    /** Lo que la norma exige y la app no encuentra registrado. */
    private function pendientes(int $anio, array $d): array
    {
        $p = [];
        if (! $d['lider']) {
            $p[] = ['Designar al líder del PESV (paso 1): regístralo en Comités como "Comité de seguridad vial" con rol "Líder del PESV".', route('matrices.create', 'comites')];
        }
        if (in_array($d['nivel'], ['E', 'A'], true) && $d['comite'] < 3) {
            $p[] = ['El comité de seguridad vial necesita al menos 3 integrantes (paso 2).', route('matrices.index', 'comites')];
        }
        if (! RiesgoVial::where('anio', $anio)->exists()) {
            $p[] = ["Identificar los riesgos viales de $anio (paso 6).", route('matrices.index', ['riesgos_viales', 'anio' => $anio])];
        }
        if (! Auditoria::where('sistema', 'pesv')->where('anio', $anio)->exists()) {
            $p[] = ["Hacer la auditoría anual del PESV de $anio (paso 22), con un auditor distinto al líder.", route('matrices.index', ['auditorias', 'anio' => $anio])];
        }
        $simulacro = Registro::where('clave', 'simulacro')->whereYear('created_at', $anio)->get(['respuestas'])->contains(fn ($r) => ($r->respuestas['amenaza'] ?? null) === 'Siniestro vial');
        if (! $simulacro) {
            $p[] = ["Hacer el simulacro anual de siniestro vial de $anio (paso 12).", route('registros.create', 'simulacro')];
        }
        $sinLicencia = $d['conductores']->filter(fn (Trabajador $t) => ! $t->licencia_vence || $t->licencia_vence->isPast());
        if ($sinLicencia->isNotEmpty()) {
            $p[] = ['Conductores con licencia vencida o sin registrar: '.$sinLicencia->pluck('nombre')->implode(', ').'.', route('trabajadores.index')];
        }
        if (now()->month === 1 || now()->month === 12) {
            $p[] = ['El reporte de autogestión del año va a la entidad verificadora a más tardar el 31 de enero (paso 20). Descárgalo abajo.', null];
        }

        return $p;
    }
}
