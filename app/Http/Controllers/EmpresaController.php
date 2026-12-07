<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Solo superadministrador: alta de empresas cliente y cambio de empresa activa. */
class EmpresaController extends Controller
{
    public function index()
    {
        return view('empresas.index', ['empresas' => Empresa::withCount('plantillas')->orderBy('nombre')->get()]);
    }

    public function create()
    {
        return view('empresas.form', ['empresa' => new Empresa(['clase_riesgo' => 1, 'activo' => true])]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $admin = $request->validate([
            'admin_nombre' => 'required|string|max:120',
            'admin_email' => 'required|email|max:150|unique:users,email',
        ]);

        $empresa = DB::transaction(function () use ($datos, $admin) {
            $empresa = Empresa::create($datos);
            User::create([
                'empresa_id' => $empresa->id, 'name' => $admin['admin_nombre'], 'email' => $admin['admin_email'],
                'rol' => 'admin_sst', 'password' => Str::random(40),
            ]);

            return $empresa;
        });
        Password::sendResetLink(['email' => $admin['admin_email']]);
        Bitacora::log('empresa_creada', $empresa);

        return redirect()->route('empresas.index')->with('ok', "Empresa creada. Enviamos a {$admin['admin_email']} el enlace para crear su contraseña.");
    }

    public function edit(Empresa $empresa)
    {
        return view('empresas.form', compact('empresa'));
    }

    public function update(Request $request, Empresa $empresa)
    {
        $empresa->update($this->validar($request, $empresa));
        Bitacora::log('empresa_actualizada', $empresa);

        return redirect()->route('empresas.index')->with('ok', 'Empresa actualizada.');
    }

    public function entrar(Empresa $empresa)
    {
        session(['empresa_id' => $empresa->id]);

        return redirect()->route('inicio')->with('ok', "Trabajando en {$empresa->nombre}.");
    }

    private function validar(Request $request, ?Empresa $empresa = null): array
    {
        return $request->validate([
            'nombre' => 'required|string|max:150',
            'nit' => ['required', 'string', 'max:30', Rule::unique('empresas')->ignore($empresa)],
            'ciudad' => 'nullable|string|max:80',
            'direccion' => 'nullable|string|max:150',
            'telefono' => 'nullable|string|max:30',
            'actividad_economica' => 'nullable|string|max:150',
            'clase_riesgo' => 'required|integer|between:1,5',
            'arl' => 'nullable|string|max:80',
            'activo' => 'boolean',
        ]) + ['activo' => $request->boolean('activo')];
    }
}
