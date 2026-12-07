<?php

namespace App\Http\Controllers;

use App\Models\Accion;
use App\Models\Autoevaluacion;
use App\Models\AutoevaluacionItem;
use App\Models\Bitacora;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Support\Estandares0312;
use App\Support\Exportar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Autoevaluación anual de estándares mínimos y plan de mejoramiento (Res. 0312 de 2019, arts. 27 y 28). */
class AutoevaluacionController extends Controller
{
    public function index(Request $request)
    {
        $empresa = Registro::empresaActual();
        $trabajadores = Trabajador::where('activo', true)->count();

        return view('estandares.index', [
            'historial' => Autoevaluacion::with('user')->orderByDesc('anio')->orderByDesc('id')->get(),
            'empresa' => $empresa, 'trabajadores' => $trabajadores, 'sugeridos' => $empresa->estandaresAplicables($trabajadores),
            'gestiona' => $request->user()->esRol('admin_sst'),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'anio' => 'required|integer|between:2019,'.(now()->year + 1),
            'trabajadores' => 'required|integer|min:1|max:100000',
            'clase_riesgo' => 'required|integer|between:1,5',
        ]);
        if (Autoevaluacion::where('estado', 'en_curso')->exists()) {
            return back()->with('error', 'Ya hay una autoevaluación en curso: ciérrala antes de empezar otra.');
        }
        // Arts. 3, 9 y 16: el número de estándares depende de trabajadores y clase de riesgo.
        $estandares = $datos['clase_riesgo'] >= 4 || $datos['trabajadores'] > 50 ? 60 : ($datos['trabajadores'] <= 10 ? 7 : 21);

        $a = DB::transaction(function () use ($datos, $estandares, $request) {
            $a = Autoevaluacion::create($datos + ['estandares' => $estandares, 'user_id' => $request->user()->id]);
            $a->items()->createMany(array_map(fn ($c) => ['codigo' => $c], array_keys(Estandares0312::aplicables($estandares))));

            return $a;
        });
        Bitacora::log('autoevaluacion_iniciada', $a);

        return redirect()->route('estandares.show', $a)->with('ok', "Autoevaluación {$a->anio} iniciada con {$estandares} estándares.");
    }

    public function show(Request $request, Autoevaluacion $autoevaluacion)
    {
        return view('estandares.show', [
            'a' => $autoevaluacion, 'items' => $autoevaluacion->items()->get()->keyBy('codigo'),
            'tabla' => Estandares0312::aplicables($autoevaluacion->estandares),
            'edita' => $autoevaluacion->estado === 'en_curso' && $request->user()->esRol('admin_sst'),
            'acciones' => Accion::where('origen', 'autoevaluacion')->where('origen_id', $autoevaluacion->id)->with('responsable')->get(),
        ]);
    }

    public function update(Request $request, Autoevaluacion $autoevaluacion)
    {
        abort_unless($autoevaluacion->estado === 'en_curso', 422, 'La autoevaluación está cerrada.');
        $codigos = $autoevaluacion->items()->pluck('codigo')->all();
        $request->validate([
            'c' => 'array', 'c.*' => ['nullable', Rule::in(array_keys(Autoevaluacion::CALIFICACIONES))],
            'j' => 'array', 'j.*' => 'nullable|string|max:2000',
            'e' => 'array', 'e.*' => 'nullable|string|max:2000',
            'f' => 'array', 'f.*' => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx',
        ]);
        $errores = [];
        foreach ($codigos as $codigo) {
            $k = str_replace('.', '_', $codigo);
            if ($request->input("c.$k") === 'no_aplica' && ! trim((string) $request->input("j.$k"))) {
                $errores["j.$k"] = "Ítem $codigo: \"No aplica\" debe justificarse (art. 27).";
            }
        }
        if ($errores) {
            return back()->withInput()->withErrors($errores);
        }

        foreach ($autoevaluacion->items as $item) {
            $k = str_replace('.', '_', $item->codigo);
            $item->fill(['calificacion' => $request->input("c.$k"), 'justificacion' => $request->input("j.$k"), 'evidencia' => $request->input("e.$k")]);
            if ($f = $request->file("f.$k")) {
                if ($item->archivo_path) {
                    Storage::delete($item->archivo_path);
                }
                $item->archivo_path = $f->storeAs("estandares/{$autoevaluacion->empresa_id}/{$autoevaluacion->id}", "{$k}.{$f->extension()}");
            }
            $item->save();
        }
        $autoevaluacion->recalcular();

        return back()->with('ok', 'Avance guardado: '.number_format($autoevaluacion->puntaje, 1, ',', '.').'%.');
    }

    /** Cierra la autoevaluación y crea una acción del plan de mejoramiento por cada ítem que no cumple (art. 28). */
    public function cerrar(Request $request, Autoevaluacion $autoevaluacion)
    {
        abort_unless($autoevaluacion->estado === 'en_curso', 422);
        $items = $autoevaluacion->items()->get();
        if ($faltan = $items->whereNull('calificacion')->count()) {
            return back()->with('error', "Faltan $faltan ítems por calificar.");
        }
        $autoevaluacion->recalcular();
        [$valoracion] = $autoevaluacion->valoracion();
        // Plazos del art. 28: crítico, avances a la ARL en 3 meses; moderado, en 6; aceptable, dentro del año.
        $limite = match ($valoracion) { 'Crítico' => now()->addMonths(3), 'Moderadamente aceptable' => now()->addMonths(6), default => now()->endOfYear() };

        DB::transaction(function () use ($autoevaluacion, $items, $limite, $request) {
            foreach ($items->where('calificacion', 'no_cumple') as $i) {
                [, , $nombre] = Estandares0312::ITEMS[$i->codigo];
                Accion::create([
                    'origen' => 'autoevaluacion', 'origen_id' => $autoevaluacion->id, 'origen_detalle' => "Ítem {$i->codigo} ({$autoevaluacion->anio})",
                    'tipo' => 'correctiva', 'descripcion' => "Cumplir el estándar {$i->codigo}: {$nombre}.".($i->justificacion ? " Hallazgo: {$i->justificacion}" : ''),
                    'fecha_limite' => $limite, 'user_id' => $request->user()->id,
                ]);
            }
            $autoevaluacion->update(['estado' => 'cerrada', 'cerrada_at' => now()]);
        });
        Bitacora::log('autoevaluacion_cerrada', $autoevaluacion, ['puntaje' => $autoevaluacion->puntaje]);

        return back()->with('ok', "Autoevaluación cerrada: {$autoevaluacion->puntaje}% ({$valoracion}). Plan de mejoramiento con ".$items->where('calificacion', 'no_cumple')->count().' acciones.');
    }

    public function archivo(Autoevaluacion $autoevaluacion, AutoevaluacionItem $item)
    {
        abort_unless($item->autoevaluacion_id === $autoevaluacion->id && $item->archivo_path && Storage::exists($item->archivo_path), 404);

        return Storage::download($item->archivo_path, "evidencia-{$item->codigo}.".pathinfo($item->archivo_path, PATHINFO_EXTENSION));
    }

    public function exportar(Autoevaluacion $autoevaluacion, string $formato)
    {
        $a = $autoevaluacion;
        $tabla = Estandares0312::aplicables($a->estandares);
        $items = $a->items()->get()->keyBy('codigo');
        $obtenido = fn ($c) => in_array($items[$c]->calificacion ?? null, ['cumple', 'no_aplica'], true) ? $tabla[$c][3] : 0;
        $total = array_sum(array_column($tabla, 3));
        [$valoracion, , $accion] = $a->valoracion();

        $resumen = collect(Estandares0312::CICLOS)->map(function ($nombre, $ciclo) use ($tabla, $obtenido, $total) {
            $codigos = array_keys(array_filter($tabla, fn ($i) => $i[0] === $ciclo));
            $max = array_sum(array_map(fn ($c) => $tabla[$c][3], $codigos));

            return $max ? [$nombre, round(100 * $max / $total, 2), round(100 * array_sum(array_map($obtenido, $codigos)) / $total, 2)] : null;
        })->filter()->values()->all();

        $acciones = Accion::where('origen', 'autoevaluacion')->where('origen_id', $a->id)->with('responsable')->get();

        return Exportar::listado($formato, "Autoevaluación estándares mínimos {$a->anio}", [
            'Resumen' => [['Ciclo', 'Peso máximo (%)', 'Obtenido (%)'], [
                ...$resumen,
                ['TOTAL', 100, $a->puntaje],
                ['Valoración (art. 28)', $valoracion, $accion],
                ['Estándares aplicados', $a->estandares, "{$a->trabajadores} trabajadores, riesgo {$a->clase_riesgo}"],
                ['Estado', $a->estado === 'cerrada' ? 'Cerrada el '.$a->cerrada_at->format('d/m/Y') : 'En curso', 'Responsable: '.$a->user->name],
            ]],
            'Calificación' => [['Ciclo', 'Estándar', 'Ítem', 'Valor', 'Calificación', 'Obtenido', 'Justificación', 'Evidencia'],
                collect($tabla)->map(fn ($i, $c) => [Estandares0312::CICLOS[$i[0]], $i[1], "$c $i[2]", $i[3],
                    Autoevaluacion::CALIFICACIONES[$items[$c]->calificacion ?? ''] ?? 'Sin calificar', $obtenido($c), $items[$c]->justificacion ?? '', $items[$c]->evidencia ?? ''])->values()->all()],
            'Plan de mejoramiento' => [['Acción', 'Responsable', 'Fecha límite', 'Estado', 'Cierre'],
                $acciones->map(fn ($x) => [$x->descripcion, $x->responsable?->nombre, $x->fecha_limite, $x->estado === 'cerrada' ? 'Cerrada' : 'Abierta', $x->cierre])->all()],
        ], 'FT-SST-0312');
    }
}
