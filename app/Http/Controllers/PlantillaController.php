<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Plantilla;
use App\Support\Formato;
use App\Support\PlantillasBase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Formatos configurables por empresa. Cada guardado crea una nueva versión; lo ya diligenciado conserva la suya. */
class PlantillaController extends Controller
{
    public function index()
    {
        return view('plantillas.index', ['plantillas' => Plantilla::orderBy('clave')->get()]);
    }

    /** Inspección nueva propia de la empresa: arranca con una estructura mínima y se completa en el editor. */
    public function store(Request $request)
    {
        $datos = $request->validate(['nombre' => 'required|string|max:150', 'codigo' => 'nullable|string|max:30']);
        $base = 'insp_'.Str::limit(Str::slug($datos['nombre'], '_'), 40, '');
        $clave = $base;
        for ($n = 2; Plantilla::where('clave', $clave)->exists(); $n++) {
            $clave = "{$base}_{$n}";
        }
        $p = Plantilla::create($datos + ['clave' => $clave, 'version' => 1, 'definicion' => PlantillasBase::inspeccionVacia()]);
        Bitacora::log('plantilla_creada', $p);

        return redirect()->route('plantillas.edit', $p)->with('ok', 'Inspección creada. Agrega sus ítems y guarda.');
    }

    public function edit(Plantilla $plantilla)
    {
        return view('plantillas.edit', ['p' => $plantilla, 'tipos' => Formato::TIPOS]);
    }

    public function update(Request $request, Plantilla $plantilla)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:150',
            'codigo' => 'nullable|string|max:30',
            'definicion' => 'required|json|max:200000',
        ]);
        $def = json_decode($datos['definicion'], true);
        if ($errores = Formato::errores($def)) {
            throw ValidationException::withMessages(['definicion' => $errores]);
        }
        $plantilla->update(['nombre' => $datos['nombre'], 'codigo' => $datos['codigo'], 'definicion' => $def, 'version' => $plantilla->version + 1]);
        Bitacora::log('plantilla_actualizada', $plantilla, ['version' => $plantilla->version]);

        return redirect()->route('plantillas.index')->with('ok', "Formato guardado como versión {$plantilla->version}.");
    }

    public function restaurar(Plantilla $plantilla)
    {
        abort_unless(isset(PlantillasBase::todas()[$plantilla->clave]), 404);
        [$nombre, $codigo, $def] = PlantillasBase::todas()[$plantilla->clave];
        $plantilla->update(compact('nombre', 'codigo') + ['definicion' => $def, 'version' => $plantilla->version + 1]);
        Bitacora::log('plantilla_restaurada', $plantilla);

        return back()->with('ok', 'Formato restaurado al original (nueva versión '.$plantilla->version.').');
    }
}
