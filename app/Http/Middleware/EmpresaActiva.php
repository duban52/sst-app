<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Cuenta activa y empresa definida; el superadministrador debe elegir una empresa primero. */
class EmpresaActiva
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user->activo || ($user->empresa && ! $user->empresa->activo)) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'Tu cuenta está inactiva. Contacta al administrador.']);
        }
        if (! $user->datos_aceptados_at) {
            return redirect()->guest(route('autorizacion'));
        }
        if (! Tenant::id()) {
            return $user->rol === 'superadmin'
                ? redirect()->route('empresas.index')->with('info', 'Elige una empresa para trabajar.')
                : abort(403, 'Tu usuario no tiene empresa asignada.');
        }

        return $next($request);
    }
}
