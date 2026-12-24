<?php

namespace App\Support;

use App\Models\Dokumen;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

final class Cetak
{
    public static function dokumen(Dokumen $d, string $ukuran = 'a4', bool $unduh = false)
    {
        $d->load('baris.produk', 'baris.pajakRef', 'baris.potongRef', 'kontak', 'perusahaan', 'gudang', 'sales');
        $nama = str_replace(['/', '\\', ' '], '-', $d->nomor).'.pdf';
        if (in_array($ukuran, ['58', '80'], true)) {
            $tinggi = 220 + $d->baris->count() * 34;
            $pdf = Pdf::loadView('cetak.struk', ['d' => $d, 'lebar' => (int) $ukuran])->setPaper([0, 0, $ukuran === '58' ? 164 : 227, $tinggi]);
        } else {
            $pdf = Pdf::loadView('cetak.dokumen', ['semua' => [$d]])->setPaper($ukuran === 'a5' ? 'a5' : 'a4', $ukuran === 'a5' ? 'landscape' : 'portrait');
        }

        return $unduh ? $pdf->download($nama) : $pdf->stream($nama);
    }

    public static function isi(Dokumen $d): string
    {
        $d->load('baris.produk', 'baris.pajakRef', 'baris.potongRef', 'kontak', 'perusahaan');

        return Pdf::loadView('cetak.dokumen', ['semua' => [$d]])->output();
    }

    public static function banyak(Collection $dok)
    {
        $dok->load('baris.produk', 'baris.pajakRef', 'baris.potongRef', 'kontak', 'perusahaan');

        return Pdf::loadView('cetak.dokumen', ['semua' => $dok])->stream('dokumen.pdf');
    }
}
