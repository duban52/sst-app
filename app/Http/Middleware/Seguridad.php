<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Antes de usar la app: cambiar una contraseña filtrada y, si el rol lo exige, configurar la app autenticadora. */
class Seguridad
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user->debe_cambiar_clave) {
            return redirect()->guest(route('seguridad.clave'));
        }
        if ($user->requiereAutenticador() && ! $user->autenticadorActivo()) {
            return redirect()->guest(route('seguridad.autenticador'));
        }

        return $next($request);
    }
}
