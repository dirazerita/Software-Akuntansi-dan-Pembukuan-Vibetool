<?php

namespace App\Http\Middleware;

use App\Akuntansi\Konteks;
use App\Models\Anggota;
use App\Models\KunciApi as Kunci;
use Closure;
use Illuminate\Http\Request;

/** API memakai kunci per perusahaan: Authorization: Bearer ak_... */
class KunciApi
{
    public function handle(Request $r, Closure $next)
    {
        $teks = (string) $r->bearerToken();
        $k = Konteks::tanpaBatas(fn () => Kunci::with('user', 'perusahaan')->where('sidik', hash('sha256', $teks))->first());
        if ($teks === '' || ! $k || ($k->berlaku_sampai && $k->berlaku_sampai->endOfDay()->isPast()) || ! $k->user?->aktif) {
            return response()->json(['pesan' => 'Kunci API tidak dikenal atau sudah berakhir.'], 401);
        }
        $a = Anggota::with('peran')->where('user_id', $k->user_id)->where('perusahaan_id', $k->perusahaan_id)->first();
        if (! $a || ! $a->berlaku()) {
            return response()->json(['pesan' => 'Pemilik kunci bukan lagi anggota perusahaan ini.'], 403);
        }
        if ($k->hanya_baca && ! $r->isMethod('GET')) {
            return response()->json(['pesan' => 'Kunci ini hanya untuk membaca.'], 403);
        }
        Konteks::pakai($k->perusahaan, $a);
        auth()->setUser($k->user);
        $k->timestamps = false;
        $k->forceFill(['dipakai_pada' => now()])->saveQuietly();

        return $next($r);
    }

    public function terminate(): void
    {
        Konteks::pakai(null);
    }
}
