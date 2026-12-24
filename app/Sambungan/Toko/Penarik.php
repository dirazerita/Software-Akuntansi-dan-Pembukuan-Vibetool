<?php

namespace App\Sambungan\Toko;

use App\Akuntansi\MesinToko;
use App\Models\PesananToko;
use App\Models\Sambungan;
use Illuminate\Support\Carbon;

/** Mengambil pesanan yang berubah dan uang yang sudah cair, lalu menyerahkannya ke MesinToko. */
final class Penarik
{
    /** @return array<string,int> */
    public static function jalankan(Sambungan $s): array
    {
        /** @var PenyediaToko $p */
        $p = $s->penyedia();
        $mulai = Carbon::parse($s->meta['mulai'] ?? today())->startOfDay();
        $sejak = $s->terakhir_pada ? $s->terakhir_pada->copy()->subHours(2)->max($mulai) : $mulai;
        $jumlah = [];
        $tambah = function (array $n) use (&$jumlah) {
            foreach ($n as $k => $v) {
                $jumlah[$k] = ($jumlah[$k] ?? 0) + $v;
            }
        };
        $daftar = array_filter($p->pesanan($sejak), fn ($x) => $x['tanggal'] >= $mulai->toDateString());
        foreach (collect($daftar)->groupBy(fn ($x) => $x['kanal'] ?? $p::KANAL) as $kanal => $isi) {
            $tambah(MesinToko::masukkan($kanal, $isi->all(), $s));
        }
        // Pesanan yang sudah selesai tetapi uangnya belum tercatat.
        $tunggu = PesananToko::where('sambungan_id', $s->id)->where('status', 'dicatat')->where('keadaan', 'selesai')->whereNull('cair')->orderBy('id')->limit(100)->get();
        if ($tunggu->isNotEmpty()) {
            foreach (collect($p->cair($tunggu->pluck('nomor')->all()))->groupBy(fn ($x) => $tunggu->firstWhere('nomor', (string) $x['nomor'])->kanal) as $kanal => $isi) {
                $tambah(MesinToko::masukkan($kanal, $isi->all(), $s));
            }
        }

        return $jumlah;
    }
}
