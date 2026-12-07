<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Plantilla;
use App\Support\Formato;
use App\Support\PlantillasBase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Formatos configurables por empresa. Cada guardado crea una nueva versión; lo ya diligenciado conserva la suya. */
class PlantillaController extends Controller
{
    public function index()
    {
        return view('plantillas.index', ['plantillas' => Plantilla::orderBy('clave')->get()]);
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
        [$nombre, $codigo, $def] = PlantillasBase::todas()[$plantilla->clave];
        $plantilla->update(compact('nombre', 'codigo') + ['definicion' => $def, 'version' => $plantilla->version + 1]);
        Bitacora::log('plantilla_restaurada', $plantilla);

        return back()->with('ok', 'Formato restaurado al original (nueva versión '.$plantilla->version.').');
    }
}
