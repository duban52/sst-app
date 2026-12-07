<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Uso: ->middleware('rol:admin_sst,supervisor'). El superadministrador siempre pasa. */
class Rol
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        abort_unless($request->user()?->esRol(...$roles), 403, 'No tienes permiso para esta sección.');

        return $next($request);
    }
}
