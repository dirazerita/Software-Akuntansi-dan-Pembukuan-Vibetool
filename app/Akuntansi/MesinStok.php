<?php

namespace App\Akuntansi;

use App\Models\Dokumen;
use App\Models\DokumenBaris;
use App\Models\GerakStok;
use App\Models\Jurnal;
use App\Models\Produk;
use App\Models\StokMutasi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Kartu stok dan harga pokok. Mutasi stok adalah sumber kebenaran; jurnal harga pokok disusun darinya.
 * Transaksi bertanggal mundur atau dibatalkan membuat harga pokok produk terkait dihitung ulang berurutan.
 */
final class MesinStok
{
    private static function atur(): array
    {
        $p = Konteks::perusahaan();

        return [$p->metode_hpp, (bool) $p->setelan('stok_minus', false)];
    }

    private static function perluUlang(Produk $p, string $tanggal, bool $awalHari): bool
    {
        $akhir = StokMutasi::where('produk_id', $p->id)->max('tanggal');
        if (! $akhir) {
            return false;
        }
        $akhir = substr($akhir, 0, 10);

        return $tanggal < $akhir || ($tanggal === $akhir && $awalHari
            && StokMutasi::where('produk_id', $p->id)->where('tanggal', $akhir)->where('tetap', false)->exists());
    }

    /** Stok masuk dengan nilai pasti, misalnya pembelian. Mengembalikan mutasinya. */
    public static function masuk(Produk $p, int $gudang, string $tanggal, int $qty, int $nilai, string $jenis, ?Model $sumber = null, array $lain = []): array
    {
        return self::catat($p, $gudang, $tanggal, $qty, $nilai, $jenis, $sumber, $lain, true);
    }

    /** Stok masuk yang nilainya mengikuti mutasi lain, misalnya retur, pindah gudang, dan hasil produksi. */
    public static function masukIkut(Produk $p, int $gudang, string $tanggal, int $qty, int $nilai, string $jenis, ?Model $sumber = null, array $lain = []): array
    {
        return self::catat($p, $gudang, $tanggal, $qty, $nilai, $jenis, $sumber, $lain, false);
    }

    private static function catat(Produk $p, int $gudang, string $tanggal, int $qty, int $nilai, string $jenis, ?Model $sumber, array $lain, bool $tetap): array
    {
        $p->refresh();
        $seri = self::daftarSeri($lain['seri'] ?? null);
        if ($p->lacak === 'seri' && $qty > 0) {
            if (count($seri) * 10000 !== $qty) {
                throw new GalatAkuntansi("Isi ".Uang::tulisQty($qty)." nomor seri untuk {$p->nama}, dipisah koma.");
            }
            if (DB::table('stok_lapis')->where('produk_id', $p->id)->whereIn('seri', $seri)->where('qty_sisa', '>', 0)->exists() && $jenis !== 'pindah') {
                throw new GalatAkuntansi("Ada nomor seri {$p->nama} yang sudah tercatat di stok.");
            }
        }
        if ($p->lacak === 'batch' && $qty > 0 && ! ($lain['batch'] ?? null)) {
            throw new GalatAkuntansi("Isi nomor batch untuk {$p->nama}.");
        }
        $ulang = self::perluUlang($p, $tanggal, $tetap);
        $bagian = $p->lacak === 'seri' && $qty > 0
            ? array_map(fn ($s, $n) => ['seri' => $s, 'qty' => 10000, 'nilai' => $n], $seri, Uang::alokasi($nilai, array_fill(0, count($seri), 1)))
            : [['seri' => null, 'qty' => $qty, 'nilai' => $nilai]];
        $hasil = [];
        foreach ($bagian as $b) {
            $hasil[] = StokMutasi::create([
                'produk_id' => $p->id, 'gudang_id' => $gudang, 'tanggal' => $tanggal, 'jenis' => $jenis, 'qty' => $b['qty'], 'nilai' => $b['nilai'],
                'tetap' => $tetap, 'rujuk_id' => $lain['rujuk_id'] ?? null, 'batch' => $lain['batch'] ?? null, 'kedaluwarsa' => $lain['kedaluwarsa'] ?? null, 'seri' => $b['seri'],
                'sumber_type' => $sumber ? class_basename($sumber) : null, 'sumber_id' => $sumber?->getKey(), 'baris_id' => $lain['baris_id'] ?? null,
                'keterangan' => $lain['keterangan'] ?? null,
            ]);
        }
        if ($ulang) {
            self::hitungUlang([$p->id], $sumber);
        } else {
            [$metode, $minus] = self::atur();
            $k = KeadaanStok::muat($p, $metode, $minus);
            foreach ($hasil as $m) {
                $k->gudang[$gudang] = ($k->gudang[$gudang] ?? 0) - $m->qty;
            }
            foreach ($hasil as $m) {
                $k->masuk($gudang, $tanggal, $m->qty, $m->nilai, ['batch' => $m->batch, 'kedaluwarsa' => $m->kedaluwarsa?->toDateString(), 'seri' => $m->seri]);
            }
            $k->simpan();
        }

        return $hasil;
    }

    /** Stok keluar. Harga pokoknya dihitung di sini. */
    public static function keluar(Produk $p, int $gudang, string $tanggal, int $qty, string $jenis, ?Model $sumber = null, array $lain = []): array
    {
        $p->refresh();
        [$metode, $minus] = self::atur();
        $k = KeadaanStok::muat($p, $metode, $minus);
        $seri = self::daftarSeri($lain['seri'] ?? null);
        if ($p->lacak === 'seri') {
            if (count($seri) * 10000 !== $qty) {
                throw new GalatAkuntansi('Pilih '.Uang::tulisQty($qty)." nomor seri untuk {$p->nama}, dipisah koma.");
            }
            $bagian = array_map(fn ($s) => ['seri' => $s, 'qty' => 10000, 'batch' => null, 'kedaluwarsa' => null], $seri);
        } elseif ($p->lacak === 'batch') {
            $bagian = ($lain['batch'] ?? null)
                ? [['batch' => $lain['batch'], 'kedaluwarsa' => $lain['kedaluwarsa'] ?? null, 'qty' => $qty, 'seri' => null]]
                : array_map(fn ($b) => $b + ['seri' => null], $k->pilihBatch($gudang, $qty));
        } else {
            $bagian = [['qty' => $qty, 'batch' => null, 'kedaluwarsa' => null, 'seri' => null]];
        }
        $ulang = self::perluUlang($p, $tanggal, false);
        $hasil = [];
        foreach ($bagian as $b) {
            $nilai = $ulang ? 0 : $k->keluar($gudang, $tanggal, $b['qty'], $b);
            $hasil[] = StokMutasi::create([
                'produk_id' => $p->id, 'gudang_id' => $gudang, 'tanggal' => $tanggal, 'jenis' => $jenis, 'qty' => -$b['qty'], 'nilai' => -$nilai,
                'tetap' => false, 'batch' => $b['batch'], 'kedaluwarsa' => $b['kedaluwarsa'], 'seri' => $b['seri'],
                'sumber_type' => $sumber ? class_basename($sumber) : null, 'sumber_id' => $sumber?->getKey(), 'baris_id' => $lain['baris_id'] ?? null,
                'keterangan' => $lain['keterangan'] ?? null,
            ]);
        }
        if ($ulang) {
            self::hitungUlang([$p->id], $sumber);
            $hasil = array_map(fn ($m) => $m->refresh(), $hasil);
        } else {
            $k->simpan();
        }

        return $hasil;
    }

    /** Hapus semua mutasi milik sumber lalu hitung ulang produk terkait. */
    public static function hapusSumber(Model $sumber): void
    {
        $q = StokMutasi::where('sumber_type', class_basename($sumber))->where('sumber_id', $sumber->getKey());
        $produk = (clone $q)->distinct()->pluck('produk_id')->all();
        if (! $produk) {
            return;
        }
        $id = (clone $q)->pluck('id');
        if (StokMutasi::whereIn('rujuk_id', $id)->whereNotIn('id', $id)->exists()) {
            throw new GalatAkuntansi('Barang di dokumen ini sudah diretur. Batalkan returnya dulu.');
        }
        $q->delete();
        self::hitungUlang($produk, $sumber);
    }

    /** Hitung ulang harga pokok sejumlah produk menurut urutan tanggal, beserta jurnalnya. */
    public static function hitungUlang(array $produkId, ?Model $kecuali = null): int
    {
        $produkId = self::perluas($produkId);
        [$metode, $minus] = self::atur();
        $keadaan = [];
        foreach (Produk::whereIn('id', $produkId)->get() as $p) {
            $keadaan[$p->id] = new KeadaanStok($p, $metode, $minus);
        }
        $mutasi = DB::table('stok_mutasi')->whereIn('produk_id', $produkId)->where('perusahaan_id', Konteks::id())
            ->orderBy('tanggal')->orderByDesc('tetap')->orderBy('id')->get()->keyBy('id');
        $produksi = [];
        foreach ($mutasi as $m) {
            if ($m->jenis === 'produksi_bahan') {
                $produksi["{$m->sumber_type}:{$m->sumber_id}"] = 0;
            }
        }
        $berubah = [];
        foreach ($mutasi as $m) {
            $k = $keadaan[$m->produk_id];
            $tgl = substr($m->tanggal, 0, 10);
            $kunci = "{$m->sumber_type}:{$m->sumber_id}";
            $lama = (int) $m->nilai;
            if ($m->qty > 0 || ($m->qty == 0 && $m->tetap)) {
                $nilai = $lama;
                if (! $m->tetap && $m->rujuk_id && isset($mutasi[$m->rujuk_id])) {
                    $r = $mutasi[$m->rujuk_id];
                    $nilai = Uang::kaliBagi(-(int) $r->nilai, (int) $m->qty, -(int) $r->qty);
                } elseif ($m->jenis === 'produksi_hasil' && isset($produksi[$kunci])) {
                    $nilai = $produksi[$kunci] + (int) GerakStok::whereKey($m->sumber_id)->value('biaya_tambahan');
                }
                $k->masuk((int) $m->gudang_id, $tgl, (int) $m->qty, $nilai, ['batch' => $m->batch, 'kedaluwarsa' => $m->kedaluwarsa ? substr($m->kedaluwarsa, 0, 10) : null, 'seri' => $m->seri]);
            } else {
                $nilai = -$k->keluar((int) $m->gudang_id, $tgl, -(int) $m->qty, ['batch' => $m->batch, 'seri' => $m->seri]);
                if ($m->jenis === 'produksi_bahan') {
                    $produksi[$kunci] -= $nilai;
                }
            }
            if ($nilai !== $lama) {
                $m->nilai = $nilai;
                DB::table('stok_mutasi')->where('id', $m->id)->update(['nilai' => $nilai]);
                if ($m->sumber_id) {
                    $berubah[$kunci] = [$m->sumber_type, (int) $m->sumber_id];
                }
            }
        }
        foreach ($keadaan as $k) {
            $k->simpan();
        }
        $lewati = $kecuali ? class_basename($kecuali).':'.$kecuali->getKey() : null;
        foreach ($berubah as $kunci => [$tipe, $id]) {
            if ($kunci !== $lewati) {
                $s = $tipe === 'Dokumen' ? Dokumen::find($id) : GerakStok::find($id);
                if ($s) {
                    self::jurnal($s);
                }
            }
        }

        return count($berubah);
    }

    /** Sertakan produk yang harga pokoknya bergantung pada produk ini lewat produksi. */
    private static function perluas(array $id): array
    {
        $semua = array_fill_keys($id, true);
        $antre = $id;
        while ($antre) {
            $sumber = StokMutasi::whereIn('produk_id', $antre)->where('jenis', 'produksi_bahan')->distinct()->pluck('sumber_id');
            $baru = StokMutasi::whereIn('sumber_id', $sumber)->where('sumber_type', 'GerakStok')->distinct()->pluck('produk_id')
                ->reject(fn ($x) => isset($semua[$x]))->all();
            foreach ($baru as $x) {
                $semua[$x] = true;
            }
            $antre = $baru;
        }

        return array_keys($semua);
    }

    /** Susun ulang jurnal stok sebuah sumber dari mutasinya. */
    public static function jurnal(Dokumen|GerakStok $s): ?Jurnal
    {
        $nomor = Jurnal::where('sumber_type', class_basename($s))->where('sumber_id', $s->id)->whereIn('jenis', ['hpp', 'persediaan'])->where('status', 'posting')->value('nomor');
        MesinJurnal::hapusSumber($s, ['hpp', 'persediaan']);
        $j = $s instanceof GerakStok ? self::jurnalGerak($s, $nomor) : self::jurnalDokumen($s, $nomor);
        if ($s instanceof Dokumen && $s->jenis === 'surat_jalan') {
            // Faktur yang menagih surat jalan ini ikut harga pokok yang baru.
            foreach (Dokumen::whereIn('status', Dokumen::SAH)->where('jenis', 'faktur_jual')
                ->whereHas('baris.asalBaris', fn ($q) => $q->where('dokumen_id', $s->id))->get() as $f) {
                self::jurnal($f);
            }
        }

        return $j;
    }

    private static function jurnalDokumen(Dokumen $d, ?string $nomor): ?Jurnal
    {
        $dimensi = ['kontak_id' => $d->kontak_id, 'departemen_id' => $d->departemen_id, 'proyek_id' => $d->proyek_id, 'cabang_id' => $d->cabang_id];
        $baris = [];
        $tambah = function (int $akun, int $nilai) use (&$baris, $dimensi) {
            $baris[$akun] ??= ['akun_id' => $akun, 'debit' => 0, 'kredit' => 0] + $dimensi;
            $baris[$akun]['debit'] += $nilai;
        };
        $mutasi = StokMutasi::with('produk.kategori')->where('sumber_type', 'Dokumen')->where('sumber_id', $d->id)->where('tetap', false)->get();
        foreach ($mutasi as $m) {
            // nilai negatif = keluar dari persediaan
            $tambah($m->produk->akunId('persediaan'), $m->nilai);
            $tambah(match ($d->jenis) {
                'surat_jalan' => Peta::id('barang_terkirim'),
                'retur_beli' => Peta::id('selisih_harga'),
                default => $m->produk->akunId('hpp'),
            }, -$m->nilai);
        }
        if ($d->jenis === 'faktur_jual') {
            foreach (self::hppDariSuratJalan($d) as [$produk, $nilai]) {
                $tambah($produk->akunId('hpp'), $nilai);
                $tambah(Peta::id('barang_terkirim'), -$nilai);
            }
        }

        return MesinJurnal::tulis([
            'nomor' => $nomor, 'tanggal' => $d->tanggal, 'jenis' => 'hpp', 'keterangan' => ($d->jenis === 'surat_jalan' ? 'Barang terkirim ' : 'Harga pokok ').$d->nomor,
        ], array_values($baris), $d);
    }

    /** Harga pokok faktur yang barangnya sudah keluar lewat surat jalan, sebanding jumlah yang ditagih. */
    public static function hppDariSuratJalan(Dokumen $faktur): array
    {
        $hasil = [];
        foreach (DokumenBaris::with('asalBaris.dokumen', 'produk.kategori')->where('dokumen_id', $faktur->id)->whereNotNull('asal_baris_id')->get() as $b) {
            if ($b->asalBaris?->dokumen?->jenis !== 'surat_jalan') {
                continue;
            }
            $total = -(int) StokMutasi::where('sumber_type', 'Dokumen')->where('sumber_id', $b->asalBaris->dokumen_id)->where('baris_id', $b->asal_baris_id)->sum('nilai');
            if (! $total) {
                continue;
            }
            // Ditagih bertahap: pembulatan jatuh di faktur terakhir.
            $sebelum = (int) DokumenBaris::where('asal_baris_id', $b->asal_baris_id)->where('id', '<', $b->id)
                ->whereHas('dokumen', fn ($q) => $q->where('jenis', 'faktur_jual')->whereIn('status', Dokumen::SAH))->sum('qty');
            $semua = $b->asalBaris->qty;
            $nilai = Uang::kaliBagi($total, $sebelum + $b->qty, $semua) - Uang::kaliBagi($total, $sebelum, $semua);
            $hasil[] = [$b->produk, $nilai];
        }

        return $hasil;
    }

    private static function jurnalGerak(GerakStok $g, ?string $nomor): ?Jurnal
    {
        if ($g->jenis === 'pindah') {
            return null;
        }
        $baris = [];
        $lawan = 0;
        foreach (StokMutasi::with('produk.kategori')->where('sumber_type', 'GerakStok')->where('sumber_id', $g->id)->get() as $m) {
            $a = $m->produk->akunId('persediaan');
            $baris[$a] ??= ['akun_id' => $a, 'debit' => 0, 'kredit' => 0];
            $baris[$a]['debit'] += $m->nilai;
            $lawan -= $m->nilai;
        }
        $baris[] = ['akun_id' => $g->akun_id ?? Peta::id($g->jenis === 'produksi' ? 'biaya_produksi' : 'penyesuaian_stok'), 'debit' => $lawan, 'kredit' => 0];
        $label = ['penyesuaian' => 'Penyesuaian stok', 'opname' => 'Selisih stok opname', 'produksi' => 'Produksi', 'bongkar' => 'Bongkar rakitan', 'nilai' => 'Ubah nilai stok', 'saldo_awal' => 'Saldo awal stok'][$g->jenis];

        return MesinJurnal::tulis(['nomor' => $nomor, 'tanggal' => $g->tanggal, 'jenis' => 'persediaan', 'keterangan' => "{$label} {$g->nomor}"], array_values($baris), $g);
    }

    public static function daftarSeri(string|array|null $s): array
    {
        $x = is_array($s) ? $s : preg_split('/[\s,;]+/', (string) $s);
        $x = array_values(array_filter(array_map('trim', $x), fn ($v) => $v !== ''));
        if (count($x) !== count(array_unique($x))) {
            throw new GalatAkuntansi('Ada nomor seri yang ditulis dua kali.');
        }

        return $x;
    }

    /** Stok satu produk per gudang, sampai tanggal tertentu bila diisi. */
    public static function perGudang(int $produkId, ?string $sampai = null): array
    {
        return StokMutasi::where('produk_id', $produkId)->when($sampai, fn ($q) => $q->where('tanggal', '<=', $sampai))
            ->groupBy('gudang_id')->selectRaw('gudang_id, SUM(qty) jml')->pluck('jml', 'gudang_id')->map(fn ($x) => (int) $x)->all();
    }
}
