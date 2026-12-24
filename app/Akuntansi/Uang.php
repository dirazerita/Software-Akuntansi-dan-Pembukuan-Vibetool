<?php

namespace App\Akuntansi;

use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Semua hitungan memakai bilangan bulat: uang dalam sen, qty/persen/kurs x 10.000. */
final class Uang
{
    public const SKALA = 10000;

    /** a x b / c, dibulatkan setengah menjauhi nol, aman dari luapan 64-bit. */
    public static function kaliBagi(int $a, int $b, int $c): int
    {
        if ($c === 0) {
            throw new InvalidArgumentException('Pembagi nol.');
        }
        $p = $a * $b;
        if (is_int($p)) {
            $q = intdiv($p, $c);
            $r = abs($p % $c);
            if ($r >= abs($c) - $r) {
                $q += (($p < 0) === ($c < 0)) ? 1 : -1;
            }

            return $q;
        }

        return BigInteger::of($a)->multipliedBy($b)->dividedBy($c, RoundingMode::HalfUp)->toInt();
    }

    public static function kaliQty(int $harga, int $qty): int
    {
        return self::kaliBagi($harga, $qty, self::SKALA);
    }

    /** persen berskala 10.000: 11% = 110000 */
    public static function persen(int $nilai, int $persen): int
    {
        return self::kaliBagi($nilai, $persen, 100 * self::SKALA);
    }

    public static function keDasar(int $nilai, int $kurs): int
    {
        return self::kaliBagi($nilai, $kurs, self::SKALA);
    }

    /** Baca angka dari teks Indonesia ("1.250.000,50"), teks polos ("1250000.5"), atau bilangan. */
    public static function urai(mixed $nilai, int $skala = 100): int
    {
        if ($nilai === null || $nilai === '') {
            return 0;
        }
        if (is_int($nilai)) {
            return $nilai * $skala;
        }
        if (is_float($nilai)) {
            $nilai = number_format($nilai, 6, '.', '');
        } else {
            $s = trim(str_replace(['Rp', 'rp', 'RP', ' ', "\u{00A0}"], '', (string) $nilai));
            $negatif = str_starts_with($s, '-') || (str_starts_with($s, '(') && str_ends_with($s, ')'));
            $s = trim($s, '-()+');
            if (str_contains($s, ',') && str_contains($s, '.')) {
                $s = strrpos($s, ',') > strrpos($s, '.')
                    ? str_replace(['.', ','], ['', '.'], $s)
                    : str_replace(',', '', $s);
            } elseif (str_contains($s, ',')) {
                $s = substr_count($s, ',') > 1 ? str_replace(',', '', $s) : str_replace(',', '.', $s);
            } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
                $s = str_replace('.', '', $s);
            }
            if (! preg_match('/^\d*(\.\d*)?$/', $s) || $s === '' || $s === '.') {
                throw new GalatAkuntansi("Angka tidak dikenal: {$nilai}");
            }
            $nilai = ($negatif ? '-' : '').$s;
        }
        $negatif = str_starts_with($nilai, '-');
        [$bulat, $pecahan] = array_pad(explode('.', ltrim($nilai, '-'), 2), 2, '');
        $digit = strlen((string) $skala) - 1;
        $pecahan = str_pad($pecahan, $digit + 1, '0');
        if (strlen(ltrim($bulat, '0')) > 15) {
            throw new GalatAkuntansi('Angka terlalu besar.');
        }
        $hasil = (int) $bulat * $skala + (int) substr($pecahan, 0, $digit);
        if ((int) $pecahan[$digit] >= 5) {
            $hasil++;
        }

        return $negatif ? -$hasil : $hasil;
    }

    public static function uraiQty(mixed $n): int
    {
        return self::urai($n, self::SKALA);
    }

    /** 125050 -> "1.250,50"; desimal hanya tampil bila ada, kecuali diminta. */
    public static function tulis(?int $sen, bool $desimal = false): string
    {
        $sen ??= 0;
        $a = abs($sen);
        $s = number_format(intdiv($a, 100), 0, ',', '.');
        if ($desimal || $a % 100) {
            $s .= ','.str_pad((string) ($a % 100), 2, '0', STR_PAD_LEFT);
        }

        return ($sen < 0 ? '-' : '').$s;
    }

    public static function rp(?int $sen, string $mataUang = 'IDR'): string
    {
        $lambang = $mataUang === 'IDR' ? 'Rp' : $mataUang.' ';

        return (($sen ?? 0) < 0 ? '-' : '').$lambang.self::tulis(abs($sen ?? 0));
    }

    /** Untuk laporan: negatif dalam kurung. */
    public static function laporan(?int $sen): string
    {
        return ($sen ?? 0) < 0 ? '('.self::tulis(abs($sen)).')' : self::tulis($sen);
    }

    public static function tulisQty(?int $q): string
    {
        $q ??= 0;
        $a = abs($q);
        $s = number_format(intdiv($a, self::SKALA), 0, ',', '.');
        $f = rtrim(str_pad((string) ($a % self::SKALA), 4, '0', STR_PAD_LEFT), '0');

        return ($q < 0 ? '-' : '').$s.($f !== '' ? ','.$f : '');
    }

    public static function polos(?int $sen): string
    {
        $sen ??= 0;

        return ($sen < 0 ? '-' : '').intdiv(abs($sen), 100).'.'.str_pad((string) (abs($sen) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Bagi nilai menurut bobot; jumlah hasil selalu tepat sama dengan nilai awal. */
    public static function alokasi(int $nilai, array $bobot): array
    {
        $total = array_sum($bobot);
        $hasil = [];
        $sisaNilai = $nilai;
        $sisaBobot = $total;
        foreach ($bobot as $k => $b) {
            if ($sisaBobot == 0) {
                $hasil[$k] = 0;

                continue;
            }
            $hasil[$k] = self::kaliBagi($sisaNilai, $b, $sisaBobot);
            $sisaNilai -= $hasil[$k];
            $sisaBobot -= $b;
        }
        if ($total == 0 && $nilai !== 0 && $hasil) {
            $hasil[array_key_first($hasil)] = $nilai;
        }

        return $hasil;
    }

    public static function terbilang(int $sen): string
    {
        if (\App\Support\Bahasa::kini() === 'en') {
            return ($sen < 0 ? 'minus ' : '').self::terbilangInggris(intdiv(abs($sen), 100)).(($p = abs($sen) % 100) ? ' point '.self::terbilangInggris($p) : '').' rupiah';
        }
        $n = intdiv(abs($sen), 100);
        $teks = $n === 0 ? 'nol' : trim(self::eja($n));
        $pecahan = abs($sen) % 100;
        if ($pecahan) {
            $teks .= ' koma '.trim(self::eja($pecahan));
        }

        return preg_replace('/\s+/', ' ', ($sen < 0 ? 'minus ' : '').$teks.' rupiah');
    }

    private static function eja(int $n): string
    {
        $k = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        return match (true) {
            $n < 12 => ' '.$k[$n],
            $n < 20 => self::eja($n - 10).' belas',
            $n < 100 => self::eja(intdiv($n, 10)).' puluh'.self::eja($n % 10),
            $n < 200 => ' seratus'.self::eja($n - 100),
            $n < 1000 => self::eja(intdiv($n, 100)).' ratus'.self::eja($n % 100),
            $n < 2000 => ' seribu'.self::eja($n - 1000),
            $n < 1_000_000 => self::eja(intdiv($n, 1000)).' ribu'.self::eja($n % 1000),
            $n < 1_000_000_000 => self::eja(intdiv($n, 1_000_000)).' juta'.self::eja($n % 1_000_000),
            $n < 1_000_000_000_000 => self::eja(intdiv($n, 1_000_000_000)).' miliar'.self::eja($n % 1_000_000_000),
            default => self::eja(intdiv($n, 1_000_000_000_000)).' triliun'.self::eja($n % 1_000_000_000_000),
        };
    }

    private static function terbilangInggris(int $n): string
    {
        $satu = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $puluh = [2 => 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
        foreach ([1000000000000 => 'trillion', 1000000000 => 'billion', 1000000 => 'million', 1000 => 'thousand', 100 => 'hundred'] as $b => $l) {
            if ($n >= $b) {
                return self::terbilangInggris(intdiv($n, $b)).' '.$l.($n % $b ? ' '.self::terbilangInggris($n % $b) : '');
            }
        }

        return $n < 20 ? $satu[$n] : $puluh[intdiv($n, 10)].($n % 10 ? '-'.$satu[$n % 10] : '');
    }
}
