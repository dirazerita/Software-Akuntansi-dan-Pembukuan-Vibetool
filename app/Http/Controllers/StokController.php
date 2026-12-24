<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinGerak;
use App\Akuntansi\MesinStok;
use App\Akuntansi\Nomor;
use App\Akuntansi\Uang;
use App\Laporan\Dagang;
use App\Models\DokumenBaris;
use App\Models\GerakStok;
use App\Models\Gudang;
use App\Models\Jurnal;
use App\Models\KategoriProduk;
use App\Models\KolomKustom;
use App\Models\Kontak;
use App\Models\LevelHarga;
use App\Models\Produk;
use App\Models\StokLapis;
use App\Models\StokMutasi;
use App\Support\Barcode;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StokController extends Dasar
{
    public function produk(Request $r)
    {
        $q = Produk::with('kategori')->when($r->q, fn ($q, $c) => $q->where(fn ($x) => $x->where('nama', 'like', "%{$c}%")->orWhere('kode', 'like', "%{$c}%")->orWhere('barcode', $c)))
            ->when($r->kategori, fn ($q, $k) => $q->where('kategori_id', $k))->when($r->jenis, fn ($q, $j) => $q->where('jenis', $j))->when($r->status === 'menipis', fn ($q) => $q->where('stok_minimum', '>', 0)->whereColumn('stok', '<=', 'stok_minimum'));

        return view('stok.produk', ['data' => $q->orderBy('nama')->paginate(50)->withQueryString(), 'kategori' => KategoriProduk::orderBy('nama')->pluck('nama', 'id'), 'nilai' => (int) Produk::sum('nilai_stok'), 'menipis' => Produk::where('stok_minimum', '>', 0)->whereColumn('stok', '<=', 'stok_minimum')->count()]);
    }

    public function form(?int $id = null)
    {
        $p = $id ? Produk::with('satuanLain', 'hargaKhusus', 'komponen.komponen')->findOrFail($id) : new Produk(['induk_id' => request('induk')]);
        if (! $id && ($i = Produk::find(request('induk')))) {
            $p->fill($i->only(['nama', 'jenis', 'kategori_id', 'satuan', 'merek', 'harga_jual', 'harga_beli', 'pajak_jual_id', 'pajak_beli_id', 'lacak']));
        }
        $akun = fn (array $t) => collect(self::akun($t))->pluck('label', 'id');

        return view('stok.form', ['p' => $p, 'kategori' => KategoriProduk::orderBy('nama')->pluck('nama', 'id'), 'level' => LevelHarga::pluck('nama', 'id'), 'pajak' => self::pajak()->pluck('nama', 'id'), 'pemasok' => Kontak::where('pemasok', true)->orderBy('nama')->pluck('nama', 'id'),
            'akunJual' => $akun(['pendapatan', 'pendapatan_lain']), 'akunHpp' => $akun(['hpp', 'beban']), 'akunStok' => $akun(['persediaan']), 'gudang' => self::gudang(), 'kustom' => KolomKustom::where('entitas', 'produk')->where('aktif', true)->get()]);
    }

    public function simpan(Request $r, ?int $id = null)
    {
        $r->validate(['nama' => 'required|string|max:255', 'kode' => 'nullable|string|max:60', 'jenis' => 'required|in:'.implode(',', array_keys(Produk::JENIS)), 'satuan' => 'required|string|max:20', 'lacak' => 'required|in:tidak,batch,seri', 'barcode' => 'nullable|string|max:60', 'deskripsi' => 'nullable|string|max:5000']);
        $p = $id ? Produk::findOrFail($id) : new Produk;
        $ada = $id && StokMutasi::where('produk_id', $id)->exists();
        if ($ada && ($p->jenis !== $r->jenis || $p->lacak !== $r->lacak || $p->satuan !== $r->satuan)) {
            throw new GalatAkuntansi('Barang ini sudah punya riwayat stok. Jenis, satuan dasar, dan cara lacaknya tidak bisa diganti.');
        }
        foreach (['akun_penjualan_id' => \App\Models\Akun::class, 'akun_hpp_id' => \App\Models\Akun::class, 'akun_persediaan_id' => \App\Models\Akun::class, 'kategori_id' => KategoriProduk::class, 'pajak_jual_id' => \App\Models\Pajak::class, 'pajak_beli_id' => \App\Models\Pajak::class, 'pemasok_id' => Kontak::class, 'induk_id' => Produk::class] as $k => $kelas) {
            if ($r->filled($k)) {
                $kelas::findOrFail($r->input($k));
            }
        }
        $isi = $r->only(['nama', 'varian', 'jenis', 'kategori_id', 'merek', 'satuan', 'barcode', 'akun_penjualan_id', 'akun_hpp_id', 'akun_persediaan_id', 'pajak_jual_id', 'pajak_beli_id', 'pemasok_id', 'lacak', 'rak', 'deskripsi', 'induk_id'])
            + $this->uang($r, 'harga_jual', 'harga_beli', 'harga_minimum') + ['stok_minimum' => Uang::uraiQty($r->stok_minimum), 'jumlah_pesan' => Uang::uraiQty($r->jumlah_pesan), 'dijual' => $r->boolean('dijual'), 'dibeli' => $r->boolean('dibeli'), 'aktif' => $r->boolean('aktif'), 'kustom' => array_filter((array) $r->input('kustom'))];
        $isi = array_map(fn ($x) => $x === '' ? null : $x, $isi);
        if ($ada && ($isi['akun_persediaan_id'] ?? null) != $p->akun_persediaan_id && $p->nilai_stok) {
            throw new GalatAkuntansi('Akun persediaan tidak bisa diganti selama masih ada stok.');
        }
        DB::transaction(function () use ($r, $p, $isi, $id) {
            $isi['kode'] = $r->kode ?: ($p->kode ?? Nomor::berikut('produk'));
            try {
                $p->fill($isi)->save();
            } catch (QueryException) {
                throw new GalatAkuntansi("Kode {$isi['kode']} sudah dipakai produk lain.");
            }
            $p->satuanLain()->delete();
            foreach ((array) $r->input('satuan_lain') as $s) {
                if (($s['satuan'] ?? '') !== '' && ($k = Uang::uraiQty($s['konversi'] ?? 0)) > 0 && $s['satuan'] !== $p->satuan) {
                    $p->satuanLain()->create(['satuan' => mb_substr($s['satuan'], 0, 20), 'konversi' => $k, 'harga_jual' => Uang::urai($s['harga_jual'] ?? 0) ?: null, 'barcode' => ($s['barcode'] ?? null) ?: null]);
                }
            }
            $p->hargaKhusus()->delete();
            foreach ((array) $r->input('harga_khusus') as $h) {
                if ($n = Uang::urai($h['harga'] ?? 0)) {
                    $p->hargaKhusus()->create(['level_harga_id' => ($h['level_harga_id'] ?? null) ? LevelHarga::findOrFail($h['level_harga_id'])->id : null, 'min_qty' => Uang::uraiQty($h['min_qty'] ?? 1) ?: 10000, 'harga' => $n, 'mulai' => ($h['mulai'] ?? null) ?: null, 'sampai' => ($h['sampai'] ?? null) ?: null]);
                }
            }
            $p->komponen()->delete();
            foreach ((array) $r->input('komponen') as $k) {
                if (($k['produk_id'] ?? null) && ($q = Uang::uraiQty($k['qty'] ?? 0)) > 0) {
                    $x = Produk::findOrFail($k['produk_id']);
                    if ($x->id === $p->id || $x->jenis === 'bundel') {
                        throw new GalatAkuntansi('Isi paket atau resep tidak boleh dirinya sendiri atau paket lain.');
                    }
                    $p->komponen()->create(['komponen_id' => $x->id, 'qty' => $q]);
                }
            }
            if (! $id && ($q = Uang::uraiQty($r->stok_awal)) > 0 && $p->berstok() && $p->lacak === 'tidak') {
                MesinGerak::simpan(['jenis' => 'saldo_awal', 'tanggal' => $r->input('tanggal_awal') ?: today()->toDateString(), 'gudang_id' => $r->gudang_awal ?: Gudang::utama()->id, 'akun_id' => \App\Akuntansi\Peta::id('saldo_awal'), 'keterangan' => 'Stok awal', 'baris' => [['produk_id' => $p->id, 'qty' => $q, 'nilai' => Uang::kaliQty($p->harga_beli, $q)]]]);
            }
        });

        return $this->selesai("/produk/{$p->id}", 'Produk disimpan.');
    }

    public function lihat(int $id)
    {
        $p = Produk::with('kategori', 'satuanLain', 'hargaKhusus.level', 'komponen.komponen', 'daftarVarian', 'induk')->findOrFail($id);
        $jual = StokMutasi::where('produk_id', $id)->whereIn('jenis', ['penjualan', 'pengiriman'])->where('tanggal', '>=', today()->subMonthsNoOverflow(5)->startOfMonth()->toDateString())->groupByRaw('SUBSTR(tanggal,1,7)')->selectRaw('SUBSTR(tanggal,1,7) b, -SUM(qty) q')->pluck('q', 'b');

        return view('stok.lihat', ['p' => $p, 'gudang' => Gudang::pluck('nama', 'id'), 'perGudang' => MesinStok::perGudang($id), 'mutasi' => StokMutasi::with('gudang')->where('produk_id', $id)->orderByDesc('tanggal')->orderByDesc('id')->limit(20)->get(),
            'batch' => $p->lacak === 'tidak' ? collect() : StokLapis::where('produk_id', $id)->where('qty_sisa', '>', 0)->orderBy('kedaluwarsa')->limit(200)->get(), 'jual' => $jual,
            'beli' => DokumenBaris::with('dokumen.kontak')->where('produk_id', $id)->whereHas('dokumen', fn ($q) => $q->where('jenis', 'faktur_beli')->whereIn('status', \App\Models\Dokumen::SAH))->latest('id')->limit(8)->get()]);
    }

    public function hapus(int $id)
    {
        try {
            Produk::findOrFail($id)->delete();
        } catch (QueryException) {
            throw new GalatAkuntansi('Produk ini sudah dipakai di transaksi. Nonaktifkan saja.');
        }

        return $this->selesai('/produk', 'Produk dihapus.');
    }

    public function label(Request $r)
    {
        $p = Produk::whereIn('id', array_map('intval', (array) $r->id))->get();
        $n = max(1, min(60, (int) $r->input('jumlah', 1)));

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('cetak.label', ['produk' => $p, 'n' => $n, 'kode' => $p->mapWithKeys(fn ($x) => [$x->id => Barcode::svgData($x->barcode ?: $x->kode)])])->stream('label.pdf');
    }

    // ---------- Gerak stok ----------

    public const GERAK = ['penyesuaian' => 'Penyesuaian stok', 'opname' => 'Stok opname', 'pindah' => 'Pindah gudang', 'produksi' => 'Produksi dan rakit', 'bongkar' => 'Bongkar rakitan', 'nilai' => 'Biaya impor dan nilai stok'];

    public function gerak(Request $r)
    {
        return view('stok.gerak', ['data' => GerakStok::with('gudang', 'gudangTujuan', 'produk')->when(isset(self::GERAK[$r->jenis]), fn ($q) => $q->where('jenis', $r->jenis))->latest('tanggal')->latest('id')->paginate(40)->withQueryString()]);
    }

    public function formGerak(Request $r, string $jenis)
    {
        abort_unless(isset(self::GERAK[$jenis]), 404);
        $baris = [];
        if ($jenis === 'opname' && $r->gudang) {
            // Lembar hitung: semua barang yang tercatat di gudang ini.
            $stok = StokMutasi::where('gudang_id', $r->gudang)->groupBy('produk_id')->selectRaw('produk_id, SUM(qty) q')->pluck('q', 'produk_id');
            $baris = Produk::whereIn('id', $stok->keys())->where('lacak', 'tidak')->orderBy('nama')->limit(500)->get()->map(fn ($p) => ['produk_id' => $p->id, 'label' => $p->kode.' '.$p->namaLengkap(), 'qty' => $stok[$p->id] / 10000, 'buku' => $stok[$p->id] / 10000, 'satuan' => $p->satuan, 'lacak' => 'tidak'])->all();
        }
        $hasil = $r->produk ? Produk::with('komponen.komponen')->find($r->produk) : null;
        if ($hasil && in_array($jenis, ['produksi', 'bongkar'], true)) {
            $n = max(1, (float) $r->input('qty', 1));
            $baris = $hasil->komponen->map(fn ($k) => ['produk_id' => $k->komponen_id, 'label' => $k->komponen->kode.' '.$k->komponen->namaLengkap(), 'qty' => $k->qty / 10000 * $n, 'satuan' => $k->komponen->satuan, 'lacak' => $k->komponen->lacak])->all();
        }

        return view('stok.gerak-form', ['jenis' => $jenis, 'baris' => $baris, 'hasil' => $hasil, 'gudang' => self::gudang(), 'akun' => self::akun(), 'n' => $r->input('qty', 1)]);
    }

    public function simpanGerak(Request $r, string $jenis)
    {
        abort_unless(isset(self::GERAK[$jenis]), 404);
        $r->validate(['tanggal' => 'required|date', 'gudang_id' => 'required|integer', 'keterangan' => 'nullable|string|max:2000', 'baris' => 'required|array|max:600']);
        $baris = [];
        foreach ($r->baris as $b) {
            if (! ($b['produk_id'] ?? null) || ($jenis === 'nilai' ? ! ($b['nilai'] ?? null) : ($b['qty'] ?? '') === '')) {
                continue;
            }
            $baris[] = ['produk_id' => (int) $b['produk_id'], 'qty' => Uang::uraiQty($b['qty'] ?? 0), 'nilai' => ($b['nilai'] ?? '') === '' ? null : Uang::urai($b['nilai']), 'batch' => $b['batch'] ?? null, 'kedaluwarsa' => $b['kedaluwarsa'] ?? null, 'seri' => $b['seri'] ?? null];
        }
        if ($jenis === 'nilai' && ($total = Uang::urai($r->total_biaya))) {
            // Biaya impor atau angkut dibagi menurut nilai stok tiap barang.
            $p = Produk::whereIn('id', array_filter(array_column($r->baris, 'produk_id')))->get();
            $baris = [];
            foreach (Uang::alokasi($total, $p->pluck('nilai_stok', 'id')->all()) as $id => $n) {
                $baris[] = ['produk_id' => $id, 'qty' => 0, 'nilai' => $n];
            }
        }
        $g = MesinGerak::simpan(['jenis' => $jenis, 'qty_hasil' => Uang::uraiQty($r->qty_hasil), 'biaya_tambahan' => Uang::urai($r->biaya_tambahan), 'baris' => $baris] + $r->only('tanggal', 'gudang_id', 'gudang_tujuan_id', 'akun_id', 'produk_id', 'keterangan'));

        return $this->selesai("/gerak-stok/{$g->id}", self::GERAK[$jenis].' disimpan.');
    }

    public function lihatGerak(int $id)
    {
        $g = GerakStok::with('baris.produk', 'gudang', 'gudangTujuan', 'produk', 'akun')->findOrFail($id);

        return view('stok.gerak-lihat', ['g' => $g, 'mutasi' => StokMutasi::with('produk', 'gudang')->where('sumber_type', 'GerakStok')->where('sumber_id', $id)->get(), 'jurnal' => Jurnal::with('baris.akun')->where('sumber_type', 'GerakStok')->where('sumber_id', $id)->where('status', 'posting')->get()]);
    }

    public function batalGerak(int $id)
    {
        MesinGerak::batal(GerakStok::findOrFail($id));

        return back()->with('pesan', 'Dibatalkan. Stok dan jurnalnya dikembalikan.');
    }

    /** Buat pesanan pembelian untuk barang di bawah batas minimum, satu per pemasok. */
    public function pesanUlang()
    {
        $n = 0;
        foreach (collect(Dagang::perluPesan())->groupBy(fn ($x) => $x[0]->pemasok_id ?? 0) as $pemasok => $g) {
            if (! $pemasok) {
                continue;
            }
            MesinDokumen::simpan(['jenis' => 'pesanan_beli', 'tanggal' => today()->toDateString(), 'kontak_id' => $pemasok, 'catatan' => 'Dibuat dari batas stok minimum', 'baris' => $g->map(fn ($x) => ['produk_id' => $x[0]->id, 'qty' => max(10000, $x[3]), 'harga' => $x[0]->harga_beli, 'pajak_id' => $x[0]->pajak_beli_id])->all()], false);
            $n++;
        }
        if (! $n) {
            throw new GalatAkuntansi('Tidak ada barang yang perlu dipesan, atau pemasok tetapnya belum diisi di produk.');
        }

        return $this->selesai('/dokumen/daftar/pesanan_beli?status=draf', "{$n} draf pesanan dibuat. Periksa sebelum dikirim.");
    }

    public function hitungUlang()
    {
        $n = DB::transaction(fn () => MesinStok::hitungUlang(Produk::where('jenis', 'barang')->pluck('id')->all()));

        return back()->with('pesan', $n ? "Harga pokok dihitung ulang, {$n} transaksi disesuaikan." : 'Harga pokok sudah benar, tidak ada yang berubah.');
    }
}
