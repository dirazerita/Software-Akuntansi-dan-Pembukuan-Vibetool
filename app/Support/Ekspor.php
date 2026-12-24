<?php

namespace App\Support;

use App\Akuntansi\Konteks;
use App\Akuntansi\Uang;
use App\Laporan\Tabel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class Ekspor
{
    public static function sel(mixed $v, string $tipe): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        return match ($tipe) {
            'uang' => Uang::laporan((int) $v), 'qty' => Uang::tulisQty((int) $v), 'persen' => number_format($v / 10000, 1, ',', '.').'%', 'bulat' => number_format((int) $v, 0, ',', '.'),
            'tanggal' => ! self::tgl($v) ? (string) $v : \Illuminate\Support\Carbon::parse($v)->translatedFormat('j M Y'), default => (string) $v,
        };
    }

    /** Baris jumlah dan judul mengisi kolom tanggal dengan teks. */
    private static function tgl(mixed $v): bool
    {
        return $v instanceof \DateTimeInterface || preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v) === 1;
    }

    public static function kanan(string $tipe): bool
    {
        return in_array($tipe, ['uang', 'qty', 'persen', 'bulat'], true);
    }

    public static function excel(Tabel $t): string
    {
        $b = new Spreadsheet;
        $s = $b->getActiveSheet();
        $s->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', Bahasa::t($t->judul)), 0, 31));
        $s->setCellValueExplicit('A1', Konteks::perusahaan()->nama, DataType::TYPE_STRING);
        $s->setCellValueExplicit('A2', Bahasa::t($t->judul), DataType::TYPE_STRING);
        $s->setCellValueExplicit('A3', Bahasa::t($t->sub), DataType::TYPE_STRING);
        $s->getStyle('A1:A2')->getFont()->setBold(true)->setSize(13);
        $akhir = Coordinate::stringFromColumnIndex(count($t->kolom));
        foreach ($t->kolom as $i => [$label, $tipe]) {
            $k = Coordinate::stringFromColumnIndex($i + 1);
            $s->setCellValueExplicit("{$k}5", Bahasa::t($label), DataType::TYPE_STRING);
            $s->getColumnDimension($k)->setWidth($i === 0 ? 42 : (self::kanan($tipe) ? 18 : 24));
            if (self::kanan($tipe)) {
                $s->getStyle("{$k}5")->getAlignment()->setHorizontal('right');
            }
        }
        $s->getStyle("A5:{$akhir}5")->getFont()->setBold(true);
        $s->getStyle("A5:{$akhir}5")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM);
        $n = 6;
        foreach ($t->baris as $x) {
            foreach ($t->kolom as $i => [, $tipe]) {
                $v = $x['sel'][$i] ?? null;
                if ($v === null || $v === '') {
                    continue;
                }
                $c = Coordinate::stringFromColumnIndex($i + 1).$n;
                match ($tipe === 'tanggal' && ! self::tgl($v) ? 'teks' : $tipe) {
                    'uang' => $s->setCellValue($c, $v / 100)->getStyle($c)->getNumberFormat()->setFormatCode('#,##0.00;(#,##0.00);-'), 'qty' => $s->setCellValue($c, $v / 10000)->getStyle($c)->getNumberFormat()->setFormatCode('#,##0.####'),
                    'persen' => $s->setCellValue($c, $v / 1000000)->getStyle($c)->getNumberFormat()->setFormatCode('0.0%'), 'bulat' => $s->setCellValue($c, (int) $v),
                    'tanggal' => $s->setCellValue($c, Date::PHPToExcel(new \DateTime($v)))->getStyle($c)->getNumberFormat()->setFormatCode('dd/mm/yyyy'),
                    default => $s->setCellValueExplicit($c, Bahasa::t((string) $v), DataType::TYPE_STRING),
                };
            }
            if ($x['level']) {
                $s->getStyle("A{$n}")->getAlignment()->setIndent($x['level']);
            }
            if ($x['jenis'] !== 'rinci') {
                $s->getStyle("A{$n}:{$akhir}{$n}")->getFont()->setBold(true);
            }
            if ($x['jenis'] === 'total') {
                $s->getStyle("A{$n}:{$akhir}{$n}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
                $s->getStyle("A{$n}:{$akhir}{$n}")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);
            }
            $n++;
        }
        foreach ($t->catatan as $c) {
            $s->setCellValueExplicit('A'.++$n, Bahasa::t($c), DataType::TYPE_STRING);
        }
        $s->freezePane('B6');
        $f = tempnam(sys_get_temp_dir(), 'xls');
        (new Xlsx($b))->save($f);
        $isi = file_get_contents($f);
        unlink($f);

        return $isi;
    }

    public static function csv(Tabel $t): string
    {
        $f = fopen('php://temp', 'r+');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, Bahasa::daftar(array_column($t->kolom, 0)), ';', '"', '');
        foreach ($t->baris as $b) {
            $r = [];
            foreach ($t->kolom as $i => [, $tipe]) {
                $v = $b['sel'][$i] ?? null;
                $r[] = $v === null ? '' : match ($tipe) {
                    'uang' => str_replace('.', ',', Uang::polos((int) $v)), 'qty' => str_replace('.', ',', (string) ($v / 10000)), 'persen' => str_replace('.', ',', (string) ($v / 10000)),
                    // Cegah teks dijalankan sebagai rumus di Excel.
                    default => preg_match('/^[=+\-@\t]/', (string) $v) && ! is_numeric($v) ? "'".$v : (is_string($v) ? Bahasa::t($v) : $v),
                };
            }
            fputcsv($f, $r, ';', '"', '');
        }
        rewind($f);

        return stream_get_contents($f);
    }

    public static function pdf(Tabel $t): string
    {
        return Cetak::pdf('cetak.laporan', ['t' => $t, 'usaha' => Konteks::perusahaan()])->setPaper('a4', count($t->kolom) > 6 ? 'landscape' : 'portrait')->output();
    }
}
