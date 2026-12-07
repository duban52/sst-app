<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Firma;
use App\Models\Plantilla;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\Vehiculo;
use App\Support\Formato;
use Illuminate\Http\Request;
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
    ];

    public function index(Request $request, string $lista)
    {
        abort_unless(isset(self::LISTAS[$lista]), 404);
        $registros = Registro::visibles($request->user())
            ->when($lista === 'preop', fn ($q) => $q->where('clave', 'like', 'preop_%'), fn ($q) => $q->where('clave', $lista))
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado', $e))
            ->when($request->query('resultado'), fn ($q, $r) => $q->where('resultado', $r))
            ->with(['user', 'vehiculo', 'firmas'])
            ->latest()->paginate(25)->withQueryString();

        return view('registros.index', ['registros' => $registros, 'lista' => $lista, 'titulo' => self::LISTAS[$lista]]);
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

        // "Crear permiso de alturas desde este ATS": se reutiliza lo que coincide.
        if ($desde = $request->query('desde')) {
            $origen = Registro::visibles($request->user())->findOrFail($desde);
            $mapa = ['ejecutores' => 'trabajadores', 'descripcion' => 'procedimiento'];
            foreach ($origen->respuestas as $k => $v) {
                $valores[$mapa[$k] ?? $k] = $v;
            }
        }

        foreach (Formato::campos($plantilla->definicion) as $c) {
            if (! empty($c['hoy']) && empty($valores[$c['id']])) {
                $valores[$c['id']] = today()->toDateString();
            }
            if (! empty($c['ahora']) && empty($valores[$c['id']])) {
                $valores[$c['id']] = now()->format('H:i');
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
        ]);
    }

    public function store(Request $request, string $clave)
    {
        $plantilla = Plantilla::deClave($clave);
        $def = $plantilla->definicion;
        $yo = $this->exigirTrabajador($request, $plantilla);
        $esPreop = $plantilla->esPreoperacional();

        $request->validate(Formato::reglas($def) + [
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ], [], Formato::atributos($def));
        $resp = Formato::limpiar($def, $request->input('r', []));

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

        $registro = DB::transaction(function () use ($request, $plantilla, $def, $resp, $vehiculo, $alertas, $noApto, $esPreop, $yo) {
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
            ]);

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
                $this->guardarFirma($request, $registro->firmas()->first(), $registro);
            }

            return $registro;
        });

        Bitacora::log('registro_creado', $registro, ['clave' => $registro->clave, 'resultado' => $registro->resultado]);

        $msg = $esPreop
            ? ($noApto ? 'Preoperacional enviado: el vehículo quedó NO APTO. Tu supervisor fue notificado en el tablero.' : 'Preoperacional enviado. ¡Buen viaje!')
            : 'Registro guardado. Ahora deben firmar los trabajadores y responsables.';

        return redirect()->route('registros.show', $registro)->with($noApto ? 'error' : 'ok', $msg);
    }

    public function show(Request $request, Registro $registro)
    {
        $this->autorizarVer($request, $registro);
        $registro->load(['firmas.trabajador', 'user', 'vehiculo', 'aprobador']);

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

    public function firmar(Request $request, Registro $registro, Firma $firma)
    {
        $this->autorizarVer($request, $registro);
        abort_unless($firma->registro_id === $registro->id, 404);
        abort_if($firma->firmado_at, 422, 'Esta firma ya fue registrada.');
        abort_if(in_array($registro->estado, ['rechazado', 'cerrado']), 422, 'El registro ya no admite firmas.');

        $user = $request->user();
        $puede = $firma->trabajador?->user_id === $user->id || $registro->user_id === $user->id || $user->esRol('admin_sst', 'supervisor');
        abort_unless($puede, 403, 'Solo el firmante, quien diligenció el formato o un supervisor pueden capturar esta firma.');

        $request->validate(['firma' => $this->reglaFirma($request, $firma->trabajador)]);
        $this->guardarFirma($request, $firma, $registro);
        $registro->load('firmas');
        $registro->actualizarEstado();

        return back()->with('ok', "Firma de {$firma->nombre} registrada.");
    }

    public function aprobar(Request $request, Registro $registro)
    {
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

    // ---------------------------------------------------------------

    private function autorizarVer(Request $request, Registro $registro): void
    {
        abort_unless(Registro::visibles($request->user())->whereKey($registro->id)->exists(), 404);
    }

    private function exigirTrabajador(Request $request, Plantilla $plantilla): ?Trabajador
    {
        $yo = $request->user()->trabajador;
        if ($plantilla->esPreoperacional() && ! $yo) {
            abort(403, 'Tu usuario no está vinculado a un trabajador. Pide al administrador SST que lo vincule para poder hacer preoperacionales.');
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
