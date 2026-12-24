<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class KepalaAman
{
    public function handle(Request $r, Closure $next)
    {
        $x = $next($r);
        $x->headers->set('X-Content-Type-Options', 'nosniff');
        $x->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $x->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $x->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
        if ($r->isSecure()) {
            $x->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $x;
    }
}
