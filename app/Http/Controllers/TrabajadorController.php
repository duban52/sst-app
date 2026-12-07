<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Trabajador;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Trabajadores y, si se desea, su acceso a la app (usuario + rol). */
class TrabajadorController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $trabajadores = Trabajador::with('user')
            ->when($q, fn ($w) => $w->where(fn ($w) => $w->where('nombre', 'like', "%$q%")->orWhere('cedula', 'like', "%$q%")->orWhere('cargo', 'like', "%$q%")))
            ->orderByDesc('activo')->orderBy('nombre')->paginate(30)->withQueryString();

        return view('trabajadores.index', compact('trabajadores', 'q'));
    }

    public function create()
    {
        return view('trabajadores.form', ['t' => new Trabajador(['activo' => true]), 'roles' => $this->roles()]);
    }

    public function store(Request $request)
    {
        [$datos, $acceso] = $this->validar($request);
        $t = DB::transaction(function () use ($datos, $acceso) {
            $t = Trabajador::create($datos);
            $this->sincronizarUsuario($t, $acceso);

            return $t;
        });
        Bitacora::log('trabajador_creado', $t);

        return redirect()->route('trabajadores.index')->with('ok', 'Trabajador registrado.'.($acceso ? ' Le enviamos el enlace para crear su contraseña.' : ''));
    }

    public function edit(Trabajador $trabajador)
    {
        return view('trabajadores.form', ['t' => $trabajador->load('user'), 'roles' => $this->roles()]);
    }

    public function update(Request $request, Trabajador $trabajador)
    {
        [$datos, $acceso] = $this->validar($request, $trabajador);
        DB::transaction(function () use ($trabajador, $datos, $acceso) {
            $trabajador->update($datos);
            $this->sincronizarUsuario($trabajador, $acceso);
        });
        Bitacora::log('trabajador_actualizado', $trabajador);

        return redirect()->route('trabajadores.index')->with('ok', 'Trabajador actualizado.');
    }

    private function roles(): array
    {
        return collect(User::ROLES)->except('superadmin')->all();
    }

    private function validar(Request $request, ?Trabajador $t = null): array
    {
        $datos = $request->validate([
            'cedula' => ['required', 'string', 'max:20', Rule::unique('trabajadores')->where('empresa_id', Tenant::id())->ignore($t)],
            'nombre' => 'required|string|max:120',
            'cargo' => 'nullable|string|max:100',
            'telefono' => 'nullable|string|max:30',
            'eps' => 'nullable|string|max:80',
            'afp' => 'nullable|string|max:80',
            'arl' => 'nullable|string|max:80',
            'licencia_categoria' => 'nullable|string|max:5',
            'licencia_vence' => 'nullable|date',
            'alturas_certificado_vence' => 'nullable|date',
            'examen_medico_vence' => 'nullable|date',
        ]);
        $datos['cedula'] = preg_replace('/\D/', '', $datos['cedula']);
        $datos['apto_alturas'] = $request->boolean('apto_alturas');
        $datos['activo'] = $request->boolean('activo');

        $acceso = null;
        if ($request->boolean('acceso')) {
            $acceso = $request->validate([
                'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($t?->user_id)],
                'rol' => ['required', Rule::in(array_keys($this->roles()))],
            ]);
        }

        return [$datos, $acceso];
    }

    /** Crea, actualiza o desactiva la cuenta de acceso ligada al trabajador. */
    private function sincronizarUsuario(Trabajador $t, ?array $acceso): void
    {
        $user = $t->user;
        if (! $acceso) {
            $user?->update(['activo' => false]);

            return;
        }
        $nuevo = ! $user;
        $user ??= new User(['password' => Str::random(40), 'empresa_id' => Tenant::id()]);
        $user->fill(['name' => $t->nombre, 'email' => $acceso['email'], 'rol' => $acceso['rol'], 'activo' => $t->activo])->save();
        if ($nuevo) {
            $t->user()->associate($user)->save();
            Password::sendResetLink(['email' => $user->email]);
        }
    }
}
