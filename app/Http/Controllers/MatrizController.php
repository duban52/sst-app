<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Trabajador;
use App\Support\Exportar;
use App\Support\Matrices;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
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

    private function filas(Request $request, string $tipo): array
    {
        $def = Matrices::def($tipo);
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
                'number' => ['numeric', 'min:0', $n === 'anio' ? 'between:2000,2100' : 'max:100000'],
                'date' => ['date'],
                'bool' => ['boolean'],
                'trabajador' => [Rule::exists('trabajadores', 'id')->where('empresa_id', Tenant::id())],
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

        $fila->fill($datos);
        if (isset($def['campos']['cierre'])) {
            $fila->cerrada_at = $fila->estado === 'cerrada' ? ($fila->cerrada_at ?? now()) : null;
            $fila->user_id ??= $request->user()->id;
        }
        $fila->save();
        Bitacora::log(class_basename($fila).($fila->wasRecentlyCreated ? '_creado' : '_actualizado'), $fila);

        return $fila;
    }
}
