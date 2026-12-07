<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Incapacidad;
use App\Models\Registro;
use App\Models\Trabajador;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Ausentismo: incapacidades, permisos aprobados y el indicador de ausentismo por causa médica (Res. 0312, art. 30). */
class AusentismoController extends Controller
{
    public function index(Request $request)
    {
        $inicio = Carbon::createFromFormat('Y-m', $request->query('mes', now()->format('Y-m')))->startOfMonth();
        $fin = $inicio->copy()->endOfMonth();

        $incapacidades = Incapacidad::with('trabajador')->where('desde', '<=', $fin)->where('hasta', '>=', $inicio)->orderByDesc('desde')->get();
        $diasPorOrigen = $incapacidades->groupBy('origen')->map(fn ($g) => $g->sum(fn ($i) => $i->diasEntre($inicio, $fin)));
        $diasMedicos = $diasPorOrigen->only(Incapacidad::CAUSA_MEDICA)->sum();

        $permisos = Registro::where('clave', 'permiso')->where('estado', 'aprobado')->where('created_at', '>=', $inicio->copy()->subMonths(2))->get()
            ->filter(fn ($r) => Carbon::parse($r->valor('desde') ?? $r->valor('fecha_permiso'))->between($inicio, $fin));

        // ponytail: días programados = trabajadores activos × días de lunes a sábado del mes; si la empresa
        // necesita turnos o festivos exactos, se reemplaza por una programación real.
        $diasHabiles = collect(range(0, $fin->day - 1))->filter(fn ($d) => ! $inicio->copy()->addDays($d)->isSunday())->count();
        $programados = Trabajador::where('activo', true)->count() * $diasHabiles;

        return view('ausentismo.index', [
            'mes' => $inicio, 'incapacidades' => $incapacidades, 'diasPorOrigen' => $diasPorOrigen, 'diasMedicos' => $diasMedicos,
            'programados' => $programados, 'indicador' => $programados ? round(100 * $diasMedicos / $programados, 2) : 0,
            'permisos' => $permisos, 'nombres' => Trabajador::withTrashed()->pluck('nombre', 'id'),
            'puedeEditar' => $request->user()->esRol('admin_sst', 'gestion_humana'),
        ]);
    }

    public function create()
    {
        return $this->formulario(new Incapacidad(['desde' => today(), 'hasta' => today()]));
    }

    public function store(Request $request)
    {
        $i = new Incapacidad;
        $this->guardar($request, $i);

        return redirect()->route('ausentismo.index', ['mes' => $i->desde->format('Y-m')])->with('ok', "Incapacidad registrada: {$i->dias} días.");
    }

    public function edit(Incapacidad $incapacidad)
    {
        return $this->formulario($incapacidad);
    }

    public function update(Request $request, Incapacidad $incapacidad)
    {
        $this->guardar($request, $incapacidad);

        return redirect()->route('ausentismo.index', ['mes' => $incapacidad->desde->format('Y-m')])->with('ok', 'Incapacidad actualizada.');
    }

    public function soporte(Incapacidad $incapacidad)
    {
        abort_unless($incapacidad->soporte_path && Storage::exists($incapacidad->soporte_path), 404);
        Bitacora::log('incapacidad_soporte_visto', $incapacidad);

        return Storage::download($incapacidad->soporte_path, 'incapacidad-'.$incapacidad->id.'.'.pathinfo($incapacidad->soporte_path, PATHINFO_EXTENSION));
    }

    private function formulario(Incapacidad $i)
    {
        return view('ausentismo.form', ['i' => $i, 'trabajadores' => Trabajador::where('activo', true)->orWhere('id', $i->trabajador_id)->orderBy('nombre')->get()]);
    }

    private function guardar(Request $request, Incapacidad $i): void
    {
        $datos = $request->validate([
            'trabajador_id' => ['required', Rule::exists('trabajadores', 'id')->where('empresa_id', \App\Support\Tenant::id())],
            'origen' => ['required', Rule::in(array_keys(Incapacidad::ORIGENES))],
            'desde' => 'required|date',
            'hasta' => 'required|date|after_or_equal:desde',
            'prorroga' => 'boolean',
            'diagnostico' => 'nullable|string|max:200',
            'observaciones' => 'nullable|string|max:1000',
            'soporte' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ], [], ['trabajador_id' => 'trabajador', 'hasta' => 'fecha final']);

        unset($datos['soporte']);
        $i->fill($datos + ['prorroga' => false]);
        $i->dias = (int) $i->desde->diffInDays($i->hasta) + 1;
        $i->registrado_por ??= $request->user()->id;
        $i->save();

        if ($archivo = $request->file('soporte')) {
            if ($i->soporte_path) {
                Storage::delete($i->soporte_path);
            }
            $i->update(['soporte_path' => $archivo->storeAs("incapacidades/{$i->empresa_id}", $i->id.'.'.$archivo->extension())]);
        }
        Bitacora::log($i->wasRecentlyCreated ? 'incapacidad_creada' : 'incapacidad_actualizada', $i);
    }
}
