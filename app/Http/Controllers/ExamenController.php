<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Examen;
use App\Models\Trabajador;
use App\Support\Exportar;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Evaluaciones médicas ocupacionales (Res. 1843 de 2025). Se guarda el concepto de aptitud, las restricciones y
 * recomendaciones (cifradas) y el certificado; la historia clínica queda en la IPS. Solo SST y gestión humana.
 */
class ExamenController extends Controller
{
    public function index(Request $request)
    {
        $trabajadores = Trabajador::where('activo', true)->orderBy('nombre')->get();
        $ultimos = Examen::whereIn('id', Examen::selectRaw('max(id)')->groupBy('trabajador_id'))->get()->keyBy('trabajador_id');

        return view('examenes.index', [
            'trabajadores' => $trabajadores, 'ultimos' => $ultimos,
            'examenes' => Examen::with('trabajador')->latest('fecha')->limit(100)->get(),
        ]);
    }

    public function create(Request $request)
    {
        return $this->formulario(new Examen(['trabajador_id' => $request->query('trabajador'), 'fecha' => today(), 'tipo' => 'periodico', 'concepto' => 'apto']));
    }

    public function store(Request $request)
    {
        $x = $this->guardar($request, new Examen);

        return redirect()->route('examenes.index')->with('ok', "Evaluación de {$x->trabajador->nombre} registrada.");
    }

    public function edit(Examen $examen)
    {
        return $this->formulario($examen);
    }

    public function update(Request $request, Examen $examen)
    {
        $this->guardar($request, $examen);

        return redirect()->route('examenes.index')->with('ok', 'Evaluación actualizada.');
    }

    public function soporte(Examen $examen)
    {
        abort_unless($examen->soporte_path && Storage::exists($examen->soporte_path), 404);
        Bitacora::log('examen_soporte_visto', $examen);

        return Storage::download($examen->soporte_path, "certificado-aptitud-{$examen->id}.".pathinfo($examen->soporte_path, PATHINFO_EXTENSION));
    }

    public function exportar(string $formato)
    {
        $x = Examen::with('trabajador')->latest('fecha')->get();

        return Exportar::listado($formato, 'Evaluaciones médicas ocupacionales', ['Evaluaciones' => [
            ['Trabajador', 'Cédula', 'Cargo', 'Tipo', 'Fecha', 'IPS', 'Concepto', 'Restricciones', 'Recomendaciones', 'Próxima evaluación'],
            $x->map(fn ($e) => [$e->trabajador->nombre, $e->trabajador->cedula, $e->trabajador->cargo, Examen::TIPOS[$e->tipo], $e->fecha, $e->ips,
                Examen::CONCEPTOS[$e->concepto], $e->restricciones, $e->recomendaciones, $e->proximo])->all(),
        ]], 'FT-SST-EMO');
    }

    private function formulario(Examen $x)
    {
        return view('examenes.form', ['x' => $x, 'trabajadores' => Trabajador::where('activo', true)->orWhere('id', $x->trabajador_id ?? 0)->orderBy('nombre')->pluck('nombre', 'id')]);
    }

    private function guardar(Request $request, Examen $x): Examen
    {
        $datos = $request->validate([
            'trabajador_id' => ['required', Rule::exists('trabajadores', 'id')->where('empresa_id', Tenant::id())],
            'tipo' => ['required', Rule::in(array_keys(Examen::TIPOS))],
            'fecha' => 'required|date|before_or_equal:today',
            'ips' => 'nullable|string|max:150',
            'concepto' => ['required', Rule::in(array_keys(Examen::CONCEPTOS))],
            'restricciones' => 'nullable|required_if:concepto,apto_restricciones|string|max:2000',
            'recomendaciones' => 'nullable|string|max:2000',
            'proximo' => 'nullable|date|after:fecha',
            'soporte' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ], [], ['trabajador_id' => 'trabajador', 'proximo' => 'próxima evaluación']);
        unset($datos['soporte']);
        $x->fill($datos);
        $x->registrado_por ??= $request->user()->id;
        $x->save();
        if ($f = $request->file('soporte')) {
            $x->update(['soporte_path' => $f->storeAs("examenes/{$x->empresa_id}", "{$x->id}.{$f->extension()}")]);
        }
        // La evaluación más reciente define el vencimiento que vigilan las alertas diarias.
        if ($x->proximo && ! Examen::where('trabajador_id', $x->trabajador_id)->where('fecha', '>', $x->fecha)->exists()) {
            $x->trabajador->update(['examen_medico_vence' => $x->proximo]);
        }
        Bitacora::log($x->wasRecentlyCreated ? 'examen_registrado' : 'examen_actualizado', $x);

        return $x->load('trabajador');
    }
}
