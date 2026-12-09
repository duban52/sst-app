<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\User;
use App\Notifications\CodigoAcceso;
use App\Support\Confianza;
use App\Support\Totp;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Validation\NotPwnedVerifier;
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
        // Contraseña que aparece en filtraciones públicas: puede entrar, pero debe cambiarla antes de seguir.
        if (! self::clavesSeguras()->verify(['value' => $datos['password'], 'threshold' => 0])) {
            $user->forceFill(['debe_cambiar_clave' => true])->save();
            Bitacora::log('clave_filtrada_detectada', null, ['user_id' => $user->id]);
        }

        $recordar = $request->boolean('recordar');
        $pideCodigo = $user->autenticadorActivo() || $user->dos_factores || $user->requiereAutenticador();
        // Navegador marcado como confiable al pasar el segundo factor: no se vuelve a pedir el código.
        if ($pideCodigo && Confianza::esConfiable($request, $user)) {
            Bitacora::log('2fa_omitido_dispositivo_confiable', null, ['user_id' => $user->id]);

            return $this->entrar($request, $user, $recordar);
        }
        if ($user->autenticadorActivo()) {
            $request->session()->put('2fa', ['id' => $user->id, 'recordar' => $recordar, 'modo' => 'app', 'vence' => now()->addMinutes(10)->timestamp, 'intentos' => 0]);

            return redirect()->route('2fa');
        }
        // Un administrador sin app configurada entra con código al correo y luego debe configurarla.
        if ($user->dos_factores || $user->requiereAutenticador()) {
            $request->session()->put('2fa', ['id' => $user->id, 'recordar' => $recordar, 'modo' => 'correo']);
            $this->enviarCodigo($request, $user);

            return redirect()->route('2fa');
        }

        return $this->entrar($request, $user, $recordar);
    }

    /** Consulta Have I Been Pwned por k-anonimato: solo sale el inicio del hash SHA-1, nunca la contraseña. Si no responde, deja pasar. */
    public static function clavesSeguras(): NotPwnedVerifier
    {
        return new NotPwnedVerifier(app(Http::class), 3);
    }

    /** Segundo paso: código de la app autenticadora o de 6 dígitos enviado al correo; 10 minutos y 5 intentos. */
    public function codigoForm(Request $request)
    {
        abort_unless($request->session()->has('2fa.id'), 404);

        return view('auth.codigo', ['email' => User::find(session('2fa.id'))?->email, 'modo' => session('2fa.modo', 'correo'), 'dias' => Confianza::dias()]);
    }

    public function verificarCodigo(Request $request)
    {
        $p = $request->session()->get('2fa');
        if (! $p || now()->timestamp > $p['vence'] || $p['intentos'] >= 5) {
            $request->session()->forget('2fa');

            return redirect()->route('login')->withErrors(['email' => 'El código venció o se agotaron los intentos. Ingresa de nuevo.']);
        }
        $request->validate(['codigo' => 'required|digits:6']);
        $user = User::where('activo', true)->findOrFail($p['id']);
        $paso = $p['modo'] === 'app' ? Totp::verificar($user->totp_secret, $request->input('codigo'), $user->totp_paso) : null;
        if (! $paso && ($p['modo'] === 'app' || ! Hash::check($request->input('codigo'), $p['hash']))) {
            $request->session()->put('2fa.intentos', $p['intentos'] + 1);
            Bitacora::log('2fa_fallido', null, ['user_id' => $p['id']]);

            return back()->withErrors(['codigo' => 'Código incorrecto.']);
        }
        if ($paso) {
            $user->forceFill(['totp_paso' => $paso])->save();
        }
        $request->session()->forget('2fa');
        if ($request->boolean('confiar')) {
            Confianza::recordar($request, $user);
        }

        return $this->entrar($request, $user, $p['recordar']);
    }

    /** También sirve si el administrador perdió el celular: el código al correo sigue siendo un segundo factor. */
    public function reenviarCodigo(Request $request)
    {
        $user = User::where('activo', true)->find(session('2fa.id'));
        abort_unless($user, 404);
        if (session('2fa.modo') === 'app') {
            Bitacora::log('2fa_correo_en_vez_de_app', null, ['user_id' => $user->id]);
        }
        $request->session()->put('2fa.modo', 'correo');
        $this->enviarCodigo($request, $user);

        return back()->with('ok', 'Te enviamos un código a tu correo.');
    }

    private function enviarCodigo(Request $request, User $user): void
    {
        $codigo = (string) random_int(100000, 999999);
        $request->session()->put('2fa.hash', Hash::make($codigo));
        $request->session()->put('2fa.vence', now()->addMinutes(10)->timestamp);
        $request->session()->put('2fa.intentos', 0);
        $user->notify(new CodigoAcceso($codigo));
        // Solo fuera de producción: el código queda en storage/logs para poder entrar si el correo no sale.
        if (! app()->isProduction()) {
            \Illuminate\Support\Facades\Log::info("Código de acceso de {$user->email}: {$codigo}");
        }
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
            $user->forceFill(['password' => $clave, 'remember_token' => Str::random(60), 'debe_cambiar_clave' => false])->save();
            Confianza::olvidarTodos($user);
            event(new PasswordReset($user));
        });

        return $estado === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('ok', 'Contraseña actualizada. Ya puedes ingresar.')
            : back()->withErrors(['email' => 'El enlace no es válido o ya venció. Solicita uno nuevo.']);
    }
}
