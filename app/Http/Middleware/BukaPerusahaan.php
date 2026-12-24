<?php

namespace App\Http\Middleware;

use App\Akuntansi\Konteks;
use App\Models\Anggota;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

/** Menentukan perusahaan yang dibuka dan memastikan pengguna memang anggotanya. */
class BukaPerusahaan
{
    public function handle(Request $r, Closure $next)
    {
        $u = $r->user();
        $semua = Anggota::with('perusahaan', 'peran')->where('user_id', $u->id)->get()->filter(fn ($a) => $a->berlaku());
        if ($semua->isEmpty()) {
            return redirect('/perusahaan/baru');
        }
        $a = $semua->firstWhere('perusahaan_id', $u->perusahaan_terakhir_id) ?? $semua->first();
        Konteks::pakai($a->perusahaan, $a);
        View::share(['usaha' => $a->perusahaan, 'anggota' => $a, 'perusahaanSaya' => $semua->pluck('perusahaan')]);

        return $next($r);
    }

    public function terminate(): void
    {
        Konteks::pakai(null);
    }
}
