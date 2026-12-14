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

        // Usuarios de la empresa sin ficha de trabajador (p. ej. el administrador SST creado antes junto con la empresa).
        $sinFicha = User::where('empresa_id', Tenant::id())->where('rol', '!=', 'superadmin')->whereDoesntHave('trabajador')
            ->when($q, fn ($w) => $w->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('email', 'like', "%$q%")))
            ->orderBy('name')->get();

        return view('trabajadores.index', compact('trabajadores', 'q', 'sinFicha'));
    }

    public function create(Request $request)
    {
        $t = new Trabajador(['activo' => true]);
        // "Completar ficha" de un usuario que aún no es trabajador: se precargan su nombre, correo y rol.
        if ($u = User::where('empresa_id', Tenant::id())->whereDoesntHave('trabajador')->find($request->integer('usuario') ?: null)) {
            $t->nombre = $u->name;
            $t->setRelation('user', $u);
        }

        return view('trabajadores.form', ['t' => $t, 'roles' => $this->roles()]);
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
            'licencias' => 'nullable|array|max:8',
            'licencias.*.categoria' => ['required', 'distinct', Rule::in(array_keys(Trabajador::CATEGORIAS))],
            'licencias.*.vence' => 'nullable|date',
            'alturas_certificado_vence' => 'nullable|date',
            'examen_medico_vence' => 'nullable|date',
        ], [
            'licencias.*.categoria.required' => 'Elige la categoría de la licencia.',
            'licencias.*.categoria.distinct' => 'Esa categoría ya está en otra licencia.',
        ]);
        $datos['licencias'] = array_values($datos['licencias'] ?? []);
        $datos['cedula'] = preg_replace('/\D/', '', $datos['cedula']);
        $datos['apto_alturas'] = $request->boolean('apto_alturas');
        $datos['activo'] = $request->boolean('activo');

        $acceso = null;
        if ($request->boolean('acceso')) {
            // Un usuario de la empresa que aún no es trabajador (p. ej. el administrador SST creado con la empresa) se vincula.
            $libre = $t?->user_id ? null : $this->usuarioSinTrabajador((string) $request->input('email'));
            $acceso = $request->validate([
                'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($t?->user_id ?? $libre?->id)],
                'rol' => ['required', Rule::in(array_keys($this->roles()))],
            ]);
        }

        return [$datos, $acceso];
    }

    private function usuarioSinTrabajador(string $email): ?User
    {
        return $email === '' ? null : User::where('email', $email)->where('empresa_id', Tenant::id())->whereDoesntHave('trabajador')->first();
    }

    /** Crea, actualiza o desactiva la cuenta de acceso ligada al trabajador. */
    private function sincronizarUsuario(Trabajador $t, ?array $acceso): void
    {
        $user = $t->user ?? $this->usuarioSinTrabajador($acceso['email'] ?? '');
        if (! $acceso) {
            $t->user?->update(['activo' => false]);

            return;
        }
        if ($user && ! $t->user_id) {
            $t->user()->associate($user)->save();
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
