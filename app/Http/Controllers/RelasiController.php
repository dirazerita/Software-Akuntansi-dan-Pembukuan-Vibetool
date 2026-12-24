<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\MesinPembayaran;
use App\Akuntansi\Uang;
use App\Laporan\Laporan;
use App\Models\Aktivitas;
use App\Models\CatatanWaktu;
use App\Models\Dokumen;
use App\Models\Kontak;
use App\Models\Lampiran;
use App\Models\Pembayaran;
use App\Models\Peluang;
use App\Models\Proyek;
use App\Support\Penerima;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Kontak, peluang penjualan, dan proyek. */
class RelasiController extends Dasar
{
    public function kontak(int $id)
    {
        $k = Kontak::with('levelHarga', 'salesRef', 'aktivitas.user')->findOrFail($id);

        return view('kontak.lihat', ['k' => $k, 'dokumen' => Dokumen::where('kontak_id', $id)->latest('tanggal')->latest('id')->limit(30)->get(), 'bayar' => Pembayaran::where('kontak_id', $id)->where('metode', '!=', 'nota')->latest('tanggal')->limit(10)->get(), 'piutang' => $k->sisa('jual'), 'utang' => $k->sisa('beli'),
            'uangMuka' => MesinPembayaran::saldoUangMuka($id, 'terima'), 'uangMukaBeli' => MesinPembayaran::saldoUangMuka($id, 'bayar'), 'wa' => Penerima::nomorWa($k->telepon), 'peluang' => Peluang::where('kontak_id', $id)->latest('id')->get(), 'lampiran' => Lampiran::where('sumber_type', 'Kontak')->where('sumber_id', $id)->get()]);
    }

    /** Buat atau cabut alamat portal pelanggan. */
    public function portal(Request $r, int $id)
    {
        $k = Kontak::findOrFail($id);
        $k->update(['token' => $r->boolean('cabut') ? null : Str::random(40)]);

        return back()->with('pesan', $r->boolean('cabut') ? 'Portal ditutup. Alamat lama tidak bisa dibuka lagi.' : 'Portal dibuat. Bagikan alamatnya hanya ke kontak ini.');
    }

    public function aktivitas(Request $r)
    {
        $r->validate(['kontak_id' => 'required|integer', 'jenis' => 'required|in:catatan,telepon,kunjungan,pesan,tugas', 'isi' => 'required|string|max:3000', 'tindak_lanjut' => 'nullable|date', 'peluang_id' => 'nullable|integer']);
        Kontak::findOrFail($r->kontak_id);
        $r->peluang_id && Peluang::findOrFail($r->peluang_id);
        Aktivitas::create($r->only('kontak_id', 'jenis', 'isi', 'tindak_lanjut', 'peluang_id') + ['user_id' => auth()->id(), 'selesai' => ! $r->tindak_lanjut]);

        return back()->with('pesan', 'Catatan disimpan.');
    }

    public function selesaiAktivitas(int $id)
    {
        Aktivitas::findOrFail($id)->update(['selesai' => true]);

        return back()->with('pesan', 'Ditandai selesai.');
    }

    public const TAHAP = ['baru' => 'Baru', 'dihubungi' => 'Dihubungi', 'penawaran' => 'Penawaran', 'negosiasi' => 'Negosiasi', 'menang' => 'Jadi', 'kalah' => 'Tidak jadi'];

    public function peluang()
    {
        return view('kontak.peluang', ['data' => Peluang::with('kontak')->latest('updated_at')->get()->groupBy('tahap'), 'kontak' => Kontak::orderBy('nama')->pluck('nama', 'id'), 'sales' => self::sales(), 'tindak' => Aktivitas::with('kontak')->where('selesai', false)->whereNotNull('tindak_lanjut')->orderBy('tindak_lanjut')->limit(30)->get()]);
    }

    public function simpanPeluang(Request $r, ?int $id = null)
    {
        $r->validate(['nama' => 'required|string|max:200', 'tahap' => 'required|in:'.implode(',', array_keys(self::TAHAP)), 'kontak_id' => 'nullable|integer', 'sales_id' => 'nullable|integer', 'perkiraan_tutup' => 'nullable|date', 'catatan' => 'nullable|string|max:3000']);
        $r->kontak_id && Kontak::findOrFail($r->kontak_id);
        $r->sales_id && Kontak::findOrFail($r->sales_id);
        $isi = array_map(fn ($x) => $x === '' ? null : $x, $r->only('nama', 'tahap', 'kontak_id', 'sales_id', 'perkiraan_tutup', 'catatan')) + ['nilai' => Uang::urai($r->nilai)];
        $id ? Peluang::findOrFail($id)->update($isi) : Peluang::create($isi);

        return back()->with('pesan', 'Peluang disimpan.');
    }

    public function tahap(Request $r, int $id)
    {
        abort_unless(isset(self::TAHAP[$r->tahap]), 422);
        Peluang::findOrFail($id)->update(['tahap' => $r->tahap]);

        return back()->with('pesan', 'Tahap diperbarui.');
    }

    public function proyek(int $id)
    {
        $p = Proyek::with('kontak')->findOrFail($id);
        $lap = collect(Laporan::buat('proyek')->baris)->first(fn ($b) => $b['url'] === "/proyek/{$id}")['sel'];

        return view('proyek.lihat', ['p' => $p, 'lap' => $lap, 'waktu' => CatatanWaktu::with('user')->where('proyek_id', $id)->latest('tanggal')->limit(100)->get(), 'belum' => (int) CatatanWaktu::where('proyek_id', $id)->where('dapat_ditagih', true)->whereNull('dokumen_id')->sum('menit'),
            'dokumen' => Dokumen::with('kontak')->where('proyek_id', $id)->latest('tanggal')->limit(40)->get(), 'lampiran' => Lampiran::where('sumber_type', 'Proyek')->where('sumber_id', $id)->get()]);
    }

    public function waktu(Request $r, int $id)
    {
        Proyek::findOrFail($id);
        $r->validate(['tanggal' => 'required|date', 'jam' => 'required', 'uraian' => 'nullable|string|max:500', 'pekerja' => 'nullable|string|max:120']);
        $m = (int) round(Uang::urai($r->jam, 10000) * 60 / 10000);
        if ($m <= 0) {
            throw new GalatAkuntansi('Isi lama kerjanya.');
        }
        CatatanWaktu::create(['proyek_id' => $id, 'user_id' => auth()->id(), 'menit' => $m, 'tarif' => Uang::urai($r->tarif), 'dapat_ditagih' => $r->boolean('dapat_ditagih')] + $r->only('tanggal', 'uraian', 'pekerja'));

        return back()->with('pesan', 'Jam kerja dicatat.');
    }

    public function hapusWaktu(int $id)
    {
        $w = CatatanWaktu::findOrFail($id);
        if ($w->dokumen_id) {
            throw new GalatAkuntansi('Jam kerja ini sudah ditagih.');
        }
        $w->delete();

        return back()->with('pesan', 'Dihapus.');
    }
}
