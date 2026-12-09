<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Support\Confianza;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** App autenticadora (obligatoria para administradores) y cambio obligado de una contraseña filtrada. */
class SeguridadController extends Controller
{
    public function autenticador(Request $request)
    {
        $user = $request->user();
        if (! $request->session()->has('totp_nuevo')) {
            $request->session()->put('totp_nuevo', Totp::secreto());
        }
        $secreto = session('totp_nuevo');
        $uri = Totp::uri($secreto, $user->email);

        return view('seguridad.autenticador', ['user' => $user, 'secreto' => $secreto, 'uri' => $uri, 'qr' => Totp::qr($uri)]);
    }

    public function activar(Request $request)
    {
        $user = $request->user();
        $secreto = $request->session()->get('totp_nuevo');
        abort_unless($secreto, 419);
        $request->validate(['codigo' => 'required|digits:6', 'actual' => [$user->autenticadorActivo() ? 'required' : 'nullable', 'current_password']]);
        $paso = Totp::verificar($secreto, $request->input('codigo'));
        if (! $paso) {
            return back()->withErrors(['codigo' => 'El código no coincide. Revisa que la hora del celular esté en automático y escribe el código que aparece ahora.']);
        }
        $user->forceFill(['totp_secret' => $secreto, 'totp_activado_at' => now(), 'totp_paso' => $paso])->save();
        $request->session()->forget('totp_nuevo');
        Bitacora::log('2fa_app_activada');

        return redirect()->intended(route('inicio'))->with('ok', 'App autenticadora configurada. Desde ahora te pediremos su código al ingresar.');
    }

    /** Solo los roles que no la tienen obligatoria pueden quitarla. */
    public function desactivar(Request $request)
    {
        abort_if($request->user()->requiereAutenticador(), 403, 'Tu rol debe usar la app autenticadora.');
        $request->validate(['actual' => 'required|current_password']);
        $request->user()->forceFill(['totp_secret' => null, 'totp_activado_at' => null, 'totp_paso' => null])->save();
        Bitacora::log('2fa_app_desactivada');

        return redirect()->route('perfil')->with('ok', 'App autenticadora desactivada.');
    }

    public function clave()
    {
        return view('seguridad.clave');
    }

    public function cambiarClave(Request $request)
    {
        $request->validate(['actual' => 'required|current_password', 'password' => ['required', 'confirmed', 'different:actual', Password::defaults()]],
            ['password.different' => 'La nueva contraseña debe ser distinta de la actual.']);
        $request->user()->forceFill(['password' => $request->input('password'), 'debe_cambiar_clave' => false])->save();
        Confianza::olvidarTodos($request->user());
        Bitacora::log('clave_cambiada');

        return redirect()->intended(route('inicio'))->with('ok', 'Contraseña actualizada.');
    }
}
