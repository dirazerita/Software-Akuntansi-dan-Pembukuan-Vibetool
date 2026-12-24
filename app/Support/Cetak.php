<?php

namespace App\Support;

use App\Models\Akun;
use App\Models\Dokumen;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

final class Cetak
{
    /** Rekening yang ditampilkan di faktur: akun kas dan bank yang diisi nomor rekeningnya. */
    public static function rekening()
    {
        return Akun::kas()->where('aktif', true)->whereNotNull('nomor_rekening')->where('nomor_rekening', '!=', '')->orderBy('kode')->get();
    }

    /** Gambar dari penyimpanan pribadi sebagai data URI, karena PDF dibuat di server. */
    public static function gambar(?string $f): ?string
    {
        return $f && Storage::exists($f) ? 'data:'.Storage::mimeType($f).';base64,'.base64_encode(Storage::get($f)) : null;
    }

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
