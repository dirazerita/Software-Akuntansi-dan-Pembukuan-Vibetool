<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Models\Dokumen;
use App\Models\Kontak;
use App\Models\Lampiran;
use App\Models\Proyek;
use App\Models\Aset;
use App\Models\Jurnal;
use App\Support\Asisten;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Lampiran, asisten, dan halaman panduan. */
class UmumController extends Dasar
{
    private const SUMBER = ['Dokumen' => Dokumen::class, 'Kontak' => Kontak::class, 'Proyek' => Proyek::class, 'Aset' => Aset::class, 'Jurnal' => Jurnal::class];

    private function izin(string $jenis, int $id, string $aksi): void
    {
        $m = (self::SUMBER[$jenis] ?? abort(404))::findOrFail($id);
        $modul = $m instanceof Dokumen ? Dokumen::modul($m->jenis) : ['Kontak' => 'kontak', 'Proyek' => 'proyek', 'Aset' => 'aset', 'Jurnal' => 'akuntansi'][$jenis];
        abort_unless(Konteks::boleh("{$modul}.{$aksi}"), 403);
    }

    public function lampirkan(Request $r, string $jenis, int $id)
    {
        $this->izin($jenis, $id, 'buat');
        $r->validate(['berkas' => 'required|array|max:10', 'berkas.*' => 'file|max:15360|mimes:jpg,jpeg,png,webp,pdf,xlsx,xls,csv,docx,doc,txt,xml,zip'], ['berkas.*.mimes' => 'Jenis berkas ini tidak didukung.', 'berkas.*.max' => 'Ukuran berkas paling besar 15 MB.']);
        foreach ($r->file('berkas') as $f) {
            Lampiran::create(['sumber_type' => $jenis, 'sumber_id' => $id, 'nama' => mb_substr($f->getClientOriginalName(), 0, 200), 'berkas' => $f->store('lampiran/'.Konteks::id()), 'mime' => $f->getMimeType(), 'ukuran' => $f->getSize(), 'user_id' => auth()->id()]);
        }

        return back()->with('pesan', 'Lampiran disimpan.');
    }

    public function lampiran(int $id)
    {
        $l = Lampiran::findOrFail($id);
        $this->izin($l->sumber_type, $l->sumber_id, 'lihat');
        abort_unless(Storage::exists($l->berkas), 404);
        // Hanya gambar dan PDF yang boleh tampil langsung di peramban.
        $tampil = in_array($l->mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true);

        return $tampil ? Storage::response($l->berkas, $l->nama, ['Content-Type' => $l->mime]) : Storage::download($l->berkas, $l->nama);
    }

    public function hapusLampiran(int $id)
    {
        $l = Lampiran::findOrFail($id);
        $this->izin($l->sumber_type, $l->sumber_id, 'buat');
        Storage::delete($l->berkas);
        $l->delete();

        return back()->with('pesan', 'Lampiran dihapus.');
    }

    public function asisten()
    {
        return view('asisten', ['aktif' => Asisten::aktif() !== null]);
    }

    public function tanya(Request $r)
    {
        $r->validate(['pesan' => 'required|array|min:1|max:30', 'pesan.*.dari' => 'required|in:saya,asisten', 'pesan.*.teks' => 'required|string|max:6000']);

        return ['teks' => Asisten::jawab($r->pesan)];
    }

    /** Foto struk menjadi formulir biaya yang masih harus diperiksa dan disimpan orangnya. */
    public function bacaStruk(Request $r)
    {
        abort_unless(Konteks::boleh('pembelian.buat'), 403);
        $r->validate(['struk' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:8192']);
        $h = Asisten::bacaStruk($r->file('struk'));
        $f = $r->file('struk')->store('lampiran/'.Konteks::id());
        if (! $h['baris']) {
            throw new GalatAkuntansi('Struk ini tidak terbaca. Coba foto yang lebih terang, atau isi sendiri.');
        }
        $d = \App\Akuntansi\MesinDokumen::simpan(['jenis' => 'biaya'] + $h, false);
        Lampiran::create(['sumber_type' => 'Dokumen', 'sumber_id' => $d->id, 'nama' => mb_substr($r->file('struk')->getClientOriginalName(), 0, 200), 'berkas' => $f, 'mime' => $r->file('struk')->getMimeType(), 'ukuran' => $r->file('struk')->getSize(), 'user_id' => auth()->id()]);

        return redirect("/dokumen/{$d->id}/ubah")->with('pesan', 'Struk dibaca menjadi draf. Periksa angkanya sebelum disimpan.');
    }

    public function panduan()
    {
        return view('panduan');
    }
}
