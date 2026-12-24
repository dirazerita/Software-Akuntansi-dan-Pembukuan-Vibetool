<?php

namespace App\Akuntansi;

/**
 * Tarif pajak dan iuran yang berlaku menurut tanggal. Angka bawaan ada di resources/data/pajak.json
 * (sumbernya dicatat di docs/riset/pajak-dan-sak.md) dan bisa ditimpa di Pengaturan, Tarif pajak dan BPJS.
 */
final class Tarif
{
    private static ?array $data = null;

    public static function data(string $kunci, mixed $bawaan = null): mixed
    {
        self::$data ??= json_decode(file_get_contents(resource_path('data/pajak.json')), true);

        return data_get(self::$data, $kunci, $bawaan);
    }

    private static function timpa(string $kunci, string $tanggal): ?int
    {
        if (! Konteks::ada()) {
            return null;
        }
        $daftar = collect(Konteks::perusahaan()->setelan("tarif.{$kunci}", []))->filter(fn ($x) => ($x['mulai'] ?? '') <= $tanggal)->sortBy('mulai');

        return $daftar->isEmpty() ? null : (int) $daftar->last()['nilai'];
    }

    public static function ptkp(string $status, string $tanggal): int
    {
        $diri = self::timpa('ptkp_diri', $tanggal) ?? self::data('ptkp.diri');
        $tambahan = self::timpa('ptkp_tambahan', $tanggal) ?? self::data('ptkp.kawin');
        [$kawin, $anak] = array_pad(explode('/', $status), 2, 0);

        return ($diri + ($kawin === 'K' ? $tambahan : 0) + min(3, (int) $anak) * $tambahan) * 100;
    }

    /** Persen x 10.000 dari tabel TER bulanan. */
    public static function ter(string $statusPtkp, int $bruto): int
    {
        $kategori = self::data('ter.kategori')[$statusPtkp] ?? 'A';
        foreach (self::data("ter.{$kategori}") as [$batas, $persen]) {
            if ($batas === null || $bruto <= $batas * 100) {
                return (int) round($persen * 10000);
            }
        }

        return 0;
    }

    /** Pajak progresif Pasal 17; PKP dalam sen. */
    public static function pasal17(int $pkp): int
    {
        $pajak = 0;
        $bawah = 0;
        foreach (self::data('pasal17.lapisan') as [$batas, $persen]) {
            $atas = $batas === null ? PHP_INT_MAX : $batas * 100;
            if ($pkp <= $bawah) {
                break;
            }
            $pajak += Uang::persen(min($pkp, $atas) - $bawah, (int) round($persen * 10000));
            $bawah = $atas;
        }

        return $pajak;
    }

    public static function batasUpahJp(string $tanggal): int
    {
        if ($x = self::timpa('batas_jp', $tanggal)) {
            return $x * 100;
        }
        $hasil = 0;
        foreach (self::data('bpjs.ketenagakerjaan.jp.batas_upah') as $b) {
            if ($b['mulai'] <= substr($tanggal, 0, 7) || ! $hasil) {
                $hasil = $b['nilai'];
            }
        }

        return $hasil * 100;
    }

    public static function batasUpahKesehatan(string $tanggal): int
    {
        return (self::timpa('batas_kesehatan', $tanggal) ?? self::data('bpjs.kesehatan.batas_atas')) * 100;
    }
}
