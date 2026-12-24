<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Models\Dokumen;
use App\Models\Integrasi;
use App\Models\Kontak;
use App\Models\Pemberitahuan;
use App\Support\Cetak;
use App\Support\Gerbang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Halaman yang dibuka pelanggan lewat tautan, tanpa masuk. */
class PublikController extends Dasar
{
    private function dok(string $token): Dokumen
    {
        abort_unless(strlen($token) === 40, 404);
        $d = Konteks::tanpaBatas(fn () => Dokumen::with('perusahaan')->where('token', $token)->whereNotIn('status', ['draf', 'menunggu', 'ditolak', 'batal'])->first()) ?? abort(404);
        abort_unless(in_array($d->jenis, ['faktur_jual', 'penawaran', 'pesanan_jual', 'surat_jalan', 'retur_jual'], true), 404);
        Konteks::pakai($d->perusahaan);

        return $d->load('baris.pajakRef', 'kontak');
    }

    public function faktur(string $token)
    {
        $d = $this->dok($token);
        if (! $d->dilihat_pada && ! auth()->check()) {
            $d->forceFill(['dilihat_pada' => now()])->saveQuietly();
            Pemberitahuan::create(['jenis' => 'dilihat', 'judul' => "{$d->nomor} sudah dibuka pelanggan", 'isi' => $d->namaKontak(), 'tautan' => "/dokumen/{$d->id}"]);
        }

        return response()->view('publik.faktur', ['d' => $d, 'u' => $d->perusahaan, 'daring' => Gerbang::aktif() && $d->jenis === 'faktur_jual' && $d->mata_uang === 'IDR' && in_array($d->status, Dokumen::TERBUKA, true), 'bank' => Cetak::rekening()])->header('X-Robots-Tag', 'noindex');
    }

    public function pdf(string $token)
    {
        return Cetak::dokumen($this->dok($token));
    }

    public function bayar(string $token)
    {
        return redirect()->away(Gerbang::buat($this->dok($token)));
    }

    /** Pelanggan menyetujui atau menolak penawaran. */
    public function jawab(Request $r, string $token)
    {
        $d = $this->dok($token);
        $r->validate(['jawab' => 'required|in:setuju,tolak', 'nama' => 'required|string|max:120']);
        if ($d->jenis !== 'penawaran' || ($d->meta['jawaban'] ?? null) || $d->status !== 'terbuka') {
            throw new GalatAkuntansi('Penawaran ini sudah dijawab.');
        }
        if ($d->jatuh_tempo?->lt(today())) {
            throw new GalatAkuntansi('Masa berlaku penawaran ini sudah lewat. Hubungi penjual.');
        }
        $d->update(['meta' => ($d->meta ?? []) + ['jawaban' => $r->jawab, 'dijawab_oleh' => $r->nama, 'dijawab_pada' => now()->toDateTimeString()]]);
        Pemberitahuan::create(['jenis' => 'jawaban', 'judul' => "{$d->nomor} ".($r->jawab === 'setuju' ? 'disetujui' : 'ditolak')." oleh {$r->nama}", 'isi' => $d->namaKontak(), 'tautan' => "/dokumen/{$d->id}"]);

        return back()->with('pesan', 'Jawaban Anda sudah diterima. Terima kasih.');
    }

    public function gambar(string $token, string $jenis)
    {
        $u = $this->dok($token)->perusahaan;
        $f = $jenis === 'qris' ? $u->setelan('faktur.qris') : $u->logo;
        abort_unless($f && Storage::exists($f), 404);

        return Storage::response($f);
    }

    public function portal(string $token)
    {
        abort_unless(strlen($token) === 40, 404);
        $k = Konteks::tanpaBatas(fn () => Kontak::with('perusahaan')->where('token', $token)->where('aktif', true)->first()) ?? abort(404);
        Konteks::pakai($k->perusahaan);

        return response()->view('publik.portal', ['k' => $k, 'u' => $k->perusahaan, 'piutang' => $k->sisa('jual'), 'data' => Dokumen::where('kontak_id', $k->id)->whereIn('jenis', ['faktur_jual', 'penawaran', 'retur_jual'])->whereIn('status', Dokumen::SAH)->latest('tanggal')->limit(100)->get()])->header('X-Robots-Tag', 'noindex');
    }

    public function terimaBayar(Request $r, string $penyedia)
    {
        $s = Gerbang::terima($penyedia, $r);

        return response()->json(['ok' => $s === 200], $s);
    }
}
