<?php

namespace App\Support;

use App\Akuntansi\GalatAkuntansi;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/** Membaca CSV dan Excel yang diunggah menjadi baris-baris sederhana. */
final class Lembar
{
    /** @return array<int,array<int,mixed>> */
    public static function baca(string $jalur, string $akhiran, int $maks = 20000): array
    {
        $akhiran = strtolower($akhiran);
        if (in_array($akhiran, ['csv', 'txt'], true)) {
            $isi = file_get_contents($jalur);
            $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi);
            if (! mb_check_encoding($isi, 'UTF-8')) {
                $isi = mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');
            }
            $awal = implode("\n", array_slice(preg_split('/\R/', $isi), 0, 15));
            $pisah = collect([';' => substr_count($awal, ';'), ',' => substr_count($awal, ','), "\t" => substr_count($awal, "\t")])->sortDesc()->keys()->first();
            $f = fopen('php://temp', 'r+');
            fwrite($f, $isi);
            rewind($f);
            $hasil = [];
            while (($b = fgetcsv($f, null, $pisah, '"', '')) !== false && count($hasil) < $maks) {
                $hasil[] = array_map(fn ($x) => is_string($x) ? trim($x) : $x, $b);
            }

            return $hasil;
        }

        return self::buka($jalur, $akhiran, $maks, false)[0];
    }

    /** Semua lembar di berkas Excel; CSV dianggap satu lembar. @return array<int,array<int,array<int,mixed>>> */
    public static function semua(string $jalur, string $akhiran, int $maks = 20000): array
    {
        return in_array(strtolower($akhiran), ['csv', 'txt'], true) ? [self::baca($jalur, $akhiran, $maks)] : self::buka($jalur, strtolower($akhiran), $maks, true);
    }

    private static function buka(string $jalur, string $akhiran, int $maks, bool $semua): array
    {
        try {
            $p = IOFactory::createReader(ucfirst($akhiran === 'xls' ? 'xls' : 'xlsx'));
            $p->setReadDataOnly(false);
            $buku = $p->load($jalur);
            $lembar = [];
            foreach ($semua ? $buku->getAllSheets() : [$buku->getActiveSheet()] as $s) {
                $hasil = [];
                foreach ($s->getRowIterator(1, max(1, min($s->getHighestDataRow(), $maks))) as $b) {
                    $x = [];
                    $it = $b->getCellIterator('A', $s->getHighestDataColumn());
                    $it->setIterateOnlyExistingCells(false);
                    foreach ($it as $c) {
                        $v = $c->getCalculatedValue();
                        $x[] = is_numeric($v) && Date::isDateTime($c) ? Date::excelToDateTimeObject($v)->format('Y-m-d') : (is_string($v) ? trim($v) : $v);
                    }
                    $hasil[] = $x;
                }
                $lembar[] = $hasil;
            }

            return $lembar;
        } catch (Throwable $e) {
            throw new GalatAkuntansi('Berkas Excel tidak bisa dibaca. Simpan ulang sebagai .xlsx atau CSV.');
        }
    }

    /** Tanggal gaya Indonesia: 24/12/2026, 24-12-26, 24 Des 2026, 2026-12-24. */
    public static function tanggal(mixed $v, ?int $tahun = null): ?string
    {
        $s = trim((string) $v);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
        }
        if (preg_match('#^\'?(\d{1,2})[/\-. ](\d{1,2})(?:[/\-. ](\d{2,4}))?#', $s, $m)) {
            $y = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : ($tahun ?? (int) date('Y'));
            $y += $y < 100 ? 2000 : 0;

            return checkdate((int) $m[2], (int) $m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]) : null;
        }
        if (preg_match('/^(\d{1,2})[\s\-]([A-Za-z]{3})[a-z]*[\s\-](\d{2,4})/', $s, $m)) {
            $b = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'aug' => 8, 'ags' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12][strtolower($m[2])] ?? 0;
            $y = (int) $m[3] + ((int) $m[3] < 100 ? 2000 : 0);

            return $b && checkdate($b, (int) $m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $b, $m[1]) : null;
        }

        return null;
    }
}
