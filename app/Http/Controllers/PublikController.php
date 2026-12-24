<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\Peta;
use App\Akuntansi\Uang;
use App\Models\Dokumen;
use App\Models\Kontak;
use App\Models\Lampiran;
use App\Models\Pemberitahuan;
use App\Support\Bahasa;
use App\Support\Cetak;
use App\Support\Gerbang;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Halaman yang dibuka pelanggan dan pemasok lewat tautan, tanpa masuk. */
class PublikController extends Dasar
{
    private const UNTUK_PELANGGAN = ['faktur_jual', 'penawaran', 'pesanan_jual', 'surat_jalan', 'retur_jual'];

    private const UNTUK_PEMASOK = ['permintaan_harga', 'pesanan_beli'];

    private function dok(string $token): Dokumen
    {
        abort_unless(strlen($token) === 40, 404);
        $d = Konteks::tanpaBatas(fn () => Dokumen::with('perusahaan')->where('token', $token)->whereNotIn('status', ['draf', 'menunggu', 'ditolak', 'batal'])->first()) ?? abort(404);
        abort_unless(in_array($d->jenis, [...self::UNTUK_PELANGGAN, ...self::UNTUK_PEMASOK], true), 404);
        Konteks::pakai($d->perusahaan);
        self::bahasa($d->kontak);

        return $d->load('baris.pajakRef', 'kontak');
    }

    public function faktur(string $token)
    {
        $d = $this->dok($token);
        if (! $d->dilihat_pada && ! auth()->check()) {
            $d->forceFill(['dilihat_pada' => now()])->saveQuietly();
            Pemberitahuan::create(['jenis' => 'dilihat', 'judul' => "{$d->nomor} sudah dibuka ".($d->info('sisi') === 'jual' ? 'pelanggan' : 'pemasok'), 'isi' => $d->namaKontak(), 'tautan' => "/dokumen/{$d->id}"]);
        }

        if (in_array($d->jenis, self::UNTUK_PEMASOK, true)) {
            return response()->view('publik.pemasok', ['d' => $d, 'u' => $d->perusahaan])->header('X-Robots-Tag', 'noindex');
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

    /** Pemasok mengisi harga untuk permintaan harga, atau menjawab pesanan pembelian. */
    public function jawabPemasok(Request $r, string $token)
    {
        $d = $this->dok($token);
        abort_unless(in_array($d->jenis, self::UNTUK_PEMASOK, true), 404);
        if ($d->status !== 'terbuka') {
            throw new GalatAkuntansi('Dokumen ini sudah ditutup oleh pembeli.');
        }
        $umum = ['nama' => 'required|string|max:120', 'catatan' => 'nullable|string|max:1000'];
        if ($d->jenis === 'permintaan_harga') {
            $v = $r->validate($umum + ['harga' => 'required|array', 'harga.*' => 'nullable|string|max:25', 'berlaku_sampai' => 'nullable|date|after_or_equal:today', 'kirim_pada' => 'nullable|date|after_or_equal:today'], ['berlaku_sampai.after_or_equal' => 'Masa berlaku harga tidak boleh di masa lalu.', 'kirim_pada.after_or_equal' => 'Tanggal kirim tidak boleh di masa lalu.']);
            $harga = [];
            foreach ($d->baris as $b) {
                $n = Uang::urai($v['harga'][$b->id] ?? '');
                if ($n < 0 || $n > 10 ** 14) {
                    throw new GalatAkuntansi('Harga tidak sah.');
                }
                $n && $harga[$b->id] = $n;
            }
            if (! $harga) {
                throw new GalatAkuntansi('Isi harga paling sedikit untuk satu barang.');
            }
            $d->update(['meta' => array_merge($d->meta ?? [], ['tawaran' => ['harga' => $harga, 'nama' => $v['nama'], 'catatan' => $v['catatan'] ?? null, 'berlaku_sampai' => $v['berlaku_sampai'] ?? null, 'kirim_pada' => $v['kirim_pada'] ?? null, 'pada' => now()->toDateTimeString()]])]);
            Pemberitahuan::create(['jenis' => 'jawaban', 'judul' => "Harga untuk {$d->nomor} sudah diisi", 'isi' => $d->namaKontak(), 'tautan' => "/dokumen/{$d->id}"]);

            return back()->with('pesan', 'Harga Anda sudah dikirim. Selama permintaan ini terbuka, Anda masih bisa mengubahnya.');
        }
        $v = $r->validate($umum + ['jawab' => 'required|in:setuju,tolak', 'kirim_pada' => 'nullable|date|after_or_equal:today'], ['kirim_pada.after_or_equal' => 'Tanggal kirim tidak boleh di masa lalu.']);
        if ($d->meta['jawaban'] ?? null) {
            throw new GalatAkuntansi('Pesanan ini sudah dijawab. Hubungi pembeli bila ada perubahan.');
        }
        $d->update(['meta' => array_merge($d->meta ?? [], ['jawaban' => $v['jawab'], 'dijawab_oleh' => $v['nama'], 'dijawab_pada' => now()->toDateTimeString(), 'kirim_pada' => $v['kirim_pada'] ?? null, 'catatan_pemasok' => $v['catatan'] ?? null])]);
        Pemberitahuan::create(['jenis' => 'jawaban', 'judul' => "{$d->nomor} ".($v['jawab'] === 'setuju' ? 'disanggupi' : 'ditolak')." oleh {$d->namaKontak()}", 'isi' => $v['catatan'] ?? null, 'tautan' => "/dokumen/{$d->id}"]);

        return back()->with('pesan', 'Jawaban Anda sudah diterima. Terima kasih.');
    }

    public function gambar(string $token, string $jenis)
    {
        $u = $this->dok($token)->perusahaan;
        $f = $jenis === 'qris' ? $u->setelan('faktur.qris') : $u->logo;
        abort_unless($f && Storage::exists($f), 404);

        return Storage::response($f);
    }

    private function pemilikPortal(string $token): Kontak
    {
        abort_unless(strlen($token) === 40, 404);
        $k = Konteks::tanpaBatas(fn () => Kontak::with('perusahaan')->where('token', $token)->where('aktif', true)->first()) ?? abort(404);
        Konteks::pakai($k->perusahaan);
        self::bahasa($k);

        return $k;
    }

    /** Halaman untuk kontak memakai bahasa yang dipilihnya sendiri, atau yang diatur di data kontaknya. */
    private static function bahasa(?Kontak $k): void
    {
        request()->cookie('bahasa') || Bahasa::pakai($k?->bahasa);
    }

    public function portal(string $token)
    {
        $k = $this->pemilikPortal($token);
        $ambil = fn (array $jenis, array $status = Dokumen::SAH) => Dokumen::where('kontak_id', $k->id)->whereIn('jenis', $jenis)->whereIn('status', $status)->latest('tanggal')->latest('id')->limit(100)->get();

        $milik = fn () => Dokumen::where('kontak_id', $k->id)->whereIn('jenis', ['faktur_beli', 'retur_beli']);
        // Yang belum disetujui hanya tampil bila pemasok sendiri yang mengirimnya; draf buatan staf urusan dalam.
        $tagihan = $k->pemasok ? $milik()->where(fn ($q) => $q->whereIn('status', Dokumen::SAH)->orWhere(fn ($x) => $x->whereIn('status', ['draf', 'menunggu', 'ditolak'])->where('meta', 'like', '%"dari_portal":true%')))->latest('tanggal')->latest('id')->limit(100)->get() : collect();

        return response()->view('publik.portal', [
            'k' => $k, 'u' => $k->perusahaan, 'piutang' => $k->sisa('jual'), 'data' => $k->pelanggan || ! $k->pemasok ? $ambil(['faktur_jual', 'penawaran', 'retur_jual']) : collect(),
            'utang' => $k->pemasok ? (int) $milik()->whereIn('status', Dokumen::TERBUKA)->sum(DB::raw("CASE WHEN jenis = 'faktur_beli' THEN total_dasar - terbayar_dasar ELSE terbayar_dasar - total_dasar END")) : 0, 'pesanan' => $k->pemasok ? $ambil(self::UNTUK_PEMASOK) : collect(),
            // Biaya dan catatan internal tidak ikut tampil; hanya faktur atas nama pemasok ini.
            'tagihan' => $tagihan,
        ])->header('X-Robots-Tag', 'noindex');
    }

    /** Pemasok mengirim tagihannya sendiri. Masuk sebagai draf faktur pembelian sampai diperiksa. */
    public function kirimTagihan(Request $r, string $token)
    {
        $k = $this->pemilikPortal($token);
        abort_unless($k->pemasok, 404);
        $v = $r->validate([
            'nomor' => 'required|string|max:100', 'tanggal' => 'required|date|before_or_equal:today', 'jatuh_tempo' => 'nullable|date|after_or_equal:tanggal', 'jumlah' => 'required|string|max:25', 'pesanan_id' => 'nullable|integer', 'berkas' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png,webp',
        ], ['berkas.mimes' => 'Tagihan berupa PDF atau foto.', 'berkas.max' => 'Ukuran berkas paling besar 10 MB.', 'tanggal.before_or_equal' => 'Tanggalnya belum terjadi.', 'jatuh_tempo.after_or_equal' => 'Jatuh tempo tidak boleh sebelum tanggal tagihan.']);
        $jumlah = Uang::urai($v['jumlah']);
        if ($jumlah <= 0) {
            throw new GalatAkuntansi('Isi jumlah tagihannya.');
        }
        if (Dokumen::where('kontak_id', $k->id)->where('jenis', 'faktur_beli')->where('referensi', $v['nomor'])->where('status', '!=', 'batal')->exists()) {
            throw new GalatAkuntansi("Tagihan {$v['nomor']} sudah pernah dikirim.");
        }
        if (Dokumen::where('kontak_id', $k->id)->where('jenis', 'faktur_beli')->where('status', 'draf')->count() >= 30) {
            throw new GalatAkuntansi('Masih banyak tagihan yang menunggu diperiksa. Coba lagi setelah sebagian selesai.');
        }
        $po = ($v['pesanan_id'] ?? null) ? Dokumen::where('kontak_id', $k->id)->where('jenis', 'pesanan_beli')->whereIn('status', Dokumen::TERBUKA)->find($v['pesanan_id']) : null;
        $isi = $po ? MesinDokumen::salinUntuk($po, 'faktur_beli') : [];
        if (! ($isi['baris'] ?? null)) {
            $isi = ['jenis' => 'faktur_beli', 'kontak_id' => $k->id, 'baris' => [['akun_id' => Peta::id('beban_lain_lain'), 'deskripsi' => 'Tagihan '.$v['nomor'], 'qty' => 10000, 'harga' => $jumlah]]];
        }
        $d = MesinDokumen::simpan(['tanggal' => $v['tanggal'], 'jatuh_tempo' => $v['jatuh_tempo'] ?? Carbon::parse($v['tanggal'])->addDays($k->termin_hari)->toDateString(), 'referensi' => $v['nomor'], 'catatan' => 'Dikirim pemasok lewat portal, sebesar '.Uang::rp($jumlah).'.', 'meta' => ['dari_portal' => true, 'jumlah_pemasok' => $jumlah]] + $isi, false);
        $f = $r->file('berkas');
        Lampiran::create(['sumber_type' => 'Dokumen', 'sumber_id' => $d->id, 'nama' => mb_substr($f->getClientOriginalName(), 0, 200), 'berkas' => $f->store('lampiran/'.Konteks::id()), 'mime' => $f->getMimeType(), 'ukuran' => $f->getSize()]);
        Pemberitahuan::create(['jenis' => 'jawaban', 'judul' => "Tagihan {$v['nomor']} dari {$k->nama}", 'isi' => 'Perlu diperiksa, '.Uang::rp($jumlah), 'tautan' => "/dokumen/{$d->id}"]);

        return back()->with('pesan', 'Tagihan diterima dan akan diperiksa.');
    }

    public function terimaBayar(Request $r, string $penyedia)
    {
        $s = Gerbang::terima($penyedia, $r);

        return response()->json(['ok' => $s === 200], $s);
    }
}
