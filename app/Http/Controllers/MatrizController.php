<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Trabajador;
use App\Support\Exportar;
use App\Support\Matrices;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Matriz de peligros, matriz legal, plan anual de trabajo y acciones (ver App\Support\Matrices). */
class MatrizController extends Controller
{
    public function index(Request $request, string $tipo)
    {
        [$def, $filas, $anio] = $this->filas($request, $tipo);

        return view('matrices.index', [
            'tipo' => $tipo, 'def' => $def, 'filas' => $filas, 'anio' => $anio,
            'resumen' => ($def['resumen'])($filas), 'puedeEditar' => $request->user()->esRol('admin_sst'),
        ]);
    }

    public function exportar(Request $request, string $tipo, string $formato)
    {
        [$def, $filas, $anio] = $this->filas($request, $tipo);
        $columnas = $def['columnas'];
        if ($formato === 'pdf' && isset($def['pdf'])) {
            $columnas = array_intersect_key($columnas, array_flip($def['pdf']));
        }
        $titulo = $def['titulo'].($anio ? " $anio" : '');

        return Exportar::listado($formato, $titulo, [$titulo => [
            array_keys($columnas), $filas->map(fn ($f) => array_map(fn ($c) => $c($f), array_values($columnas)))->all(),
        ]], $def['codigo']);
    }

    public function create(Request $request, string $tipo)
    {
        $def = Matrices::def($tipo);
        $fila = new $def['modelo'];
        // Prellenado desde otro módulo (p. ej. una acción desde una inspección): solo campos de la matriz.
        $fila->fill(array_filter($request->only(array_keys($def['campos'])), 'is_string'));
        if (isset($def['campos']['anio'])) {
            $fila->anio = (int) $request->query('anio', now()->year);
        }
        if (isset($def['campos']['estado'])) {
            $fila->estado = array_key_first($def['campos']['estado'][2]);
        }

        return $this->formulario($tipo, $def, $fila);
    }

    public function store(Request $request, string $tipo)
    {
        $def = Matrices::def($tipo);
        $fila = $this->guardar($request, $def, new $def['modelo']);

        return redirect()->route('matrices.index', [$tipo, 'anio' => $fila->anio])->with('ok', ucfirst($def['singular']).' guardado.');
    }

    public function edit(string $tipo, int $id)
    {
        $def = Matrices::def($tipo);

        return $this->formulario($tipo, $def, $def['modelo']::findOrFail($id));
    }

    public function update(Request $request, string $tipo, int $id)
    {
        $def = Matrices::def($tipo);
        $fila = $this->guardar($request, $def, $def['modelo']::findOrFail($id));

        return redirect()->route('matrices.index', [$tipo, 'anio' => $fila->anio])->with('ok', 'Cambios guardados.');
    }

    /** Solo las matrices con borrado lógico permiten quitar filas; quedan en la base de datos (retención). */
    public function destroy(string $tipo, int $id)
    {
        $def = Matrices::def($tipo);
        abort_unless(in_array(SoftDeletes::class, class_uses_recursive($def['modelo'])), 404);
        $fila = $def['modelo']::findOrFail($id);
        $fila->delete();
        Bitacora::log("{$tipo}_retirado", $fila);

        return redirect()->route('matrices.index', $tipo)->with('ok', 'Fila retirada de la matriz.');
    }

    public function archivo(Request $request, string $tipo, int $id, string $campo)
    {
        [$def] = $this->filas($request, $tipo);
        abort_unless(($def['campos'][$campo][1] ?? null) === 'archivo', 404);
        $fila = $def['modelo']::findOrFail($id);
        abort_unless($fila->$campo && Storage::exists($fila->$campo), 404);
        Bitacora::log("{$tipo}_archivo_descargado", $fila);

        return Storage::download($fila->$campo, "{$tipo}-{$id}.".pathinfo($fila->$campo, PATHINFO_EXTENSION));
    }

    private function filas(Request $request, string $tipo): array
    {
        $def = Matrices::def($tipo);
        abort_if(! empty($def['privado']) && ! $request->user()->esRol('admin_sst'), 403, 'Información de salud: solo la ve SST.');
        $q = $def['modelo']::query();
        $anio = null;
        if (! empty($def['por_anio'])) {
            $anio = (int) $request->query('anio', now()->year);
            $q->where('anio', $anio);
        }

        return [$def, ($def['consulta'])($q), $anio];
    }

    private function formulario(string $tipo, array $def, $fila)
    {
        $trabajadores = Trabajador::where('activo', true)->orWhere('id', $fila->responsable_id ?? 0)->orderBy('nombre')->pluck('nombre', 'id');

        return view('matrices.form', compact('tipo', 'def', 'fila', 'trabajadores'));
    }

    private function guardar(Request $request, array $def, $fila)
    {
        $reglas = [];
        foreach ($def['campos'] as $n => $c) {
            $reglas[$n] = [empty($c[3]) ? 'nullable' : 'required', ...match ($c[1]) {
                'text' => ['string', 'max:255'],
                'textarea' => ['string', 'max:5000'],
                'select' => [Rule::in(array_map('strval', array_keys($c[2])))],
                'number' => ['numeric', 'min:0', $n === 'anio' ? 'between:2000,2100' : 'max:999999999'],
                'date' => ['date'],
                'time' => ['date_format:H:i'],
                'bool' => ['boolean'],
                'trabajador' => [Rule::exists('trabajadores', 'id')->where('empresa_id', Tenant::id())],
                'archivo' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:10240'],
            }];
        }
        if (isset($def['campos']['cierre'])) {
            $reglas['cierre'][] = 'required_if:estado,cerrada';
        }
        if (isset($def['campos']['fecha_ejecucion'])) {
            $reglas['fecha_ejecucion'][] = 'required_if:estado,ejecutada';
        }
        $datos = $request->validate($reglas, [], array_map(fn ($c) => mb_strtolower($c[0]), $def['campos']));
        foreach ($def['campos'] as $n => $c) {
            if ($c[1] === 'bool') {
                $datos[$n] = $request->boolean($n);
            }
        }

        $archivos = array_filter($def['campos'], fn ($c) => $c[1] === 'archivo');
        $fila->fill(array_diff_key($datos, $archivos));
        ($def['antes_guardar'] ?? fn () => null)($fila);
        if (isset($def['campos']['cierre'])) {
            $fila->cerrada_at = $fila->estado === 'cerrada' ? ($fila->cerrada_at ?? now()) : null;
            $fila->user_id ??= $request->user()->id;
        }
        $fila->save();
        foreach (array_keys($archivos) as $n) {
            if ($f = $request->file($n)) {
                if ($fila->$n) {
                    Storage::delete($fila->$n);
                }
                $fila->update([$n => $f->storeAs('matrices/'.Tenant::id().'/'.class_basename($fila), "{$fila->id}-{$n}.{$f->extension()}")]);
            }
        }
        ($def['despues_guardar'] ?? fn () => null)($fila, $request);
        Bitacora::log(class_basename($fila).($fila->wasRecentlyCreated ? '_creado' : '_actualizado'), $fila);

        return $fila;
    }
}
