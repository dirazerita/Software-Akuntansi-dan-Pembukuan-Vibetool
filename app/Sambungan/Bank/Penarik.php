<?php

namespace App\Sambungan\Bank;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\MesinMutasi;
use App\Models\Akun;
use App\Models\Sambungan;
use Illuminate\Support\Carbon;

/** Mengambil mutasi dari sambungan, lalu memasukkannya lewat jalur yang sama dengan impor berkas. */
final class Penarik
{
    /** Mundur beberapa hari karena bank kadang membukukan transaksi terlambat. */
    private const ULANG = 4;

    /** @return array{0:int,1:int,2:int} baru, sudah ada, dicatat otomatis */
    public static function jalankan(Sambungan $s, ?Carbon $dari = null): array
    {
        $a = Akun::find($s->akun_id) ?? throw new GalatAkuntansi('Pilih akun kas atau bank untuk sambungan ini.');
        $mulai = Carbon::parse($s->meta['mulai'] ?? today()->subDays(7));
        $dari ??= $s->terakhir_pada ? $s->terakhir_pada->copy()->startOfDay()->subDays(self::ULANG)->max($mulai) : $mulai;
        $dari = $dari->copy()->max(today()->subDays(90));
        /** @var PenyediaBank $p */
        $p = $s->penyedia();
        // Ambil dulu dari luar, baru buka transaksi basis data.
        $baris = array_values(array_filter($p->mutasi($dari, today()), fn ($b) => $b['jumlah'] !== 0 && $b['tanggal'] >= $mulai->toDateString()));
        usort($baris, fn ($x, $y) => $x['tanggal'] <=> $y['tanggal']);

        return MesinMutasi::masukkan($a, $baris, $s->penyedia, (bool) ($s->meta['cocokkan'] ?? false));
    }
}
