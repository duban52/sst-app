<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Documento;
use App\Models\User;
use App\Support\Exportar;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Gestión documental del SG-SST (Decreto 1072, 2.2.4.6.12 y 2.2.4.6.13): versiones, aprobación, publicación,
 * confirmación de lectura y conservación. Nada se borra: las versiones anteriores quedan obsoletas.
 */
class DocumentoController extends Controller
{
    public function index(Request $request)
    {
        $docs = $this->actuales($request)->get();
        $leidos = \App\Models\DocumentoLectura::where('user_id', $request->user()->id)->pluck('documento_id')->all();

        return view('documentos.index', [
            'docs' => $docs, 'leidos' => $leidos, 'gestiona' => $request->user()->esRol('admin_sst'),
            'pendientes' => Documento::pendientesDeLeer($request->user())->get(),
        ]);
    }

    public function exportar(Request $request, string $formato)
    {
        $usuarios = User::where('empresa_id', Tenant::id())->where('activo', true)->count();
        $docs = $this->actuales($request)->with('aprobador')->withCount('lecturas')->get();

        return Exportar::listado($formato, 'Listado maestro de documentos', ['Documentos' => [
            ['Código', 'Nombre', 'Tipo', 'Proceso', 'Versión', 'Estado', 'Aprobado por', 'Aprobado el', 'Revisar antes de', 'Lectura obligatoria', 'Lecturas confirmadas'],
            $docs->map(fn ($d) => [$d->codigo, $d->nombre, Documento::TIPOS[$d->tipo], $d->proceso, $d->version, Documento::ESTADOS[$d->estado],
                $d->aprobador?->name, $d->aprobado_at, $d->revisar_antes, $d->requiere_lectura, $d->requiere_lectura ? "{$d->lecturas_count} de {$usuarios}" : ''])->all(),
        ],
            // Los formatos digitales de la app entran solos: al crear o cambiar uno, cambia su versión aquí.
            'Formatos digitales' => [['Código', 'Nombre', 'Versión', 'Última actualización', 'Registros diligenciados'],
                \App\Models\Plantilla::orderBy('codigo')->get()->map(fn ($p) => [$p->codigo, $p->nombre, $p->version, $p->updated_at,
                    \App\Models\Registro::where('clave', $p->clave)->count()])->all()],
        ], 'FT-SST-LMD');
    }

    public function create(Request $request)
    {
        $base = $request->query('codigo') ? Documento::where('codigo', $request->query('codigo'))->latest('version')->first() : null;

        return view('documentos.form', ['base' => $base, 'd' => $base ? $base->replicate() : new Documento(['tipo' => 'procedimiento', 'requiere_lectura' => true])]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'codigo' => 'required|string|max:30|regex:/^[A-Za-z0-9._-]+$/',
            'nombre' => 'required|string|max:200',
            'tipo' => ['required', Rule::in(array_keys(Documento::TIPOS))],
            'proceso' => 'nullable|string|max:100',
            'cambios' => 'nullable|string|max:2000',
            'revisar_antes' => 'nullable|date|after:today',
            'archivo' => 'required|file|max:20480|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png',
        ]);
        unset($datos['archivo']);
        $datos['codigo'] = strtoupper($datos['codigo']);
        $anterior = Documento::where('codigo', $datos['codigo'])->max('version');
        if (Documento::where('codigo', $datos['codigo'])->where('estado', 'borrador')->exists()) {
            return back()->withInput()->withErrors(['codigo' => 'Ya hay una versión de este código en revisión: apruébala o recházala primero.']);
        }

        $archivo = $request->file('archivo');
        $d = new Documento($datos + [
            'version' => $anterior + 1, 'estado' => 'borrador', 'requiere_lectura' => $request->boolean('requiere_lectura'),
            'archivo_nombre' => mb_substr($archivo->getClientOriginalName(), 0, 200), 'archivo_path' => '', 'elaborado_por' => $request->user()->id,
        ]);
        $d->save();
        $d->update(['archivo_path' => $archivo->storeAs("documentos/{$d->empresa_id}", "{$d->id}.{$archivo->extension()}")]);
        Bitacora::log('documento_cargado', $d, ['codigo' => $d->codigo, 'version' => $d->version]);

        return redirect()->route('documentos.show', $d)->with('ok', "Versión {$d->version} cargada. Queda en revisión hasta que se apruebe.");
    }

    public function show(Request $request, Documento $documento)
    {
        $this->autorizarVer($request, $documento);

        return view('documentos.show', [
            'd' => $documento->load('elaborador', 'aprobador'), 'versiones' => $documento->versiones()->with('aprobador')->get(),
            'lecturas' => $documento->lecturas()->with('user')->orderByDesc('leido_at')->get(),
            'sinLeer' => $documento->requiere_lectura ? User::where('empresa_id', Tenant::id())->where('activo', true)->whereNotIn('id', $documento->lecturas()->pluck('user_id'))->orderBy('name')->get() : collect(),
            'leido' => $documento->lecturas()->where('user_id', $request->user()->id)->first(),
            'gestiona' => $request->user()->esRol('admin_sst'), 'aprueba' => $request->user()->esRol('admin_sst', 'gerencia'),
            'veTodo' => $request->user()->esRol('admin_sst', 'gerencia', 'auditor'),
        ]);
    }

    public function descargar(Request $request, Documento $documento)
    {
        $this->autorizarVer($request, $documento);
        abort_unless(Storage::exists($documento->archivo_path), 404);
        Bitacora::log('documento_descargado', $documento);

        return Storage::download($documento->archivo_path, "{$documento->codigo} v{$documento->version} - ".pathinfo($documento->archivo_nombre, PATHINFO_FILENAME).'.'.pathinfo($documento->archivo_path, PATHINFO_EXTENSION));
    }

    public function aprobar(Request $request, Documento $documento)
    {
        abort_unless($documento->estado === 'borrador', 422, 'Solo se aprueban versiones en revisión.');
        Documento::where('codigo', $documento->codigo)->where('estado', 'vigente')->update(['estado' => 'obsoleto']);
        $documento->update(['estado' => 'vigente', 'aprobado_por' => $request->user()->id, 'aprobado_at' => now()]);
        Bitacora::log('documento_aprobado', $documento, ['codigo' => $documento->codigo, 'version' => $documento->version]);

        return back()->with('ok', "Versión {$documento->version} aprobada y publicada.".($documento->requiere_lectura ? ' Todos los usuarios la verán pendiente de lectura.' : ''));
    }

    /** Rechazar una versión en revisión: queda obsoleta (no se borra) y la vigente sigue igual. */
    public function rechazar(Documento $documento)
    {
        abort_unless($documento->estado === 'borrador', 422);
        $documento->update(['estado' => 'obsoleto']);
        Bitacora::log('documento_rechazado', $documento);

        return redirect()->route('documentos.index')->with('ok', 'Versión rechazada; se conserva en el historial.');
    }

    public function leer(Request $request, Documento $documento)
    {
        abort_unless($documento->estado === 'vigente', 422);
        $documento->lecturas()->firstOrCreate(['user_id' => $request->user()->id], ['leido_at' => now(), 'ip' => $request->ip()]);

        return back()->with('ok', 'Lectura confirmada.');
    }

    public function lecturas(Documento $documento, string $formato)
    {
        $l = $documento->lecturas()->with('user.trabajador')->orderBy('leido_at')->get();

        return Exportar::listado($formato, "Lecturas {$documento->codigo} v{$documento->version}", ['Lecturas' => [
            ['Nombre', 'Cédula', 'Cargo', 'Leído el', 'IP'],
            $l->map(fn ($x) => [$x->user->name, $x->user->trabajador?->cedula, $x->user->trabajador?->cargo, $x->leido_at, $x->ip])->all(),
        ]], $documento->codigo);
    }

    /** Vigentes y en revisión, la última versión de cada código. Los operativos solo ven los vigentes. */
    private function actuales(Request $request)
    {
        return Documento::whereIn('estado', $request->user()->esRol('admin_sst', 'gerencia', 'auditor') ? ['vigente', 'borrador'] : ['vigente'])
            ->when($request->query('tipo'), fn ($q, $t) => $q->where('tipo', $t))
            ->orderBy('codigo')->orderByDesc('version');
    }

    private function autorizarVer(Request $request, Documento $d): void
    {
        abort_unless($d->estado === 'vigente' || $request->user()->esRol('admin_sst', 'gerencia', 'auditor'), 403);
    }
}
