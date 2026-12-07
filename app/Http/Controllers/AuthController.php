<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\User;
use App\Notifications\CodigoAcceso;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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

        if (! Auth::validate([...$datos, 'activo' => true])) {
            Bitacora::log('login_fallido', null, ['email' => $datos['email']]);

            return back()->withErrors(['email' => 'Correo o contraseña incorrectos.'])->onlyInput('email');
        }
        $user = User::where('email', $datos['email'])->firstOrFail();

        if ($user->dos_factores) {
            $this->enviarCodigo($request, $user);
            $request->session()->put('2fa', ['id' => $user->id, 'recordar' => $request->boolean('recordar')] + $request->session()->get('2fa', []));

            return redirect()->route('2fa');
        }

        return $this->entrar($request, $user, $request->boolean('recordar'));
    }

    /** Segundo paso: código de 6 dígitos enviado al correo, válido 10 minutos y con 5 intentos. */
    public function codigoForm(Request $request)
    {
        abort_unless($request->session()->has('2fa.id'), 404);

        return view('auth.codigo', ['email' => User::find(session('2fa.id'))?->email]);
    }

    public function verificarCodigo(Request $request)
    {
        $p = $request->session()->get('2fa');
        if (! $p || now()->timestamp > $p['vence'] || $p['intentos'] >= 5) {
            $request->session()->forget('2fa');

            return redirect()->route('login')->withErrors(['email' => 'El código venció o se agotaron los intentos. Ingresa de nuevo.']);
        }
        $request->validate(['codigo' => 'required|digits:6']);
        if (! Hash::check($request->input('codigo'), $p['hash'])) {
            $request->session()->put('2fa.intentos', $p['intentos'] + 1);
            Bitacora::log('2fa_fallido', null, ['user_id' => $p['id']]);

            return back()->withErrors(['codigo' => 'Código incorrecto.']);
        }
        $request->session()->forget('2fa');

        return $this->entrar($request, User::where('activo', true)->findOrFail($p['id']), $p['recordar']);
    }

    public function reenviarCodigo(Request $request)
    {
        $user = User::where('activo', true)->find(session('2fa.id'));
        abort_unless($user, 404);
        $this->enviarCodigo($request, $user);

        return back()->with('ok', 'Te enviamos un código nuevo.');
    }

    private function enviarCodigo(Request $request, User $user): void
    {
        $codigo = (string) random_int(100000, 999999);
        $request->session()->put('2fa.hash', Hash::make($codigo));
        $request->session()->put('2fa.vence', now()->addMinutes(10)->timestamp);
        $request->session()->put('2fa.intentos', 0);
        $user->notify(new CodigoAcceso($codigo));
    }

    private function entrar(Request $request, User $user, bool $recordar)
    {
        Auth::login($user, $recordar);
        $request->session()->regenerate();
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
