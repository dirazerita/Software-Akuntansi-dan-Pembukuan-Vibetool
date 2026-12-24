<?php

namespace App\Akuntansi;

use App\Models\Dokumen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Penomoran berurut per perusahaan. Pola: {AWALAN}/{TAHUN}/{BULAN}/{URUT:4} */
final class Nomor
{
    public const AWALAN = [
        'jurnal' => 'JU', 'terima' => 'BKM', 'bayar' => 'BKK', 'transfer' => 'TRF', 'penyesuaian' => 'ADJ', 'opname' => 'OPN', 'pindah' => 'PDH',
        'produksi' => 'PRD', 'bongkar' => 'BKR', 'nilai' => 'NLS', 'gaji' => 'PYR', 'kontak' => 'K', 'produk' => 'BRG', 'aset' => 'AT', 'sistem' => 'JS',
    ];

    public static function awalan(string $jenis): string
    {
        return Dokumen::JENIS[$jenis]['awalan'] ?? self::AWALAN[$jenis] ?? strtoupper(substr($jenis, 0, 3));
    }

    public static function pola(string $jenis): string
    {
        $bawaan = in_array($jenis, ['kontak', 'produk', 'aset'], true) ? '{AWALAN}-{URUT:5}' : '{AWALAN}/{TAHUN}/{BULAN}/{URUT:4}';

        return Konteks::perusahaan()->setelan("nomor.{$jenis}") ?: $bawaan;
    }

    public static function berikut(string $jenis, string|Carbon|null $tanggal = null): string
    {
        $t = Carbon::parse($tanggal ?? today());
        $pola = self::pola($jenis);
        $periode = str_contains($pola, '{BULAN}') ? $t->format('Y-m') : (preg_match('/\{(TAHUN|TH)\}/', $pola) ? $t->format('Y') : '-');

        return DB::transaction(function () use ($jenis, $periode, $pola, $t) {
            $kunci = ['perusahaan_id' => Konteks::id(), 'jenis' => $jenis, 'periode' => $periode];
            DB::table('nomor_urut')->insertOrIgnore($kunci + ['terakhir' => 0]);
            DB::table('nomor_urut')->where($kunci)->increment('terakhir');
            $urut = (int) DB::table('nomor_urut')->where($kunci)->value('terakhir');

            return self::bentuk($pola, self::awalan($jenis), $t, $urut);
        });
    }

    public static function contoh(string $jenis): string
    {
        return self::bentuk(self::pola($jenis), self::awalan($jenis), today(), 1);
    }

    private static function bentuk(string $pola, string $awalan, Carbon $t, int $urut): string
    {
        $romawi = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$t->month - 1];
        $s = strtr($pola, ['{AWALAN}' => $awalan, '{TAHUN}' => $t->format('Y'), '{TH}' => $t->format('y'), '{BULAN}' => $t->format('m'), '{ROMAWI}' => $romawi]);

        return preg_replace_callback('/\{URUT(?::(\d))?\}/', fn ($m) => str_pad((string) $urut, (int) ($m[1] ?? 1), '0', STR_PAD_LEFT), $s);
    }
}
