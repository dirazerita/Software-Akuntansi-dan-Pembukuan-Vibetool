<?php

namespace App\Http\Middleware;

use App\Support\Bahasa;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Memilih bahasa dari akun, atau dari kuki sebelum masuk, lalu menerjemahkan halaman yang sudah jadi. */
class PilihBahasa
{
    public function handle(Request $r, Closure $next)
    {
        Bahasa::pakai($r->user()?->bahasa ?? $r->cookie('bahasa'));
        $x = $next($r);
        if ($x instanceof JsonResponse) {
            $d = $x->getData(true);
            if (is_array($d) && is_string($d['pesan'] ?? null)) {
                $x->setData(['pesan' => Bahasa::t($d['pesan'])] + $d);
            }
        } elseif (method_exists($x, 'content') && is_string($x->getContent()) && str_starts_with((string) $x->headers->get('Content-Type', 'text/html'), 'text/html')) {
            $x->setContent(Bahasa::halaman($x->getContent()));
        }

        return $x;
    }

    public function terminate(): void
    {
        Bahasa::pakai('id');
    }
}
