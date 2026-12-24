<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinToko;
use App\Models\Akun;
use App\Models\Gudang;
use App\Models\Pajak;
use App\Models\PesananToko;
use App\Models\Produk;
use App\Models\Sambungan;
use App\Models\SkuToko;
use App\Sambungan\Pelaksana;
use App\Sambungan\Toko\Berkas;
use Illuminate\Http\Request;

/** Pesanan dari marketplace dan toko daring. */
class TokoController extends Dasar
{
    public static function kanal(): array
    {
        return array_diff_key(MesinToko::KANAL, Konteks::perusahaan()->contoh ? [] : ['simulasi' => 1]);
    }

    public function index(Request $r)
    {
        $q = PesananToko::with('dokumen', 'pembayaran')->when($r->kanal, fn ($q, $k) => $q->where('kanal', $k))->when($r->status === 'perlu', fn ($q) => $q->whereNotNull('galat'))->when(isset(PesananToko::STATUS[$r->status]), fn ($q) => $q->where('status', $r->status))
            ->when($r->cari, fn ($q, $c) => $q->where(fn ($x) => $x->where('nomor', 'like', "%{$c}%")->orWhere('pembeli', 'like', "%{$c}%")));

        return view('toko.index', ['data' => $q->orderByDesc('tanggal')->orderByDesc('id')->paginate(30)->withQueryString(), 'kanal' => self::kanal(), 'jumlah' => PesananToko::groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status'),
            'perlu' => PesananToko::whereNotNull('galat')->count(), 'sku' => SkuToko::whereNull('produk_id')->count(), 'sambungan' => Sambungan::where('golongan', 'toko')->where('aktif', true)->get()]);
    }

    public function berkas(Request $r)
    {
        $r->validate(['berkas' => 'required|file|max:20480|extensions:xlsx,xls,csv,txt', 'kanal' => 'nullable|in:'.implode(',', array_keys(self::kanal()))]);
        set_time_limit(300);
        $f = $r->file('berkas');
        [$jenis, $kanal, $isi] = Berkas::baca($f->getRealPath(), $f->getClientOriginalExtension(), $r->kanal ?: null);
        $n = [];
        foreach (collect($isi)->groupBy(fn ($x) => $x['kanal'] ?? $kanal) as $k => $daftar) {
            foreach (MesinToko::masukkan($k, $daftar->all()) as $a => $b) {
                $n[$a] = ($n[$a] ?? 0) + $b;
            }
        }

        return $this->selesai('/toko?kanal='.($isi[0]['kanal'] ?? $kanal), ($jenis === 'cair' ? 'Berkas pencairan: ' : 'Berkas pesanan: ').Pelaksana::ringkas($n));
    }

    /** Catat semua pesanan yang sudah waktunya. */
    public function catat(Request $r)
    {
        set_time_limit(300);
        $n = ['dicatat' => 0, 'tertahan' => 0, 'cair' => 0];
        foreach (PesananToko::where('status', 'baru')->whereIn('keadaan', ['siap', 'dikirim', 'selesai'])->when($r->kanal, fn ($q, $k) => $q->where('kanal', $k))->orderBy('tanggal')->orderBy('id')->limit(500)->get() as $o) {
            $h = MesinToko::proses($o);
            $h && $n[$h]++;
            if ($h === 'dicatat' && MesinToko::proses($o->refresh()) === 'cair') {
                $n['cair']++;
            }
        }
        if (! array_sum($n)) {
            return back()->with('galat', 'Belum ada pesanan yang waktunya dicatat.');
        }

        return back()->with('pesan', "{$n['dicatat']} pesanan jadi faktur, {$n['cair']} pencairan dicatat, {$n['tertahan']} tertahan.");
    }

    public function aksi(int $id, string $aksi)
    {
        $o = PesananToko::findOrFail($id);
        if (in_array($aksi, ['abaikan', 'pulihkan'], true)) {
            $o->status === ($aksi === 'abaikan' ? 'baru' : 'abaikan') && $o->update(['status' => $aksi === 'abaikan' ? 'abaikan' : 'baru', 'galat' => null]);

            return back()->with('pesan', $aksi === 'abaikan' ? 'Pesanan diabaikan.' : 'Pesanan dikembalikan.');
        }
        if ($aksi === 'betulkan') {
            MesinToko::betulkan($o);
            $o->refresh();

            return $o->galat ? back()->with('galat', $o->galat) : back()->with('pesan', 'Pesanan ditandai sudah dibetulkan.');
        }
        abort_unless(in_array($aksi, ['catat', 'ulang'], true), 404);
        if ($aksi === 'ulang') {
            $h = MesinToko::ulang($o);
            $o->refresh();

            return $o->galat ? back()->with('galat', $o->galat) : back()->with('pesan', $h ? "Pesanan {$o->nomor} diproses." : 'Tidak ada yang perlu dicatat untuk pesanan itu.');
        }
        // Tombol di satu pesanan mencatatnya sekarang, walau belum sampai tahap yang diatur.
        $h = MesinToko::proses($o, ['sejak' => 'tunggu'] + MesinToko::atur($o->kanal));
        $o->refresh();

        return $o->galat ? back()->with('galat', $o->galat) : back()->with('pesan', $h ? "Pesanan {$o->nomor} diproses." : 'Tidak ada yang perlu dicatat untuk pesanan itu.');
    }

    public function sku()
    {
        return view('toko.sku', ['data' => SkuToko::with('produk')->orderByRaw('CASE WHEN produk_id IS NULL THEN 0 ELSE 1 END')->orderBy('kanal')->orderBy('sku')->paginate(50)]);
    }

    public function simpanSku(Request $r)
    {
        $n = 0;
        foreach ((array) $r->input('produk') as $id => $p) {
            $m = SkuToko::findOrFail((int) $id);
            $baru = $p ? Produk::findOrFail((int) $p)->id : null;
            if ($m->produk_id !== $baru) {
                $m->update(['produk_id' => $baru]);
                $n++;
            }
        }

        return back()->with('pesan', "{$n} SKU diperbarui.");
    }

    public function atur(string $kanal)
    {
        abort_unless(isset(self::kanal()[$kanal]), 404);

        return view('toko.atur', ['kanal' => $kanal, 'nama' => MesinToko::KANAL[$kanal], 'a' => MesinToko::atur($kanal), 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'biaya' => collect(self::akun(['beban', 'beban_lain', 'hpp']))->pluck('label', 'id'), 'gudang' => self::gudang(), 'pajak' => self::pajak()->pluck('nama', 'id')]);
    }

    public function simpanAtur(Request $r, string $kanal)
    {
        abort_unless(isset(self::kanal()[$kanal]) && Konteks::boleh('pengaturan.buat'), 403);
        $r->validate(['sejak' => 'required|in:siap,dikirim,selesai']);
        $akun = $r->akun_id === 'baru' ? MesinToko::akunSaldo($kanal)->id : ($r->akun_id ? Akun::kas()->findOrFail($r->akun_id)->id : null);
        $pajak = $r->pajak_id ? Pajak::where('pemotongan', false)->findOrFail($r->pajak_id)->id : null;
        if ($r->boolean('lunas') && ! $akun) {
            throw new GalatAkuntansi('Pilih akun penerima uangnya.');
        }
        MesinToko::simpanAtur($kanal, ['otomatis' => $r->boolean('otomatis'), 'sejak' => $r->sejak, 'akun_id' => $akun, 'biaya_id' => $r->biaya_id ? Akun::whereIn('tipe', ['beban', 'beban_lain', 'hpp'])->findOrFail($r->biaya_id)->id : null, 'gudang_id' => $r->gudang_id ? Gudang::findOrFail($r->gudang_id)->id : null, 'pajak_id' => $pajak, 'lunas' => $r->boolean('lunas')]);

        return $this->selesai("/toko?kanal={$kanal}", 'Pengaturan '.MesinToko::KANAL[$kanal].' disimpan.');
    }
}
