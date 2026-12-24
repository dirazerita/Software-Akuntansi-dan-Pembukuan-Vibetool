<?php

namespace App\Http\Middleware;

use App\Akuntansi\Konteks;
use Closure;
use Illuminate\Http\Request;

class CekIzin
{
    public function handle(Request $r, Closure $next, string $izin)
    {
        abort_unless(Konteks::boleh($izin), 403, 'Peran Anda tidak punya izin untuk halaman ini. Minta pemilik perusahaan mengubahnya di Pengaturan, Pengguna.');

        return $next($r);
    }
}
