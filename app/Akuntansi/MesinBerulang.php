<?php

namespace App\Akuntansi;

use App\Models\Berulang;
use App\Models\Pemberitahuan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Faktur, biaya, dan jurnal yang dibuat otomatis menurut jadwal. */
final class MesinBerulang
{
    public const FREKUENSI = ['harian' => 'Hari', 'mingguan' => 'Minggu', 'bulanan' => 'Bulan', 'tahunan' => 'Tahun'];

    public static function maju(Carbon $t, string $frekuensi, int $n): Carbon
    {
        $n = max(1, $n);

        return match ($frekuensi) {
            'harian' => $t->copy()->addDays($n), 'mingguan' => $t->copy()->addWeeks($n), 'tahunan' => $t->copy()->addYearsNoOverflow($n), default => $t->copy()->addMonthsNoOverflow($n),
        };
    }

    public static function jalankan(?string $sampai = null): int
    {
        $batas = Carbon::parse($sampai ?? today());
        $dibuat = 0;
        foreach (Berulang::where('aktif', true)->where('berikutnya', '<=', $batas->toDateString())->get() as $b) {
            for ($i = 0; $i < 60 && $b->aktif && $b->berikutnya->lte($batas); $i++) {
                try {
                    DB::transaction(function () use ($b) {
                        Konteks::kunci();
                        $tgl = $b->berikutnya->toDateString();
                        $isi = $b->isi;
                        if ($b->jenis === 'jurnal') {
                            MesinJurnal::tulis(['tanggal' => $tgl, 'jenis' => 'umum', 'keterangan' => $isi['keterangan'] ?? $b->nama, 'status' => $b->langsung_posting ? 'posting' : 'draf'], $isi['baris']);
                        } else {
                            unset($isi['nomor'], $isi['jatuh_tempo'], $isi['asal_id']);
                            foreach ($isi['baris'] as &$x) {
                                unset($x['asal_baris_id']);
                            }
                            MesinDokumen::simpan(['jenis' => $b->jenis, 'tanggal' => $tgl] + $isi, $b->langsung_posting);
                        }
                        $lanjut = self::maju($b->berikutnya, $b->frekuensi, $b->setiap);
                        $b->update(['berikutnya' => $lanjut, 'jumlah_dibuat' => $b->jumlah_dibuat + 1, 'aktif' => ! $b->sampai || $lanjut->lte($b->sampai)]);
                    });
                    $dibuat++;
                } catch (GalatAkuntansi $e) {
                    $kunci = "berulang:{$b->id}:{$b->berikutnya->toDateString()}";
                    if (! Pemberitahuan::where('kunci', $kunci)->exists()) {
                        Pemberitahuan::create(['jenis' => 'galat', 'judul' => "Transaksi berulang \"{$b->nama}\" gagal dibuat", 'isi' => $e->getMessage(), 'tautan' => '/berulang', 'kunci' => $kunci]);
                    }
                    break;
                }
            }
        }

        return $dibuat;
    }
}
