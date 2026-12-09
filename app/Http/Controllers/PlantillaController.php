<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Plantilla;
use App\Models\User;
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
        // Enlace ATS ↔ permiso de alturas: los campos con el mismo identificador en ambos se traen de uno al otro.
        $otro = Formato::ENLACES[$plantilla->clave] ?? null;
        $enlazado = $otro ? Plantilla::where('clave', $otro)->first() : null;

        return view('plantillas.edit', [
            'p' => $plantilla,
            'tipos' => Formato::TIPOS,
            'flujos' => Formato::FLUJOS,
            'roles' => collect(User::ROLES)->except('superadmin')->all(),
            'sistema' => Formato::sistema($plantilla->clave),
            'enlazado' => $enlazado,
            'camposEnlazado' => $enlazado ? collect(Formato::campos($enlazado->definicion))->mapWithKeys(fn ($c) => [$c['id'] => $c['label']])->all() : [],
            'equivalentes' => Formato::EQUIVALENTES,
        ]);
    }

    public function update(Request $request, Plantilla $plantilla)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:150',
            'codigo' => 'nullable|string|max:30',
            'definicion' => 'required|json|max:200000',
        ]);
        $def = json_decode($datos['definicion'], true);
        if (! is_array($def)) {
            throw ValidationException::withMessages(['definicion' => 'La definición del formato no es válida.']);
        }
        // El preoperacional siempre queda enviado al guardarlo; quién lo diligencia lo da el vehículo asignado.
        if ($plantilla->esPreoperacional()) {
            unset($def['flujo'], $def['crean']);
        }
        if (empty($def['crean'])) {
            unset($def['crean']);
        }
        if ($errores = Formato::errores($def, $plantilla->clave)) {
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
