<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Empresa;
use App\Models\Trabajador;
use App\Models\User;
use App\Support\Cumplimiento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Solo superadministrador: alta de empresas cliente, su identidad corporativa y opciones, y cambio de empresa activa. */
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
            'admin_cedula' => 'required|string|max:20',
            'admin_cargo' => 'nullable|string|max:100',
        ], [], ['admin_nombre' => 'nombre del administrador', 'admin_email' => 'correo del administrador', 'admin_cedula' => 'cédula del administrador',
            'admin_cargo' => 'cargo del administrador']);
        $admin['admin_cedula'] = preg_replace('/\D/', '', $admin['admin_cedula']);

        $empresa = DB::transaction(function () use ($datos, $admin) {
            $empresa = Empresa::create($datos);
            $this->guardarLogo(request(), $empresa);
            $user = User::create([
                'empresa_id' => $empresa->id, 'name' => $admin['admin_nombre'], 'email' => $admin['admin_email'],
                'rol' => 'admin_sst', 'password' => Str::random(40),
            ]);
            // El administrador SST también es trabajador: así sale en "Trabajadores y usuarios", registra su firma y puede firmar formatos.
            (new Trabajador(['cedula' => $admin['admin_cedula'], 'nombre' => $admin['admin_nombre'], 'cargo' => ($admin['admin_cargo'] ?? null) ?: 'Administrador SST', 'activo' => true]))
                ->forceFill(['empresa_id' => $empresa->id, 'user_id' => $user->id])->save();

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
        $this->guardarLogo($request, $empresa);
        Bitacora::log('empresa_actualizada', $empresa);

        return redirect()->route('empresas.index')->with('ok', 'Empresa actualizada.');
    }

    public function entrar(Empresa $empresa)
    {
        session(['empresa_id' => $empresa->id]);

        return redirect()->route('inicio')->with('ok', "Trabajando en {$empresa->nombre}.");
    }

    /** Logo de la empresa (barra superior y documentos). Privado: solo lo ven sus usuarios y el superadministrador. */
    public function logo(Request $request, Empresa $empresa)
    {
        $u = $request->user();
        abort_unless($u->rol === 'superadmin' || $u->empresa_id === $empresa->id, 404);
        abort_unless($empresa->logo_path && Storage::exists($empresa->logo_path), 404);

        return Storage::response($empresa->logo_path, null, ['Cache-Control' => 'private, max-age=604800']);
    }

    private function guardarLogo(Request $request, Empresa $empresa): void
    {
        if ($request->boolean('quitar_logo') && $empresa->logo_path) {
            Storage::delete($empresa->logo_path);
            $empresa->update(['logo_path' => null]);
        }
        if ($archivo = $request->file('logo')) {
            if ($empresa->logo_path) {
                Storage::delete($empresa->logo_path);
            }
            $empresa->update(['logo_path' => $archivo->storeAs('logos', $empresa->id.'-'.now()->timestamp.'.'.$archivo->extension())]);
        }
    }

    private function validar(Request $request, ?Empresa $empresa = null): array
    {
        $color = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/', function ($attr, $v, $fail) {
            // La barra, los botones y las pestañas llevan texto blanco encima: un color muy claro lo vuelve ilegible.
            if ($v && Empresa::contrasteConBlanco($v) < 3) {
                $fail('El color es muy claro: el texto blanco no se leería encima. Elige un tono más oscuro.');
            }
        }];
        $marca = $request->validate([
            'usar_marca' => 'boolean',
            'color_primario' => $color,
            'color_secundario' => $color,
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048|dimensions:max_width=3000,max_height=3000',
            'quitar_logo' => 'boolean',
            'ajustes.nombre_corto' => 'nullable|string|max:40',
            'ajustes.encabezado' => 'nullable|string|max:120',
            'ajustes.pie' => 'nullable|string|max:300',
            'ajustes.jornada' => ['nullable', 'in:'.implode(',', array_keys(Cumplimiento::JORNADAS))],
            'ajustes.festivos' => 'nullable|in:0,1',
        ], [], ['color_primario' => 'color principal', 'color_secundario' => 'color secundario', 'ajustes.encabezado' => 'encabezado de documentos', 'ajustes.pie' => 'pie de página']);
        $usar = $request->boolean('usar_marca');
        $ajustes = collect($marca['ajustes'] ?? [])->map(fn ($v) => is_string($v) ? trim($v) : $v)
            // Solo se guarda lo que difiere del estándar: así un cambio futuro del estándar llega a quien no personalizó.
            ->reject(fn ($v, $k) => $v === null || $v === '' || (string) $v === (string) (is_bool(Empresa::AJUSTES[$k]) ? (int) Empresa::AJUSTES[$k] : Empresa::AJUSTES[$k]))
            ->map(fn ($v, $k) => $k === 'festivos' ? $v === '1' : $v)->all();

        return $this->datos($request, $empresa) + [
            'color_primario' => $usar ? ($marca['color_primario'] ?? null) : null,
            'color_secundario' => $usar ? ($marca['color_secundario'] ?? null) : null,
            'ajustes' => $ajustes ?: null,
        ];
    }

    private function datos(Request $request, ?Empresa $empresa = null): array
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
