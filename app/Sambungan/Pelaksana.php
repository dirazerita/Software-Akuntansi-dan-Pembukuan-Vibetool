<?php

namespace App\Sambungan;

use App\Akuntansi\GalatAkuntansi;
use App\Models\Pemberitahuan;
use App\Models\Sambungan;
use App\Sambungan\Bank\Penarik;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Menjalankan satu sambungan dan mencatat hasilnya, dari tombol, jadwal, atau pemberitahuan layanan luar. */
final class Pelaksana
{
    public static function sinkron(Sambungan $s): string
    {
        if (! $s->aktif) {
            throw new GalatAkuntansi('Sambungan ini belum aktif.');
        }
        // Dua pengambilan bersamaan hanya membuang jatah permintaan.
        $kunci = Cache::lock("sambungan:{$s->id}", 300);
        if (! $kunci->get()) {
            throw new GalatAkuntansi('Sambungan ini sedang mengambil data. Tunggu sebentar.');
        }
        $mulai = now();
        try {
            $pesan = match ($s->golongan) {
                'bank' => self::bank($s),
                'toko' => self::toko($s),
            };
            $s->update(['terakhir_pada' => $mulai, 'dicoba_pada' => $mulai, 'galat' => null]);

            return $pesan;
        } catch (Throwable $e) {
            $aman = $e instanceof GalatAkuntansi;
            $aman || report($e);
            $isi = mb_substr($aman ? $e->getMessage() : 'Pengambilan data gagal. Rinciannya ada di catatan server.', 0, 500);
            // Kabari sekali saat mulai gagal, bukan di setiap percobaan.
            if ($s->galat === null) {
                Pemberitahuan::create(['jenis' => 'galat', 'judul' => "Sambungan {$s->nama} gagal", 'isi' => $isi, 'tautan' => "/sambungan/{$s->id}", 'izin' => 'pengaturan.lihat']);
            }
            $s->update(['dicoba_pada' => $mulai, 'galat' => $isi]);
            throw $aman ? $e : new GalatAkuntansi($isi);
        } finally {
            $kunci->release();
        }
    }

    private static function bank(Sambungan $s): string
    {
        [$baru, $ganda, $otomatis] = Penarik::jalankan($s);

        return "{$baru} mutasi baru, {$ganda} sudah ada, {$otomatis} langsung dicatat.";
    }

    private static function toko(Sambungan $s): string
    {
        return self::ringkas(Toko\Penarik::jalankan($s));
    }

    /** @param array<string,int> $n hasil MesinToko::masukkan */
    public static function ringkas(array $n): string
    {
        $h = [($n['baru'] ?? 0).' pesanan baru', ($n['ubah'] ?? 0).' berubah'];
        foreach (['dicatat' => 'jadi faktur', 'cair' => 'pencairan dicatat', 'batal' => 'dibatalkan', 'tertahan' => 'tertahan dan perlu dilihat', 'asing' => 'belum ada pesanannya di sini'] as $k => $l) {
            if ($n[$k] ?? 0) {
                $h[] = "{$n[$k]} {$l}";
            }
        }

        return implode(', ', $h).'.';
    }

    /** Menit antara dua pengambilan otomatis. */
    public static function jeda(Sambungan $s): int
    {
        return max(5, (int) ($s->meta['jeda'] ?? 60));
    }

    public static function waktunya(Sambungan $s): bool
    {
        return ! $s->dicoba_pada || $s->dicoba_pada->lte(now()->subMinutes(self::jeda($s))->addSeconds(30));
    }
}
