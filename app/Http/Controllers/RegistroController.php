<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Bitacora;
use App\Models\Firma;
use App\Models\Mantenimiento;
use App\Models\Plantilla;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Capacitaciones;
use App\Support\Exportar;
use App\Support\Formato;
use App\Support\Mensajes;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Diligenciamiento de cualquier formato (preoperacionales, ATS, permiso de alturas).
 * Lo fijo sale de los maestros (trabajadores, vehículos) y de la memoria del último registro;
 * solo se pide lo que cambia.
 */
class RegistroController extends Controller
{
    public const LISTAS = [
        'preop' => 'Preoperacionales',
        'ats' => 'Análisis de trabajo seguro',
        'alturas' => 'Permisos de trabajo en alturas',
        'inspecciones' => 'Inspecciones',
        'epp' => 'Entregas de EPP',
        'permisos' => 'Permisos laborales',
        'capacitaciones' => 'Capacitaciones',
        'actas' => 'Actas de comités',
        'simulacros' => 'Simulacros',
        'revisiones' => 'Revisiones por la dirección',
        'sociodemografica' => 'Encuestas sociodemográficas',
        'cambios' => 'Gestión del cambio',
        'emergencias' => 'Análisis de vulnerabilidad',
        'rescate' => 'Planes de rescate en alturas',
        'rendicion' => 'Rendición de cuentas',
        'desplazamientos' => 'Planificación de desplazamientos',
        'vias' => 'Inspección de vías',
    ];

    /** Qué claves de formato entran en cada listado (patrón LIKE). */
    public const CLAVES = ['preop' => 'preop_%', 'ats' => 'ats', 'alturas' => 'alturas', 'inspecciones' => 'insp_%', 'epp' => 'epp', 'permisos' => 'permiso', 'capacitaciones' => 'capacitacion', 'actas' => 'acta_comite', 'simulacros' => 'simulacro', 'revisiones' => 'revision_direccion', 'sociodemografica' => 'sociodemografica', 'cambios' => 'gestion_cambio', 'emergencias' => 'vulnerabilidad', 'rescate' => 'plan_rescate', 'rendicion' => 'rendicion_cuentas', 'desplazamientos' => 'desplazamiento', 'vias' => 'insp_vias'];

    public function index(Request $request, string $lista)
    {
        abort_unless(isset(self::LISTAS[$lista]), 404);
        $registros = Registro::visibles($request->user())
            ->where('clave', 'like', self::CLAVES[$lista])
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->when($request->query('resultado'), fn ($q, $r) => $q->where('resultado', $r))
            ->when($lista === 'capacitaciones' && $request->query('categoria'), fn ($q) => $q->where('respuestas->categoria', $request->query('categoria')))
            ->with(['user', 'vehiculo', 'firmas'])
            ->latest()->paginate(25)->withQueryString();
        $formatos = Plantilla::where('clave', 'like', self::CLAVES[$lista])->orderBy('nombre')->get()->filter->puedeCrear($request->user())->values();

        // Quien no entrega EPP ni programa capacitaciones solo ve lo suyo: lo que recibió y a lo que asistió.
        $titulo = match (true) {
            $lista === 'epp' && $formatos->isEmpty() => 'Mis EPP recibidos',
            $lista === 'capacitaciones' && $formatos->isEmpty() => 'Mis capacitaciones',
            default => self::LISTAS[$lista],
        };

        return view('registros.index', [
            'registros' => $registros, 'lista' => $lista, 'titulo' => $titulo,
            'formatos' => $formatos,
            'nombres' => in_array($lista, ['permisos', 'epp']) ? Trabajador::withTrashed()->pluck('nombre', 'id') : [],
        ]);
    }

    /** Elegir vehículo para el preoperacional: primero los asignados al usuario. */
    public function elegirVehiculo(Request $request)
    {
        $tid = $request->user()->trabajador?->id;
        $vehiculos = Vehiculo::where('activo', true)->orderByRaw('conductor_id = ? desc', [$tid ?? 0])->orderBy('placa')->get();
        $hechosHoy = Registro::whereDate('created_at', today())->where('user_id', $request->user()->id)->pluck('vehiculo_id')->all();

        if ($vehiculos->where('conductor_id', $tid)->count() === 1 && ! $request->has('todos') && ! in_array($vehiculos->first()->id, $hechosHoy)) {
            return redirect()->route('registros.create', ['clave' => Plantilla::PREOP[$vehiculos->first()->tipo], 'vehiculo' => $vehiculos->first()->id]);
        }

        return view('registros.vehiculos', compact('vehiculos', 'tid', 'hechosHoy'));
    }

    public function create(Request $request, string $clave)
    {
        $plantilla = Plantilla::deClave($clave);
        $this->exigirPuedeCrear($request, $plantilla);
        $vehiculo = null;
        if ($plantilla->esPreoperacional()) {
            $vehiculo = Vehiculo::where('activo', true)->findOrFail($request->query('vehiculo'));
            abort_unless(Plantilla::PREOP[$vehiculo->tipo] === $clave, 404);
        }
        $this->exigirTrabajador($request, $plantilla);

        $ultimo = Registro::where('clave', $clave)
            ->when($vehiculo, fn ($q) => $q->where('vehiculo_id', $vehiculo->id), fn ($q) => $q->where('user_id', $request->user()->id))
            ->latest('id')->first();
        $valores = Formato::memoria($plantilla->definicion, $ultimo?->respuestas);

        // Permiso de alturas desde un ATS, o ATS desde un permiso: se trae todo lo que coincide y solo queda abierto lo que falta.
        $origen = null;
        if ($request->query('desde')) {
            $origen = $this->origen($request, $request->query('desde'), $clave);
            abort_unless($origen, 404);
            $valores = array_merge($valores, $this->traer($origen, $plantilla->definicion));
            if ($clave === 'ats') {
                $valores['permisos'] = array_values(array_unique([...(array) ($valores['permisos'] ?? []), 'Trabajo en alturas']));
            }
        }

        foreach (Formato::campos($plantilla->definicion) as $c) {
            if (! empty($c['hoy']) && empty($valores[$c['id']])) {
                $valores[$c['id']] = today()->toDateString();
            }
            if (! empty($c['ahora']) && empty($valores[$c['id']])) {
                $valores[$c['id']] = now()->format('H:i');
            }
            if (! empty($c['yo']) && empty($valores[$c['id']])) {
                $valores[$c['id']] = $request->user()->trabajador?->id;
            }
        }

        return view('registros.form', [
            'plantilla' => $plantilla,
            'def' => $plantilla->definicion,
            'vehiculo' => $vehiculo,
            'valores' => old('r', $valores),
            'ultimo' => $ultimo,
            'trabajadores' => Trabajador::where('activo', true)->orderBy('nombre')->get(),
            'yo' => $request->user()->trabajador,
            'origen' => $origen,
            'actividades' => $this->actividades($plantilla->definicion),
        ]);
    }

    public function store(Request $request, string $clave)
    {
        $plantilla = Plantilla::deClave($clave);
        $this->exigirPuedeCrear($request, $plantilla);
        $def = $plantilla->definicion;
        $yo = $this->exigirTrabajador($request, $plantilla);
        $esPreop = $plantilla->esPreoperacional();

        $request->validate(Formato::reglas($def) + [
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ], [], Formato::atributos($def));
        $request->validate(['diligenciado_at' => 'nullable|date|before_or_equal:now|after:-3 days'],
            ['diligenciado_at.after' => 'El formato guardado sin conexión tiene más de 3 días; diligéncialo de nuevo.']);
        $resp = Formato::limpiar($def, $request->input('r', []));

        // Un trabajador solo diligencia a su nombre los campos "yo" (p. ej. su propia solicitud de permiso).
        foreach (Formato::campos($def) as $c) {
            if (! empty($c['yo']) && ! $request->user()->esRol('admin_sst', 'supervisor', 'gestion_humana')) {
                $resp[$c['id']] = $yo->id;
            }
        }
        if ($clave === 'permiso') {
            $resp = $this->calcularPermiso($resp);
        }
        foreach (Formato::campos($def) as $c) {
            if ($c['tipo'] === 'actividad' && ! empty($resp[$c['id']])) {
                $a = $this->actividades($def)[$resp[$c['id']]] ?? throw ValidationException::withMessages(["r.{$c['id']}" => 'Elige una actividad programada del plan de este año.']);
                $resp[$c['id'].'__txt'] = $a;
            }
        }
        $origen = $request->filled('desde') ? $this->origen($request, $request->input('desde'), $clave) : null;

        $vehiculo = null;
        if ($esPreop) {
            $vehiculo = Vehiculo::where('activo', true)->findOrFail($request->input('vehiculo_id'));
            $request->validate([
                'kilometraje' => ['required', 'integer', 'min:'.$vehiculo->kilometraje, 'max:'.($vehiculo->kilometraje + 5000)],
                'firma' => $this->reglaFirma($request, $yo),
            ], ['kilometraje.min' => 'El kilometraje no puede ser menor al último registrado (:min km).',
                'kilometraje.max' => 'El kilometraje supera en más de 5.000 km al último registrado; revisa el número.']);
            $resp['kilometraje'] = (int) $request->input('kilometraje');
        }

        $this->validarPersonas($def, $resp);

        $eval = Formato::evaluar($def, $resp);
        if ($eval['faltan_obs']) {
            throw ValidationException::withMessages(collect($eval['faltan_obs'])
                ->mapWithKeys(fn ($id) => ["r.{$id}__obs" => 'Describe la novedad encontrada.'])->all());
        }

        $alertas = $eval['alertas'];
        $noApto = $eval['no_apto'];
        if ($vehiculo) {
            foreach ($vehiculo->documentosVencidos() as $doc) {
                $alertas[] = ['campo' => 'documentos', 'label' => $doc, 'valor' => 'Vencido', 'obs' => 'Fecha registrada vencida', 'critico' => true, 'falla' => true];
                $noApto = true;
            }
            foreach ($yo->vencidos() as $doc) {
                if ($doc === 'Licencia de conducción') {
                    $alertas[] = ['campo' => 'licencia', 'label' => $doc, 'valor' => 'Vencida', 'obs' => 'Licencia del conductor vencida', 'critico' => true, 'falla' => true];
                    $noApto = true;
                }
            }
        }

        $registro = DB::transaction(function () use ($request, $plantilla, $def, $resp, $vehiculo, $alertas, $noApto, $esPreop, $yo, $origen) {
            $registro = Registro::create([
                'plantilla_id' => $plantilla->id,
                'clave' => $plantilla->clave,
                'plantilla_version' => $plantilla->version,
                'definicion' => $def + ['nombre' => $plantilla->nombre, 'codigo' => $plantilla->codigo, 'version' => $plantilla->version],
                'user_id' => $request->user()->id,
                'vehiculo_id' => $vehiculo?->id,
                'respuestas' => $resp,
                'estado' => 'borrador',
                'resultado' => $noApto ? 'no_apto' : 'apto',
                'alertas' => $alertas ?: null,
                'lat' => $request->input('lat'),
                'lng' => $request->input('lng'),
                'diligenciado_at' => $request->input('diligenciado_at'),
                'origen_id' => $origen?->id,
            ]);
            $this->guardarArchivos($request, $registro, $def);

            $firmantes = $esPreop
                ? [['trabajador_id' => $yo->id, 'rol' => 'Conductor']]
                : Formato::firmantes($def, $resp);
            $trab = Trabajador::whereIn('id', array_column($firmantes, 'trabajador_id'))->get()->keyBy('id');
            foreach (collect($firmantes)->unique(fn ($f) => $f['trabajador_id'].'|'.$f['rol']) as $f) {
                $t = $trab[$f['trabajador_id']];
                $registro->firmas()->create(['trabajador_id' => $t->id, 'rol' => $f['rol'], 'nombre' => $t->nombre, 'cedula' => $t->cedula]);
            }

            if ($vehiculo) {
                $vehiculo->update(['kilometraje' => $resp['kilometraje']]);
                $this->registrarMantenimiento($registro);
                $this->guardarFirma($request, $registro->firmas()->first(), $registro);
            }
            if ($origen) {
                $this->trasladarFirmas($request, $origen, $registro);
            }
            $registro->load('firmas')->actualizarEstado($request->user());

            return $registro;
        });

        Bitacora::log('registro_creado', $registro, ['clave' => $registro->clave, 'resultado' => $registro->resultado]);
        Mensajes::alTerminar($registro, $request->user());

        $trasladadas = $registro->firmas->whereNotNull('trasladada_de')->count();
        $msg = match (true) {
            $esPreop && $noApto => 'Preoperacional enviado: el vehículo quedó NO APTO. Tu supervisor fue notificado en el tablero.',
            $esPreop => 'Preoperacional enviado. ¡Buen viaje!',
            $clave === 'permiso' => 'Solicitud guardada. Fírmala y queda a la espera de la firma de tu jefe y de gestión humana.',
            $trasladadas > 0 => "Registro guardado. Se trajeron {$trasladadas} firmas del ".$origen->titulo().'; faltan las demás.',
            default => 'Registro guardado. Ahora deben firmar los responsables.',
        };

        return redirect()->route('registros.show', $registro)->with($noApto ? 'error' : 'ok', $msg);
    }

    public function show(Request $request, Registro $registro)
    {
        $this->autorizarVer($request, $registro);
        $registro->load(['firmas.trabajador', 'user', 'vehiculo', 'aprobador', 'origen', 'derivados']);

        return view('registros.show', [
            'r' => $registro,
            'nombres' => Trabajador::withTrashed()->pluck('nombre', 'id'),
            'yo' => $request->user()->trabajador,
        ]);
    }

    public function imprimir(Request $request, Registro $registro)
    {
        $this->autorizarVer($request, $registro);
        $registro->load(['firmas', 'user', 'vehiculo.conductor', 'aprobador', 'empresa']);

        return view('registros.imprimir', [
            'r' => $registro,
            'nombres' => Trabajador::withTrashed()->pluck('nombre', 'id'),
        ]);
    }

    public function pdf(Request $request, Registro $registro)
    {
        $this->autorizarVer($request, $registro);
        $registro->load(['firmas', 'user', 'vehiculo', 'aprobador', 'empresa']);

        return Exportar::pdf('pdf.registro', ['r' => $registro, 'nombres' => Trabajador::withTrashed()->pluck('nombre', 'id')],
            ($registro->definicion['codigo'] ?? $registro->clave).' No '.$registro->id);
    }

    public function excel(Request $request, Registro $registro)
    {
        $this->autorizarVer($request, $registro);
        $nombres = Trabajador::withTrashed()->pluck('nombre', 'id');
        $secciones = $registro->definicion['secciones'];
        $filas = collect(Formato::campos($registro->definicion))->reject(fn ($c) => ! empty($c['calculado']) && ($registro->respuestas[$c['id']] ?? null) === null)
            ->map(fn ($c) => [$secciones[$c['seccion']]['titulo'] ?? '', $c['label'], Formato::texto($c, $registro->respuestas, $nombres)]);
        $firmas = $registro->firmas->map(fn ($f) => [$f->nombre, $f->cedula, $f->rol, $f->firmado_at, $f->hash]);
        $titulo = $registro->titulo().' No '.$registro->id;

        return Exportar::excel(($registro->definicion['codigo'] ?? $registro->clave).' No '.$registro->id, [
            'Registro' => [['Dato', 'Valor'], [
                ['Formato', $registro->titulo()], ['Código', $registro->definicion['codigo'] ?? ''], ['Versión', $registro->plantilla_version],
                ['Registro No.', $registro->id], ['Diligenciado', $registro->diligenciado_at ?? $registro->created_at], ['Por', $registro->user->name],
                ['Estado', Registro::ESTADOS[$registro->estado]], ['Resultado', $registro->resultado === 'no_apto' ? 'NO APTO' : 'APTO'],
                ['Vehículo', $registro->vehiculo?->placa], ['Aprobado por', $registro->aprobador?->name], ['Huella SHA-256', $registro->hashContenido()],
            ]],
            'Respuestas' => [['Sección', 'Pregunta', 'Respuesta'], $filas->all()],
            'Firmas' => [['Nombre', 'Cédula', 'Rol', 'Firmado', 'Huella firmada'], $firmas->all()],
        ]);
    }

    /** Todo el listado (con los filtros aplicados) en Excel o PDF; una hoja por formato. */
    public function exportar(Request $request, string $lista, string $formato)
    {
        abort_unless(isset(self::LISTAS[$lista]), 404);
        $registros = Registro::visibles($request->user())->where('clave', 'like', self::CLAVES[$lista])
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->when($request->query('resultado'), fn ($q, $r) => $q->where('resultado', $r))
            ->when($request->query('desde'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('hasta'), fn ($q, $h) => $q->whereDate('created_at', '<=', $h))
            ->with(['user', 'vehiculo', 'firmas'])->latest()->limit(5000)->get();
        $nombres = Trabajador::withTrashed()->pluck('nombre', 'id');

        $hojas = [];
        foreach ($registros->groupBy('clave') as $grupo) {
            $campos = $grupo->flatMap(fn ($r) => Formato::campos($r->definicion))->unique('id')->values();
            $hojas[$grupo->first()->titulo()] = [
                ['No.', 'Fecha', 'Diligenció', 'Estado', 'Resultado', 'Vehículo', ...$campos->pluck('label'), 'Novedades', 'Firmas'],
                $grupo->map(fn ($r) => [
                    $r->id, $r->diligenciado_at ?? $r->created_at, $r->user->name, Registro::ESTADOS[$r->estado],
                    $r->resultado === 'no_apto' ? 'NO APTO' : 'APTO', $r->vehiculo?->placa,
                    ...$campos->map(fn ($c) => Formato::texto($c, $r->respuestas, $nombres)),
                    collect($r->alertas)->map(fn ($a) => $a['label'].': '.$a['valor'].($a['obs'] ? " ({$a['obs']})" : ''))->implode('; '),
                    $r->firmas->map(fn ($f) => "{$f->nombre} ({$f->rol})".($f->firmado_at ? ' '.$f->firmado_at->format('d/m/Y H:i') : ' pendiente'))->implode('; '),
                ])->all(),
            ];
        }
        // Perfil sociodemográfico: el reporte consolidado (cuántos y qué % por respuesta), que es lo que pide el diagnóstico de salud.
        if ($lista === 'sociodemografica' && $registros->isNotEmpty()) {
            $filas = [];
            foreach (Formato::campos($registros->first()->definicion) as $c) {
                if (($c['tipo'] ?? '') === 'select') {
                    foreach ($registros->countBy(fn ($r) => $r->respuestas[$c['id']] ?? 'Sin respuesta') as $resp => $n) {
                        $filas[] = [$c['label'], $resp, $n, round(100 * $n / $registros->count(), 1)];
                    }
                }
            }
            $hojas = ['Consolidado' => [['Pregunta', 'Respuesta', 'Personas', '%'], $filas]] + $hojas;
        }
        // El PDF de un listado muy ancho solo lleva las columnas principales; el detalle completo va en Excel.
        if ($formato === 'pdf') {
            $hojas = array_map(fn ($h) => count($h[0]) <= 8 ? $h : [[...array_slice($h[0], 0, 6), 'Novedades', 'Firmas'],
                array_map(fn ($f) => [...array_slice($f, 0, 6), ...array_slice($f, -2)], $h[1])], $hojas);
        }

        return Exportar::listado($formato, self::LISTAS[$lista], $hojas ?: [self::LISTAS[$lista] => [['No.', 'Fecha'], []]]);
    }

    public function firmar(Request $request, Registro $registro, Firma $firma)
    {
        $this->autorizarVer($request, $registro);
        abort_unless($firma->registro_id === $registro->id, 404);
        abort_if($firma->firmado_at, 422, 'Esta firma ya fue registrada.');
        abort_if(in_array($registro->estado, ['rechazado', 'cerrado']), 422, 'El registro ya no admite firmas.');
        abort_unless($registro->puedeFirmar($firma, $request->user()), 403, empty($registro->definicion['firma_personal'])
            ? 'Solo el firmante, quien diligenció el formato o un supervisor pueden capturar esta firma.'
            : 'Esta firma solo la puede hacer la persona, desde su propio usuario.');

        $request->validate(['firma' => $this->reglaFirma($request, $firma->trabajador)]);
        $this->guardarFirma($request, $firma, $registro);
        $registro->load('firmas');
        $registro->actualizarEstado($request->user());
        Capacitaciones::sincronizar($registro);

        return back()->with('ok', $firma->rol === 'Asistente' ? "Asistencia de {$firma->nombre} confirmada." : "Firma de {$firma->nombre} registrada.");
    }

    public function aprobar(Request $request, Registro $registro)
    {
        abort_unless($registro->puedeDecidir($request->user()), 403);
        abort_unless($registro->estado === 'pendiente', 422, 'Solo se aprueban registros con todas las firmas.');
        if ($registro->resultado === 'no_apto') {
            return back()->with('error', 'No se puede aprobar: hay condiciones críticas sin resolver. Recházalo y que se diligencie de nuevo.');
        }
        $registro->update(['estado' => 'aprobado', 'aprobado_por' => $request->user()->id, 'aprobado_at' => now()]);
        Bitacora::log('registro_aprobado', $registro);

        return back()->with('ok', 'Aprobado. El trabajo puede iniciar.');
    }

    public function rechazar(Request $request, Registro $registro)
    {
        abort_unless($registro->puedeDecidir($request->user()), 403);
        abort_unless(in_array($registro->estado, ['borrador', 'pendiente', 'enviado']), 422);
        $datos = $request->validate(['motivo_rechazo' => 'required|string|max:500']);
        $registro->update($datos + ['estado' => 'rechazado', 'aprobado_por' => $request->user()->id, 'aprobado_at' => now()]);
        Bitacora::log('registro_rechazado', $registro, $datos);

        return back()->with('ok', 'Registro rechazado.');
    }

    public function cerrar(Request $request, Registro $registro)
    {
        $this->autorizarVer($request, $registro);
        abort_unless($registro->estado === 'aprobado', 422, 'Solo se cierran registros aprobados.');
        $registro->update(['estado' => 'cerrado', 'cerrado_at' => now()]);
        Bitacora::log('registro_cerrado', $registro);

        return back()->with('ok', 'Trabajo cerrado a las '.now()->format('g:i a').'.');
    }

    public function imagenFirma(Request $request, Firma $firma)
    {
        $this->autorizarVer($request, $firma->registro);
        abort_unless($firma->imagen_path && Storage::exists($firma->imagen_path), 404);

        return response(Storage::get($firma->imagen_path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** Foto o archivo de evidencia adjunto a un campo del formato. */
    public function archivo(Request $request, Registro $registro, string $campo, int $n)
    {
        $this->autorizarVer($request, $registro);
        $a = $registro->respuestas[$campo][$n] ?? null;
        abort_unless(is_array($a) && isset($a['path']) && Storage::exists($a['path']), 404);

        return Storage::response($a['path'], $a['nombre'], ['Cache-Control' => 'private, max-age=86400']);
    }

    // ---------------------------------------------------------------

    private function exigirPuedeCrear(Request $request, Plantilla $plantilla): void
    {
        if ($plantilla->puedeCrear($request->user())) {
            return;
        }
        abort(403, 'Este formato lo diligencian: '
            .collect($plantilla->definicion['crean'])->map(fn ($r) => User::ROLES[$r] ?? $r)->implode(', ').'.');
    }

    /** ATS para un permiso de alturas y viceversa; solo uno visible, del otro tipo y no rechazado. */
    private function origen(Request $request, $id, string $clave): ?Registro
    {
        $otro = ['ats' => 'alturas', 'alturas' => 'ats'][$clave] ?? null;

        return $otro ? Registro::visibles($request->user())->where('clave', $otro)->where('estado', '!=', 'rechazado')->with('firmas')->find($id) : null;
    }

    /**
     * Respuestas del origen que existen en el formato destino: mismo identificador (también los campos que la empresa
     * agregue a ambos con el mismo identificador) o equivalentes (ejecutores y trabajadores son la misma lista).
     */
    private function traer(Registro $origen, array $def): array
    {
        $mapa = Formato::EQUIVALENTES;
        $destino = collect(Formato::campos($def))->keyBy('id');
        $out = [];
        foreach ($origen->respuestas as $k => $v) {
            [$base, $sufijo] = str_ends_with($k, '__obs') ? [substr($k, 0, -5), '__obs'] : [$k, ''];
            $id = $mapa[$base] ?? $base;
            if (isset($destino[$id]) && $v !== null && $v !== '' && $v !== [] && empty($destino[$id]['hoy']) && empty($destino[$id]['ahora'])) {
                $out[$id.$sufijo] = $v;
            }
        }

        return $out;
    }

    /** Las firmas ya hechas en el origen por las mismas personas pasan al registro nuevo, marcadas como trasladadas. */
    private function trasladarFirmas(Request $request, Registro $origen, Registro $registro): void
    {
        foreach ($registro->firmas()->get() as $f) {
            $o = $origen->firmas->first(fn ($x) => $x->trabajador_id === $f->trabajador_id && $x->firmado_at && $x->imagen_path && Storage::exists($x->imagen_path));
            if (! $o) {
                continue;
            }
            $ruta = "firmas/{$registro->empresa_id}/{$registro->id}/{$f->id}.png";
            Storage::copy($o->imagen_path, $ruta);
            $f->update(['imagen_path' => $ruta, 'hash' => $registro->hashContenido(), 'firmado_at' => now(), 'trasladada_de' => $o->id,
                'capturado_por' => $request->user()->id, 'ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 255)]);
            Bitacora::log('firma_trasladada', $registro, ['firma_id' => $f->id, 'desde_firma' => $o->id, 'desde_registro' => $origen->id]);
        }
    }

    private function guardarArchivos(Request $request, Registro $registro, array $def): void
    {
        $resp = $registro->respuestas;
        foreach (Formato::campos($def) as $c) {
            if ($c['tipo'] === 'archivo' && ($files = $request->file("r.{$c['id']}"))) {
                $resp[$c['id']] = collect($files)->map(fn ($f) => ['nombre' => mb_substr($f->getClientOriginalName(), 0, 150),
                    'path' => $f->store("registros/{$registro->empresa_id}/{$registro->id}")])->all();
            }
        }
        if ($resp !== $registro->respuestas) {
            $registro->update(['respuestas' => $resp]);
        }
    }

    /** El mantenimiento reportado en el preoperacional queda en la hoja de vida del vehículo. */
    private function registrarMantenimiento(Registro $r): void
    {
        if (! in_array($r->valor('mantenimiento'), ['Preventivo', 'Correctivo'], true)) {
            return;
        }
        Mantenimiento::create([
            'anio' => now()->year, 'vehiculo_id' => $r->vehiculo_id, 'fecha' => today(), 'tipo' => strtolower($r->valor('mantenimiento')),
            'kilometraje' => $r->valor('kilometraje'), 'descripcion' => $r->valor('mant_detalle').' (reportado en el preoperacional No. '.$r->id.')',
            'soporte_path' => $r->valor('mant_evidencia')[0]['path'] ?? null,
        ]);
    }

    /** Actividades del plan anual (SG-SST y PESV) del año que aún no se ejecutan, para los campos 'actividad'. */
    private function actividades(array $def): array
    {
        if (! collect(Formato::campos($def))->contains('tipo', 'actividad')) {
            return [];
        }

        return Actividad::where('anio', now()->year)->where('estado', 'programada')->orderBy('mes')->get()
            ->mapWithKeys(fn ($a) => [$a->id => ($a->sistema === 'pesv' ? 'PESV' : 'SST').' · '.$a->actividad])->all();
    }

    private function autorizarVer(Request $request, Registro $registro): void
    {
        abort_unless(Registro::visibles($request->user())->whereKey($registro->id)->exists(), 404);
    }

    private function exigirTrabajador(Request $request, Plantilla $plantilla): ?Trabajador
    {
        $yo = $request->user()->trabajador;
        $pideYo = collect(Formato::campos($plantilla->definicion))->contains(fn ($c) => ! empty($c['yo']));
        if (($plantilla->esPreoperacional() || $pideYo) && ! $yo) {
            abort(403, 'Tu usuario no está vinculado a un trabajador. Pide al administrador SST que lo vincule para poder diligenciar este formato.');
        }

        return $yo;
    }

    /** Trabajadores y responsables elegidos deben ser de la empresa; en alturas, además, aptos. */
    private function validarPersonas(array $def, array $resp): void
    {
        $errores = [];
        foreach (Formato::campos($def) as $c) {
            if (! in_array($c['tipo'], ['trabajadores', 'persona'], true) || empty($resp[$c['id']])) {
                continue;
            }
            $ids = (array) $resp[$c['id']];
            $encontrados = Trabajador::where('activo', true)->whereIn('id', $ids)->get();
            if ($encontrados->count() !== count($ids)) {
                $errores['r.'.$c['id']] = 'Hay trabajadores que no existen o están inactivos.';

                continue;
            }
            if (! empty($c['alturas'])) {
                foreach ($encontrados as $t) {
                    if ($motivos = $t->impedimentosAlturas()) {
                        $errores['r.'.$c['id']] = "{$t->nombre} no puede trabajar en alturas: ".implode(', ', $motivos).'.';
                    }
                }
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    /** Totales del permiso (FT-SST-057): horas entre salida y regreso, o días calendario entre desde y hasta. */
    private function calcularPermiso(array $r): array
    {
        $porHoras = ($r['modalidad'] ?? '') === 'Horas';
        $faltan = $porHoras ? ['hora_salida', 'hora_regreso'] : ['desde', 'hasta'];
        $errores = collect($faltan)->filter(fn ($k) => empty($r[$k]))->mapWithKeys(fn ($k) => ["r.$k" => 'Este dato es obligatorio para un permiso por '.strtolower($r['modalidad'] ?? 'días').'.']);
        if ($errores->isNotEmpty()) {
            throw ValidationException::withMessages($errores->all());
        }
        if ($porHoras) {
            $min = Carbon::parse($r['hora_salida'])->diffInMinutes(Carbon::parse($r['hora_regreso']), false);
            if ($min <= 0) {
                throw ValidationException::withMessages(['r.hora_regreso' => 'La hora de regreso debe ser posterior a la de salida.']);
            }
            $r['total_horas'] = round($min / 60, 2);
            $r['total_dias'] = null;
            $r['desde'] = $r['hasta'] = null;
        } else {
            $dias = Carbon::parse($r['desde'])->diffInDays(Carbon::parse($r['hasta']), false);
            if ($dias < 0) {
                throw ValidationException::withMessages(['r.hasta' => 'La fecha final no puede ser anterior a la inicial.']);
            }
            $r['total_dias'] = (int) $dias + 1;
            $r['total_horas'] = null;
            $r['hora_salida'] = $r['hora_regreso'] = null;
        }

        return $r;
    }

    private function reglaFirma(Request $request, ?Trabajador $t): array
    {
        $registrada = $request->boolean('usar_registrada') && $t?->firma_path && $t->user_id === $request->user()->id;

        return $registrada ? ['nullable'] : ['required', 'string', 'starts_with:data:image/png;base64,', 'max:400000'];
    }

    private function guardarFirma(Request $request, Firma $firma, Registro $registro): void
    {
        $t = $firma->trabajador;
        if ($request->boolean('usar_registrada') && $t?->firma_path && $t->user_id === $request->user()->id) {
            $png = Storage::get($t->firma_path);
        } else {
            $png = base64_decode(substr($request->input('firma'), strlen('data:image/png;base64,')), true);
            abort_if($png === false || ! str_starts_with($png, "\x89PNG"), 422, 'La firma no es una imagen válida.');
        }
        $ruta = "firmas/{$registro->empresa_id}/{$registro->id}/{$firma->id}.png";
        Storage::put($ruta, $png);

        $firma->update([
            'imagen_path' => $ruta,
            'hash' => $registro->hashContenido(),
            'firmado_at' => now(),
            'capturado_por' => $request->user()->id,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'lat' => $request->input('lat'),
            'lng' => $request->input('lng'),
        ]);
        Bitacora::log('firma', $registro, ['firma_id' => $firma->id, 'rol' => $firma->rol, 'trabajador' => $firma->trabajador_id]);

        if ($registro->esPreoperacional()) {
            $registro->update(['estado' => 'enviado']);
        }
    }
}
