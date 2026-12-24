<?php

namespace App\Akuntansi;

use App\Models\AturanPersetujuan;
use App\Models\Dokumen;
use App\Models\Pemberitahuan;
use App\Models\Persetujuan as Catatan;
use Illuminate\Support\Facades\DB;

/** Persetujuan bertingkat menurut jenis dokumen dan nilainya. */
final class Persetujuan
{
    private static function aturan(Dokumen $d)
    {
        $nilai = Uang::keDasar($d->total + $d->potongan_pajak, $d->kurs);

        return AturanPersetujuan::where('jenis', $d->jenis)->where('aktif', true)->where('minimal', '<=', $nilai)->orderBy('tingkat')->get()->unique('tingkat');
    }

    public static function perlu(Dokumen $d): bool
    {
        return self::aturan($d)->isNotEmpty();
    }

    public static function minta(Dokumen $d): void
    {
        Catatan::where('sumber_type', 'Dokumen')->where('sumber_id', $d->id)->where('status', 'menunggu')->delete();
        foreach (self::aturan($d) as $a) {
            Catatan::create(['sumber_type' => 'Dokumen', 'sumber_id' => $d->id, 'tingkat' => $a->tingkat, 'peran_id' => $a->peran_id]);
        }
        Pemberitahuan::create(['jenis' => 'persetujuan', 'judul' => "{$d->info('label')} {$d->nomor} menunggu persetujuan", 'isi' => $d->namaKontak().', '.Uang::rp($d->total, $d->mata_uang), 'tautan' => "/dokumen/{$d->id}"]);
    }

    public static function giliran(Dokumen $d): ?Catatan
    {
        return Catatan::with('peran')->where('sumber_type', 'Dokumen')->where('sumber_id', $d->id)->where('status', 'menunggu')->orderBy('tingkat')->first();
    }

    public static function bolehPutuskan(Dokumen $d): bool
    {
        $g = self::giliran($d);
        $a = Konteks::anggota();

        return $g && $a && ($a->peran->pemilik || $a->peran_id === $g->peran_id);
    }

    public static function putuskan(Dokumen $d, bool $setuju, ?string $catatan = null): void
    {
        DB::transaction(function () use ($d, $setuju, $catatan) {
            Konteks::kunci($d);
            if ($d->status !== 'menunggu' || ! self::bolehPutuskan($d)) {
                throw new GalatAkuntansi('Giliran persetujuan ini bukan milik peran Anda.');
            }
            self::giliran($d)->update(['status' => $setuju ? 'setuju' : 'tolak', 'user_id' => auth()->id(), 'catatan' => $catatan]);
            if (! $setuju) {
                Catatan::where('sumber_type', 'Dokumen')->where('sumber_id', $d->id)->where('status', 'menunggu')->delete();
                $d->update(['status' => 'ditolak']);
            } elseif (! self::giliran($d)) {
                MesinDokumen::sahkan($d);
            }
        });
    }
}
