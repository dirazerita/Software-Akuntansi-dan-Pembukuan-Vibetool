<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\MesinAset;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\MesinKas;
use App\Akuntansi\Peta;
use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\Aset;
use App\Models\Kontak;
use App\Models\Lampiran;
use App\Models\Pinjaman;
use App\Models\PinjamanAngsuran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AsetController extends Dasar
{
    public function index(Request $r)
    {
        return view('aset.index', ['data' => Aset::when($r->q, fn ($q, $c) => $q->where(fn ($x) => $x->where('nama', 'like', "%{$c}%")->orWhere('kode', 'like', "%{$c}%")))->orderBy('status')->orderBy('kode')->paginate(50)->withQueryString(),
            'harga' => (int) Aset::where('status', 'aktif')->sum('harga'), 'akumulasi' => (int) Aset::where('status', 'aktif')->sum('akumulasi')]);
    }

    public function form()
    {
        return view('aset.form', ['akunAset' => self::akun(['aset_tetap', 'aset_lain']), 'akunLawan' => self::akun(['kas_bank', 'utang', 'kewajiban_lancar', 'kewajiban_panjang', 'ekuitas']), 'akunAkumulasi' => collect(self::akun(['akumulasi']))->pluck('label', 'id'), 'akunBeban' => collect(self::akun(['beban', 'hpp']))->pluck('label', 'id'), 'dimensi' => self::dimensi(), 'bebanSusut' => Peta::id('beban_penyusutan')]);
    }

    public function simpan(Request $r)
    {
        $r->validate(['nama' => 'required|string|max:255', 'kode' => 'nullable|string|max:40', 'tanggal_beli' => 'required|date', 'mulai_susut' => 'nullable|date', 'harga' => 'required', 'metode' => 'required|in:'.implode(',', array_keys(MesinAset::METODE)), 'umur_bulan' => 'required|integer|between:1,1200', 'akun_aset_id' => 'required|integer', 'akun_lawan_id' => 'nullable|integer', 'kelompok_fiskal' => 'nullable|in:'.implode(',', array_keys(MesinAset::KELOMPOK)), 'metode_fiskal' => 'required|in:garis_lurus,saldo_menurun', 'garansi_sampai' => 'nullable|date', 'asuransi_sampai' => 'nullable|date']);
        foreach (['akun_aset_id', 'akun_akumulasi_id', 'akun_beban_id'] as $k) {
            $r->filled($k) && Akun::findOrFail($r->input($k));
        }
        if ($r->filled('departemen_id')) {
            \App\Models\Departemen::findOrFail($r->departemen_id);
        }
        $a = MesinAset::simpan(array_filter($r->only(['nama', 'kode', 'kategori', 'tanggal_beli', 'mulai_susut', 'metode', 'umur_bulan', 'kelompok_fiskal', 'metode_fiskal', 'akun_aset_id', 'akun_akumulasi_id', 'akun_beban_id', 'akun_lawan_id', 'departemen_id', 'lokasi', 'penanggung_jawab', 'nomor_seri', 'garansi_sampai', 'asuransi_sampai', 'catatan']), fn ($x) => $x !== null && $x !== '')
            + $this->uang($r, 'harga', 'residu', 'akumulasi_awal') + ['unit_total' => (int) $r->unit_total]);

        return $this->selesai("/aset/{$a->id}", 'Aset disimpan.');
    }

    public function lihat(int $id)
    {
        $a = Aset::with('akunAset', 'akunAkumulasi', 'akunBeban')->findOrFail($id);

        return view('aset.lihat', ['a' => $a, 'riwayat' => $a->riwayat()->orderByDesc('tanggal')->orderByDesc('id')->limit(60)->get(), 'jadwal' => MesinAset::jadwal($a), 'kas' => collect(self::akun(['kas_bank', 'piutang', 'aset_lancar']))->pluck('label', 'id'), 'lampiran' => Lampiran::where('sumber_type', 'Aset')->where('sumber_id', $id)->get()]);
    }

    public function aksi(Request $r, int $id, string $aksi)
    {
        $a = Aset::findOrFail($id);
        $r->validate(['tanggal' => 'nullable|date']);
        if ($aksi === 'lepas' && Uang::urai($r->harga) > 0 && ! $r->akun_kas_id) {
            throw new GalatAkuntansi('Pilih akun tempat uang hasil penjualan aset masuk.');
        }
        match ($aksi) {
            'lepas' => MesinAset::lepas($a, $r->tanggal, Uang::urai($r->harga), $r->akun_kas_id ? (int) $r->akun_kas_id : null), 'revaluasi' => MesinAset::revaluasi($a, $r->tanggal, Uang::urai($r->harga), (int) $r->sisa_bulan),
            'unit' => MesinAset::pakaiUnit($a, substr($r->periode, 0, 7), (int) $r->unit), 'susut' => MesinAset::susutkan(today()->subMonthNoOverflow()->format('Y-m'), $a),
            'pindah' => $a->update($r->only('lokasi', 'penanggung_jawab')), default => abort(404),
        };

        return back()->with('pesan', 'Aset diperbarui.');
    }

    public function hapus(int $id)
    {
        $a = Aset::findOrFail($id);
        if ($a->riwayat()->where('jenis', '!=', 'perolehan')->exists()) {
            throw new GalatAkuntansi('Aset ini sudah punya penyusutan. Pakai Lepas aset, bukan hapus.');
        }
        DB::transaction(function () use ($a) {
            MesinJurnal::hapusSumber($a);
            $a->delete();
        });

        return $this->selesai('/aset', 'Aset dihapus.');
    }

    // ---------- Pinjaman ----------

    public function pinjaman()
    {
        return view('aset.pinjaman', ['data' => Pinjaman::with('kontak')->withSum(['angsuran as sisa' => fn ($q) => $q->whereNull('dibayar_pada')], 'pokok')->latest('tanggal')->get(), 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'akun' => self::akun(), 'kontak' => Kontak::orderBy('nama')->pluck('nama', 'id'),
            'bawaan' => ['pokok' => Peta::id('pinjaman'), 'bunga' => Peta::id('beban_bunga')]]);
    }

    public function simpanPinjaman(Request $r)
    {
        $r->validate(['nama' => 'required|string|max:200', 'arah' => 'required|in:utang,piutang', 'tanggal' => 'required|date', 'pokok' => 'required', 'tenor' => 'required|integer|between:1,600', 'metode' => 'required|in:anuitas,flat,efektif', 'akun_pokok_id' => 'required|integer', 'akun_bunga_id' => 'required|integer', 'akun_kas_id' => 'required|integer', 'kontak_id' => 'nullable|integer']);
        foreach (['akun_pokok_id', 'akun_bunga_id', 'akun_kas_id'] as $k) {
            Akun::findOrFail($r->input($k));
        }
        $r->kontak_id && Kontak::findOrFail($r->kontak_id);
        $p = MesinKas::pinjaman($r->only('nama', 'arah', 'tanggal', 'tenor', 'metode', 'akun_pokok_id', 'akun_bunga_id', 'akun_kas_id') + ['kontak_id' => $r->kontak_id ?: null, 'pokok' => Uang::urai($r->pokok), 'bunga_tahun' => Uang::urai($r->bunga_tahun, 10000)], ! $r->boolean('sudah_dicatat'));

        return $this->selesai("/pinjaman/{$p->id}", 'Pinjaman disimpan.');
    }

    public function lihatPinjaman(int $id)
    {
        return view('aset.pinjaman-lihat', ['p' => Pinjaman::with('angsuran', 'kontak')->findOrFail($id)]);
    }

    public function bayarAngsuran(Request $r, int $id, int $angsuran)
    {
        $p = Pinjaman::findOrFail($id);
        MesinKas::bayarAngsuran(PinjamanAngsuran::with('pinjaman')->where('pinjaman_id', $p->id)->findOrFail($angsuran), $r->input('tanggal') ?: today()->toDateString());

        return back()->with('pesan', 'Angsuran dicatat.');
    }
}
