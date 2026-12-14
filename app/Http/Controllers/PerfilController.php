<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Trabajador;
use App\Models\User;
use App\Support\Confianza;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\Password;

class PerfilController extends Controller
{
    public function show(Request $request)
    {
        return view('perfil', ['user' => $request->user(), 'yo' => $request->user()->trabajador,
            'confiables' => $request->user()->dispositivosConfiables()->where('vence_en', '>', now())->latest('ultimo_uso')->get()]);
    }

    /** Autorización de tratamiento de datos (Ley 1581 de 2012): se acepta una vez, en el primer ingreso. */
    public function autorizacion(Request $request)
    {
        return view('auth.autorizacion', ['empresa' => $request->user()->empresa?->nombre ?? config('app.name')]);
    }

    public function aceptarDatos(Request $request)
    {
        $request->validate(['acepto' => 'accepted'], ['acepto.accepted' => 'Para usar la aplicación debes aceptar la autorización.']);
        $request->user()->forceFill(['datos_aceptados_at' => now()])->save();
        Bitacora::log('datos_autorizados', $request->user(), ['ip' => $request->ip(), 'agente' => substr((string) $request->userAgent(), 0, 200)]);

        return redirect()->intended(route('inicio'));
    }

    /** Firma registrada: se dibuja una vez y luego se usa con un toque. */
    public function firma(Request $request)
    {
        $request->validate(['firma' => 'required|string|starts_with:data:image/png;base64,|max:400000']);
        $yo = $request->user()->trabajador ?? $this->vincularTrabajador($request);
        $png = base64_decode(substr($request->input('firma'), 22), true);
        abort_if($png === false || ! str_starts_with($png, "\x89PNG"), 422, 'La firma no es una imagen válida.');

        $ruta = "firmas/{$yo->empresa_id}/registradas/{$yo->id}.png";
        Storage::put($ruta, $png);
        $yo->forceFill(['firma_path' => $ruta])->save();
        Bitacora::log('firma_registrada', $yo);

        return back()->with('ok', 'Firma registrada. Ya puedes firmar con un toque.');
    }

    /**
     * La firma registrada es del trabajador. Un usuario sin trabajador (p. ej. el administrador SST creado junto con la
     * empresa) se vincula aquí con su cédula: se usa el trabajador que ya exista con esa cédula o se crea uno.
     */
    private function vincularTrabajador(Request $request): Trabajador
    {
        $user = $request->user();
        abort_unless($user->empresa_id, 403, 'Tu usuario no pertenece a una empresa: la firma registrada es para el personal de una empresa.');
        $datos = $request->validate([
            'cedula' => 'required|string|max:20',
            'cargo' => 'nullable|string|max:100',
        ], [], ['cedula' => 'cédula']);
        $cedula = preg_replace('/\D/', '', $datos['cedula']);
        if ($cedula === '') {
            throw ValidationException::withMessages(['cedula' => 'Escribe tu número de cédula.']);
        }

        $t = Trabajador::withoutGlobalScope('empresa')->where('empresa_id', $user->empresa_id)->where('cedula', $cedula)->first();
        if ($t && $t->user_id && $t->user_id !== $user->id) {
            throw ValidationException::withMessages(['cedula' => 'Esa cédula ya está vinculada a otro usuario. Revísala o pide que la corrijan en Trabajadores.']);
        }
        $t ??= new Trabajador(['cedula' => $cedula, 'nombre' => $user->name, 'activo' => true]);
        $t->empresa_id ??= $user->empresa_id;
        if (! empty($datos['cargo']) && ! $t->cargo) {
            $t->cargo = $datos['cargo'];
        }
        $t->user_id = $user->id;
        $t->save();
        $user->setRelation('trabajador', $t);
        Bitacora::log('trabajador_vinculado', $t);

        return $t;
    }

    public function verFirma(Request $request)
    {
        $yo = $request->user()->trabajador;
        abort_unless($yo?->firma_path && Storage::exists($yo->firma_path), 404);

        return response(Storage::get($yo->firma_path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    /** Foto y datos personales que el usuario quiera agregar; el RH y el contacto de emergencia sirven a la brigada. */
    public function datos(Request $request)
    {
        $datos = $request->validate([
            'foto' => 'nullable|image|max:4096',
            'quitar_foto' => 'boolean',
            'telefono' => 'nullable|string|max:30',
            'direccion' => 'nullable|string|max:200',
            'fecha_nacimiento' => 'nullable|date|before:-14 years',
            'rh' => ['nullable', Rule::in(['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'])],
            'contacto_emergencia' => 'nullable|string|max:120',
            'telefono_emergencia' => 'nullable|string|max:30',
            'presentacion' => 'nullable|string|max:500',
        ], [], ['rh' => 'grupo sanguíneo (RH)', 'fecha_nacimiento' => 'fecha de nacimiento']);
        $user = $request->user();
        unset($datos['foto'], $datos['quitar_foto']);
        if ($request->boolean('quitar_foto') || $request->hasFile('foto')) {
            $user->foto_path && Storage::delete($user->foto_path);
            $datos['foto_path'] = $request->file('foto')?->store('fotos/'.($user->empresa_id ?? 'global'));
        }
        $user->forceFill($datos)->save();
        if ($user->trabajador && ! empty($datos['telefono'])) {
            $user->trabajador->update(['telefono' => $datos['telefono']]);
        }
        Bitacora::log('perfil_actualizado');

        return back()->with('ok', 'Tus datos quedaron guardados.');
    }

    /** Foto de perfil: la ven los usuarios de la misma empresa. */
    public function foto(Request $request, User $user)
    {
        abort_unless($user->foto_path && ($user->id === $request->user()->id || $user->empresa_id === $request->user()->empresa_id) && Storage::exists($user->foto_path), 404);

        return Storage::response($user->foto_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function dosFactores(Request $request)
    {
        $request->validate(['actual' => 'required|current_password']);
        $activo = ! $request->user()->dos_factores;
        $request->user()->forceFill(['dos_factores' => $activo])->save();
        Bitacora::log($activo ? '2fa_activado' : '2fa_desactivado');

        return back()->with('ok', $activo ? 'Verificación en dos pasos activada: al ingresar te pediremos un código enviado a tu correo.' : 'Verificación en dos pasos desactivada.');
    }

    /** Vuelve a pedir el segundo factor en todos los navegadores que se marcaron como confiables. */
    public function olvidarDispositivos(Request $request)
    {
        $n = Confianza::olvidarTodos($request->user());
        Bitacora::log('dispositivos_confiables_retirados', null, ['cantidad' => $n]);

        return back()->with('ok', 'Listo: te pediremos el código de verificación en todos tus dispositivos.');
    }

    public function clave(Request $request)
    {
        $request->validate([
            'actual' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $request->user()->update(['password' => $request->input('password')]);
        Confianza::olvidarTodos($request->user());
        Bitacora::log('clave_cambiada');

        return back()->with('ok', 'Contraseña actualizada.');
    }
}
