<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as Clave;

class AuthController extends Controller
{
    public function loginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $datos = $request->validate(['email' => 'required|email', 'password' => 'required|string']);

        if (! Auth::attempt([...$datos, 'activo' => true], $request->boolean('recordar'))) {
            Bitacora::log('login_fallido', null, ['email' => $datos['email']]);

            return back()->withErrors(['email' => 'Correo o contraseña incorrectos.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['ultimo_acceso' => now()])->save();
        Bitacora::log('login');

        return redirect()->intended(route('inicio'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function olvideForm()
    {
        return view('auth.olvide');
    }

    public function enviarEnlace(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink($request->only('email'));

        // Mismo mensaje exista o no la cuenta, para no revelar qué correos están registrados.
        return back()->with('ok', 'Si el correo está registrado, te enviamos un enlace para crear una nueva contraseña.');
    }

    public function resetForm(Request $request, string $token)
    {
        return view('auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Clave::defaults()],
        ]);

        $estado = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $clave) {
            $user->forceFill(['password' => $clave, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        return $estado === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('ok', 'Contraseña actualizada. Ya puedes ingresar.')
            : back()->withErrors(['email' => 'El enlace no es válido o ya venció. Solicita uno nuevo.']);
    }
}
