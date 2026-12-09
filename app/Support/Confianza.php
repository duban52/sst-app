<?php

namespace App\Support;

use App\Models\Bitacora;
use App\Models\DispositivoConfiable;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * "Confiar en este dispositivo": tras pasar el segundo factor, el navegador guarda un token al azar
 * (en la base solo queda su hash) y no se vuelve a pedir el código durante unos días.
 * Se vuelve a pedir si el token vence, si se cambia la contraseña o si el dispositivo aparece en
 * demasiadas redes distintas (las IP se agrupan por red: /16 en IPv4 y /48 en IPv6).
 */
class Confianza
{
    public static function dias(): int
    {
        return max(1, (int) config('auth.confianza.dias', 15));
    }

    public static function redesMaximas(): int
    {
        return max(1, (int) config('auth.confianza.redes', 3));
    }

    public static function cookie(User $user): string
    {
        return 'sst_confiable_'.$user->id;
    }

    /** Red a la que pertenece una IP: los dos primeros octetos en IPv4 y los primeros 48 bits en IPv6. */
    public static function red(?string $ip): string
    {
        $bin = @inet_pton((string) $ip);
        if ($bin === false) {
            return (string) $ip;
        }
        if (strlen($bin) === 4) {
            return inet_ntop(substr($bin, 0, 2)."\0\0").'/16';
        }

        return inet_ntop(substr($bin, 0, 6).str_repeat("\0", 10)).'/48';
    }

    /** ¿Este navegador está marcado como confiable para el usuario? Si la red es nueva, la anota o retira la confianza. */
    public static function esConfiable(Request $request, User $user): bool
    {
        $token = $request->cookie(self::cookie($user));
        if (! is_string($token) || $token === '') {
            return false;
        }
        $disp = DispositivoConfiable::where('user_id', $user->id)->where('token_hash', hash('sha256', $token))->first();
        if (! $disp) {
            return false;
        }
        if ($disp->vence_en->isPast()) {
            $disp->delete();

            return false;
        }
        $red = self::red($request->ip());
        $redes = $disp->redes ?? [];
        if (! in_array($red, $redes, true)) {
            if (count($redes) >= self::redesMaximas()) {
                $disp->delete();
                Cookie::queue(Cookie::forget(self::cookie($user)));
                Bitacora::log('dispositivo_confiable_retirado', null, ['user_id' => $user->id, 'motivo' => 'muchas redes']);

                return false;
            }
            $redes[] = $red;
        }
        $disp->forceFill(['redes' => $redes, 'ip' => $request->ip(), 'ultimo_uso' => now()])->save();

        return true;
    }

    /** Marca el navegador actual como confiable durante los días configurados. */
    public static function recordar(Request $request, User $user): void
    {
        DispositivoConfiable::where('user_id', $user->id)->where('vence_en', '<', now())->delete();
        $anterior = $request->cookie(self::cookie($user));
        if (is_string($anterior) && $anterior !== '') {
            DispositivoConfiable::where('user_id', $user->id)->where('token_hash', hash('sha256', $anterior))->delete();
        }
        $token = Str::random(64);
        DispositivoConfiable::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'redes' => [self::red($request->ip())],
            'ip' => $request->ip(),
            'agente' => substr((string) $request->userAgent(), 0, 200),
            'ultimo_uso' => now(),
            'vence_en' => now()->addDays(self::dias()),
        ]);
        Cookie::queue(self::cookie($user), $token, self::dias() * 24 * 60, null, null, null, true, false, 'lax');
        Bitacora::log('dispositivo_confiable_agregado', null, ['user_id' => $user->id]);
    }

    /** Retira la confianza de todos los dispositivos del usuario (al cambiar la contraseña o a pedido). */
    public static function olvidarTodos(User $user): int
    {
        return DispositivoConfiable::where('user_id', $user->id)->delete();
    }
}
