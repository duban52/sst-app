<?php

namespace App\Http\Controllers;

use App\Models\Accion;
use App\Models\Bitacora;
use App\Models\Evento;
use App\Models\EventoArchivo;
use App\Models\Mensaje;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Notifications\EventoReportado;
use App\Support\Exportar;
use App\Support\Pesv;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Reporte e investigación de incidentes, accidentes y enfermedades laborales (Res. 1401 de 2007), y reportes de
 * actos y condiciones inseguras. Flujo: reportado → investigado → cerrado (con todas sus acciones cerradas).
 */
class EventoController extends Controller
{
    public function index(Request $request)
    {
        return view('eventos.index', [
            'eventos' => $this->visibles($request)->with('trabajador')->latest('ocurrido_at')->paginate(25)->withQueryString(),
            'gestiona' => $request->user()->esRol('admin_sst'),
        ]);
    }

    public function create(Request $request)
    {
        return view('eventos.form', [
            'tipo' => $request->query('tipo', 'accidente'),
            'trabajadores' => Trabajador::where('activo', true)->orderBy('nombre')->pluck('nombre', 'id'),
            'vehiculos' => Vehiculo::where('activo', true)->orderBy('placa')->pluck('placa', 'id'),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Evento::TIPOS))],
            'ocurrido_at' => 'required|date|before_or_equal:now',
            'trabajador_id' => [Rule::requiredIf(in_array($request->input('tipo'), Evento::ACCIDENTES, true)), 'nullable',
                Rule::exists('trabajadores', 'id')->where('empresa_id', Tenant::id())],
            'lugar' => 'required|string|max:200',
            'descripcion' => 'required|string|max:5000',
            'lesion' => 'nullable|string|max:100',
            'parte_cuerpo' => 'nullable|string|max:100',
            'testigos' => 'nullable|string|max:1000',
            // Siniestro vial (PESV, Res. 40595 pasos 13 y 21).
            'vial' => 'boolean',
            'vehiculo_id' => ['nullable', Rule::exists('vehiculos', 'id')->where('empresa_id', Tenant::id())],
            'ambito' => ['required_if_accepted:vial', 'nullable', Rule::in(array_keys(Pesv::AMBITOS))],
            'perdida' => ['required_if_accepted:vial', 'nullable', Rule::in(array_keys(Pesv::PERDIDAS))],
            'fotos' => 'nullable|array|max:6',
            'fotos.*' => 'image|max:10240',
        ], [], ['trabajador_id' => 'trabajador afectado', 'ocurrido_at' => 'fecha y hora', 'ambito' => 'tipo de desplazamiento', 'perdida' => 'nivel de pérdida']);
        $datos['vial'] = $request->boolean('vial');
        if (! $datos['vial']) {
            $datos = array_merge($datos, ['vehiculo_id' => null, 'ambito' => null, 'perdida' => null]);
        }

        unset($datos['fotos']);
        $e = Evento::create($datos + ['reportado_por' => $request->user()->id]);
        $this->guardarArchivos($e, ['fotos' => $request->file('fotos', [])], $request->user()->id);
        Bitacora::log('evento_reportado', $e);
        $responsables = User::where('empresa_id', Tenant::id())->where('activo', true)->where('rol', 'admin_sst')->get();
        Notification::send($responsables, new EventoReportado($e));

        return redirect()->route('eventos.show', $e)->with('ok', 'Reporte enviado. SST ya fue avisado por correo.');
    }

    public function show(Request $request, Evento $evento)
    {
        $this->autorizarVer($request, $evento);

        return view('eventos.show', [
            'e' => $evento->load('trabajador', 'reportante', 'acciones.responsable', 'archivos'),
            'equipo' => Trabajador::withTrashed()->whereIn('id', $evento->equipo ?? [])->pluck('nombre'),
            'trabajadores' => Trabajador::where('activo', true)->orderBy('nombre')->pluck('nombre', 'id'),
            'gestiona' => $request->user()->esRol('admin_sst'),
        ]);
    }

    public function furat(Request $request, Evento $evento)
    {
        abort_unless($evento->esAccidente() && $evento->estado !== 'cerrado', 422);
        $datos = $request->validate([
            'furat_radicado' => 'required|string|max:60',
            'furat_at' => 'required|date|before_or_equal:now',
            'soporte' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ], [], ['furat_radicado' => 'número de radicado', 'furat_at' => 'fecha de radicación']);
        unset($datos['soporte']);
        if ($f = $request->file('soporte')) {
            $datos['soporte_path'] = $f->storeAs("eventos/{$evento->empresa_id}", "{$evento->id}-furat.{$f->extension()}");
        }
        $evento->update($datos);
        Bitacora::log('evento_furat', $evento);

        return back()->with('ok', 'FURAT registrado.'.($evento->furat_at->gt($evento->furatLimite()) ? ' Quedó fuera de los 2 días hábiles.' : ''));
    }

    /** Equipo investigador (Res. 1401, art. 7): jefe inmediato, representante del COPASST o vigía y responsable de SST. */
    public function investigar(Request $request, Evento $evento)
    {
        abort_if($evento->estado === 'cerrado' || $evento->tipo === 'condicion', 422);
        $datos = $request->validate([
            'equipo' => 'required|array|min:2', 'equipo.*' => [Rule::exists('trabajadores', 'id')->where('empresa_id', Tenant::id())],
            'agente' => 'nullable|string|max:100',
            'mecanismo' => 'nullable|string|max:100',
            'causas_inmediatas' => 'required|string|max:5000',
            'causas_basicas' => 'required|string|max:5000',
            'conclusiones' => 'required|string|max:5000',
            'dias_incapacidad' => 'nullable|integer|min:0|max:3000',
            'dias_cargados' => 'nullable|integer|min:0|max:6000',
            'perdida' => [Rule::requiredIf($evento->vial), 'nullable', Rule::in(array_keys(Pesv::PERDIDAS))],
            'costo_directo' => 'nullable|integer|min:0|max:99999999999',
            'costo_indirecto' => 'nullable|integer|min:0|max:99999999999',
        ], ['equipo.min' => 'El equipo investigador debe tener al menos 2 personas.'], ['causas_basicas' => 'causas básicas']);

        $datos['dias_incapacidad'] ??= 0;
        $datos['dias_cargados'] ??= 0;
        $evento->update($datos + [
            'investigado_por' => $request->user()->id, 'investigado_at' => $evento->investigado_at ?? now(), 'estado' => 'investigado',
        ]);
        Bitacora::log('evento_investigado', $evento);

        return back()->with('ok', 'Investigación guardada. Agrega las acciones que salen de ella.');
    }

    public function accion(Request $request, Evento $evento)
    {
        abort_if($evento->estado === 'cerrado', 422);
        $datos = $request->validate([
            'descripcion' => 'required|string|max:2000',
            'tipo' => ['required', Rule::in(array_keys(Accion::TIPOS))],
            'responsable_id' => ['nullable', Rule::exists('trabajadores', 'id')->where('empresa_id', Tenant::id())],
            'fecha_limite' => 'required|date|after_or_equal:today',
        ]);
        Accion::create($datos + ['origen' => 'accidente', 'origen_id' => $evento->id,
            'origen_detalle' => Evento::TIPOS[$evento->tipo].' del '.$evento->ocurrido_at->format('d/m/Y'), 'user_id' => $request->user()->id]);

        return back()->with('ok', 'Acción agregada al plan de acciones.');
    }

    public function cerrar(Evento $evento)
    {
        $faltan = array_filter([
            $evento->esAccidente() && ! $evento->furat_at ? 'registrar el FURAT' : null,
            $evento->tipo !== 'condicion' && ! $evento->investigado_at ? 'hacer la investigación' : null,
            $evento->acciones()->where('estado', '!=', 'cerrada')->exists() ? 'cerrar todas sus acciones' : null,
            ($c = $evento->carpetaFaltante()) ? 'completar la carpeta ('.implode(', ', $c).')' : null,
        ]);
        if ($faltan) {
            return back()->with('error', 'Para cerrar falta: '.implode(', ', $faltan).'.');
        }
        $evento->update(['estado' => 'cerrado', 'cerrado_at' => now()]);
        Bitacora::log('evento_cerrado', $evento);

        return back()->with('ok', 'Caso cerrado.');
    }

    /** Carpeta del accidente: datos y soportes de las 10 etapas. */
    public function carpeta(Request $request, Evento $evento)
    {
        abort_if($evento->estado === 'cerrado', 422);
        $datos = $request->validate([
            'version_implicado' => 'nullable|string|max:5000',
            'eps_reportado_at' => 'nullable|date|before_or_equal:today',
            'leccion' => 'nullable|string|max:2000',
            'preventivos' => 'nullable|string|max:5000',
            'arl_cierre_at' => 'nullable|date|before_or_equal:today',
            'archivos' => 'nullable|array',
            'archivos.*' => [Rule::in(array_keys(array_filter(Evento::CARPETA, fn ($c) => $c[1])))],
            'soportes' => 'nullable|array',
            'soportes.*' => 'array|max:10',
            'soportes.*.*' => 'file|mimes:pdf,jpg,jpeg,png,doc,docx|max:10240',
        ], [], ['eps_reportado_at' => 'fecha del reporte a la EPS', 'arl_cierre_at' => 'fecha del cierre ARL']);
        $evento->update(array_intersect_key($datos, array_flip(['version_implicado', 'eps_reportado_at', 'leccion', 'preventivos', 'arl_cierre_at'])));
        $this->guardarArchivos($evento, $request->file('soportes', []), $request->user()->id);
        Bitacora::log('evento_carpeta', $evento);

        return back()->with('ok', 'Carpeta actualizada.'.(($f = $evento->carpetaFaltante()) ? ' Falta: '.implode(', ', $f).'.' : ' Está completa.'));
    }

    private function guardarArchivos(Evento $evento, array $porEtapa, int $userId): void
    {
        foreach ($porEtapa as $etapa => $files) {
            if (! isset(Evento::CARPETA[$etapa]) || ! Evento::CARPETA[$etapa][1]) {
                continue;
            }
            foreach ($files as $f) {
                $evento->archivos()->create(['empresa_id' => $evento->empresa_id, 'etapa' => $etapa, 'nombre' => mb_substr($f->getClientOriginalName(), 0, 200),
                    'path' => $f->store("eventos/{$evento->empresa_id}/{$evento->id}"), 'user_id' => $userId]);
            }
        }
    }

    /** Quien reportó (o SST) puede sumar fotos mientras el caso siga abierto. */
    public function fotos(Request $request, Evento $evento)
    {
        $this->autorizarVer($request, $evento);
        abort_if($evento->estado === 'cerrado', 422, 'El caso ya está cerrado.');
        $request->validate(['fotos' => 'required|array|max:6', 'fotos.*' => 'image|max:10240']);
        abort_if($evento->archivos()->where('etapa', 'fotos')->count() + count($request->file('fotos')) > 12, 422, 'Máximo 12 fotos por reporte.');
        $this->guardarArchivos($evento, ['fotos' => $request->file('fotos')], $request->user()->id);
        Bitacora::log('evento_fotos', $evento);

        return back()->with('ok', 'Fotos agregadas al reporte.');
    }

    public function archivo(Request $request, Evento $evento, EventoArchivo $archivo)
    {
        $this->autorizarVer($request, $evento);
        abort_unless($archivo->evento_id === $evento->id && Storage::exists($archivo->path), 404);

        return Storage::response($archivo->path, $archivo->nombre);
    }

    /** La lección aprendida se divulga como mensaje de autocuidado al terminar cualquier formato. */
    public function divulgar(Evento $evento)
    {
        abort_unless($evento->leccion, 422);
        Mensaje::create(['tipo' => 'tip', 'momento' => 'todos', 'titulo' => 'Lección aprendida', 'texto' => $evento->leccion,
            'politica' => Evento::TIPOS[$evento->tipo].' del '.$evento->ocurrido_at->format('d/m/Y'), 'activo' => true]);
        Bitacora::log('evento_leccion_divulgada', $evento);

        return back()->with('ok', 'La lección aprendida aparecerá a todos al terminar sus formatos. Ver Mensajes de autocuidado.');
    }

    public function soporte(Evento $evento)
    {
        abort_unless($evento->soporte_path && Storage::exists($evento->soporte_path), 404);

        return Storage::download($evento->soporte_path, "furat-evento-{$evento->id}.".pathinfo($evento->soporte_path, PATHINFO_EXTENSION));
    }

    public function exportar(Request $request, string $formato)
    {
        $eventos = $this->visibles($request)->with('trabajador', 'vehiculo')->latest('ocurrido_at')->limit(5000)->get();

        return Exportar::listado($formato, 'Incidentes y accidentes', ['Eventos' => [
            ['No.', 'Tipo', 'Fecha y hora', 'Trabajador', 'Lugar', 'Descripción', 'Lesión', 'Parte del cuerpo', 'Días de incapacidad', 'Días cargados', 'FURAT', 'Investigado', 'Estado', 'Siniestro vial', 'Vehículo', 'Desplazamiento', 'Nivel de pérdida', 'Costo directo', 'Costo indirecto'],
            $eventos->map(fn ($e) => [$e->id, Evento::TIPOS[$e->tipo], $e->ocurrido_at, $e->trabajador?->nombre, $e->lugar, $e->descripcion, $e->lesion, $e->parte_cuerpo,
                $e->dias_incapacidad, $e->dias_cargados, $e->furat_radicado ? "{$e->furat_radicado} ({$e->furat_at->format('d/m/Y')})" : '', $e->investigado_at, Evento::ESTADOS[$e->estado],
                $e->vial ? 'Sí' : 'No', $e->vehiculo?->placa, Pesv::AMBITOS[$e->ambito] ?? '', Pesv::PERDIDAS[$e->perdida] ?? '', $e->costo_directo, $e->costo_indirecto])->all(),
        ]], 'FT-SST-EVE');
    }

    /** Informe de un evento con su investigación y acciones. */
    public function informe(Request $request, Evento $evento, string $formato)
    {
        $this->autorizarVer($request, $evento);
        $e = $evento->load('trabajador', 'reportante', 'acciones.responsable', 'archivos');
        $equipo = Trabajador::withTrashed()->whereIn('id', $e->equipo ?? [])->get()->map(fn ($t) => "{$t->nombre} ({$t->cargo})")->implode(', ');

        return Exportar::listado($formato, 'Investigación '.Evento::TIPOS[$e->tipo].' '.$e->ocurrido_at->format('Y-m-d'), [
            'Reporte' => [['Dato', 'Valor'], [
                ['Tipo', Evento::TIPOS[$e->tipo]], ['Fecha y hora', $e->ocurrido_at], ['Trabajador', $e->trabajador ? "{$e->trabajador->nombre} · CC {$e->trabajador->cedula}" : ''],
                ['Lugar', $e->lugar], ['Descripción', $e->descripcion], ['Lesión', $e->lesion], ['Parte del cuerpo', $e->parte_cuerpo], ['Testigos', $e->testigos],
                ...($e->vial ? [['Siniestro vial', ($e->vehiculo?->placa ? 'Vehículo '.$e->vehiculo->placa.' · ' : '').(Pesv::AMBITOS[$e->ambito] ?? '').' · '.(Pesv::PERDIDAS[$e->perdida] ?? '')],
                    ['Costos', 'Directos $'.number_format((int) $e->costo_directo, 0, ',', '.').' · indirectos $'.number_format((int) $e->costo_indirecto, 0, ',', '.')]] : []),
                ['Reportó', $e->reportante->name.' el '.$e->created_at->format('d/m/Y H:i')],
                ['FURAT', $e->furat_radicado ? "{$e->furat_radicado}, radicado el {$e->furat_at->format('d/m/Y')}" : 'Sin registrar'],
            ]],
            'Investigación' => [['Dato', 'Valor'], [
                ['Equipo investigador', $equipo], ['Agente', $e->agente], ['Mecanismo', $e->mecanismo], ['Causas inmediatas', $e->causas_inmediatas],
                ['Causas básicas', $e->causas_basicas], ['Conclusiones', $e->conclusiones], ['Días de incapacidad', $e->dias_incapacidad], ['Días cargados', $e->dias_cargados],
                ['Investigado el', $e->investigado_at], ['Estado', Evento::ESTADOS[$e->estado]],
            ]],
            'Acciones' => [['Acción', 'Tipo', 'Responsable', 'Fecha límite', 'Estado', 'Cierre'],
                $e->acciones->map(fn ($a) => [$a->descripcion, Accion::TIPOS[$a->tipo], $a->responsable?->nombre, $a->fecha_limite, ucfirst($a->estado), $a->cierre])->all()],
            ...($e->esAccidente() ? ['Carpeta' => [['Etapa', 'Estado', 'Detalle', 'Soportes'], collect($e->carpeta())->map(fn ($c, $k) => [$c[0],
                $c[1] === null ? 'No aplica' : ($c[1] ? 'Cumple' : 'Falta'), $c[2], $e->archivos->where('etapa', $k)->pluck('nombre')->implode(', ')])->values()->all()]] : []),
        ], 'FT-SST-INV');
    }

    private function visibles(Request $request)
    {
        return Evento::query()->unless($request->user()->esRol('admin_sst', 'supervisor', 'gerencia', 'auditor'),
            fn ($q) => $q->where('reportado_por', $request->user()->id));
    }

    private function autorizarVer(Request $request, Evento $e): void
    {
        abort_unless($request->user()->esRol('admin_sst', 'supervisor', 'gerencia', 'auditor') || $e->reportado_por === $request->user()->id, 403);
    }
}
