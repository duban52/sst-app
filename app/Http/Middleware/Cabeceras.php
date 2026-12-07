<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Cabeceras de seguridad básicas. */
class Cabeceras
{
    public function handle(Request $request, Closure $next)
    {
        $r = $next($request);
        $r->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $r->headers->set('X-Content-Type-Options', 'nosniff');
        $r->headers->set('Referrer-Policy', 'same-origin');
        $r->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');
        if ($request->isSecure()) {
            $r->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $r;
    }
}
