<?php

namespace App\Laporan;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinStok;
use App\Akuntansi\Uang;
use App\Models\Dokumen;
use App\Models\DokumenBaris;
use App\Models\Gudang;
use App\Models\Jurnal;
use App\Models\Kontak;
use App\Models\Pembayaran;
use App\Models\Produk;
use App\Models\StokLapis;
use App\Models\StokMutasi;
use App\Models\TargetPenjualan;
use Illuminate\Support\Facades\DB;

/** Laporan penjualan, pembelian, piutang, utang, dan persediaan. */
final class Dagang
{
    public function __construct(private Saringan $s) {}

    private function dok(array $jenis, bool $rentang = true)
    {
        $q = Dokumen::whereIn('jenis', $jenis)->whereIn('status', Dokumen::SAH);
        if ($rentang) {
            $q->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()]);
        }
        foreach (['kontak_id', 'sales_id', 'gudang_id'] as $k) {
            if ($v = $this->s->id($k)) {
                $q->where($k, $v);
            }
        }

        return $this->s->dimensi($q);
    }

    private static function dpp(Dokumen $d): int
    {
        return Uang::keDasar($d->dpp, $d->kurs);
    }

    /** Harga pokok per dokumen dari jurnalnya. */
    private function hppDok(iterable $id): array
    {
        return DB::table('jurnal_baris as b')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->join('akun as a', 'a.id', '=', 'b.akun_id')
            ->where('j.perusahaan_id', Konteks::id())->where('j.sumber_type', 'Dokumen')->where('j.jenis', 'hpp')->where('b.posting', true)->where('a.tipe', 'hpp')->whereIn('j.sumber_id', $id)
            ->groupBy('j.sumber_id')->selectRaw('j.sumber_id, SUM(b.debit - b.kredit) n')->pluck('n', 'sumber_id')->map(fn ($x) => (int) $x)->all();
    }

    public function daftarFaktur(string $sisi): Tabel
    {
        $jual = $sisi === 'jual';
        $t = new Tabel($jual ? 'Daftar faktur penjualan' : 'Daftar faktur pembelian dan biaya', $this->s->rentang());
        foreach (['Tanggal' => 'tanggal', 'Nomor' => 'teks', 'Kontak' => 'teks', 'Jatuh tempo' => 'tanggal', 'DPP' => 'uang', 'Pajak' => 'uang', 'Total' => 'uang', 'Sisa' => 'uang', 'Status' => 'teks'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $j = [0, 0, 0, 0];
        foreach ($this->dok($jual ? ['faktur_jual', 'retur_jual'] : ['faktur_beli', 'biaya', 'retur_beli'])->with('kontak')->orderBy('tanggal')->orderBy('id')->limit(10000)->get() as $d) {
            $f = str_starts_with($d->jenis, 'retur') ? -1 : 1;
            $n = [$f * self::dpp($d), $f * Uang::keDasar($d->pajak, $d->kurs), $f * $d->total_dasar, $f * ($d->total_dasar - $d->terbayar_dasar)];
            $t->baris([$d->tanggal->toDateString(), $d->nomor, $d->namaKontak(), $d->jatuh_tempo?->toDateString(), ...$n, $d->labelStatus()], "/dokumen/{$d->id}");
            $j = array_map(fn ($a, $b) => $a + $b, $j, $n);
        }
        $t->total(['Jumlah', null, null, null, ...$j, null]);

        return $t;
    }

    /** Ringkasan menurut kontak, produk, sales, kategori, atau kota. */
    public function per(string $sisi, string $menurut): Tabel
    {
        $jual = $sisi === 'jual';
        $label = ['kontak' => $jual ? 'pelanggan' : 'pemasok', 'produk' => 'produk', 'sales' => 'tenaga penjual', 'kategori' => 'kategori produk', 'bulan' => 'bulan'][$menurut];
        $t = new Tabel(($jual ? 'Penjualan' : 'Pembelian')." per {$label}", $this->s->rentang());
        $faktur = $jual ? 'faktur_jual' : 'faktur_beli';
        $retur = $jual ? 'retur_jual' : 'retur_beli';
        $isi = [];
        if (in_array($menurut, ['produk', 'kategori'], true)) {
            $baris = DokumenBaris::with('dokumen', 'produk.kategori')->whereIn('dokumen_id', $this->dok([$faktur, $retur])->select('id'))->whereNotNull('produk_id')->get();
            $hpp = $jual ? self::hppBaris($baris) : [];
            foreach ($baris as $b) {
                $f = $b->dokumen->jenis === $retur ? -1 : 1;
                $k = $menurut === 'produk' ? $b->produk->kode.' '.$b->produk->namaLengkap() : ($b->produk->kategori?->nama ?? 'Tanpa kategori');
                $isi[$k] ??= [0, 0, 0, $menurut === 'produk' ? "/produk/{$b->produk_id}" : null];
                $isi[$k][0] += $f * Uang::kaliBagi($b->qty, $b->konversi, 10000);
                $isi[$k][1] += $f * Uang::keDasar($b->dpp, $b->dokumen->kurs);
                $isi[$k][2] += $hpp[$b->id] ?? 0;
            }
            $t->kolom(ucfirst($label))->kolom('Jumlah', 'qty');
        } else {
            $dok = $this->dok([$faktur, $retur])->with('kontak', 'sales')->get();
            $hpp = $jual ? $this->hppDok($dok->pluck('id')) : [];
            foreach ($dok as $d) {
                $f = $d->jenis === $retur ? -1 : 1;
                $k = match ($menurut) { 'kontak' => $d->namaKontak(), 'bulan' => $d->tanggal->format('Y-m'), default => $d->sales?->nama ?? 'Tanpa tenaga penjual' };
                $isi[$k] ??= [0, 0, 0, $menurut === 'kontak' && $d->kontak_id ? "/kontak/{$d->kontak_id}" : null];
                $isi[$k][0] += $f > 0 ? 1 : 0;
                $isi[$k][1] += $f * self::dpp($d);
                $isi[$k][2] += $hpp[$d->id] ?? 0;
            }
            $t->kolom(ucfirst($label))->kolom('Faktur', 'bulat');
        }
        $menurut === 'bulan' ? ksort($isi) : uasort($isi, fn ($a, $b) => $b[1] <=> $a[1]);
        $t->kolom($jual ? 'Penjualan bersih' : 'Pembelian bersih', 'uang');
        if ($jual) {
            $t->kolom('Harga pokok', 'uang')->kolom('Laba kotor', 'uang')->kolom('Margin', 'persen');
        }
        $j = [0, 0, 0];
        foreach ($isi as $k => [$q, $n, $h, $url]) {
            $t->baris([$menurut === 'bulan' ? \Illuminate\Support\Carbon::parse($k.'-01')->translatedFormat('F Y') : $k, $q, $n, ...($jual ? [$h, $n - $h, $n ? Uang::kaliBagi($n - $h, 1000000, $n) : null] : [])], $url);
            $j = [$j[0] + $q, $j[1] + $n, $j[2] + $h];
        }
        $t->total(['Jumlah', $j[0], $j[1], ...($jual ? [$j[2], $j[1] - $j[2], $j[1] ? Uang::kaliBagi($j[1] - $j[2], 1000000, $j[1]) : null] : [])]);
        $atas = $menurut === 'bulan' ? $isi : array_slice($isi, 0, 8, true);
        $t->grafik = ['jenis' => $menurut === 'bulan' ? 'batang' : 'mendatar', 'label' => array_map('strval', array_keys($atas)), 'seri' => ['Nilai' => array_column($atas, 1)]];

        return $t;
    }

    /** Harga pokok per baris faktur, dari mutasi stok atau surat jalan asalnya. */
    public static function hppBaris($baris): array
    {
        $hasil = StokMutasi::where('sumber_type', 'Dokumen')->whereIn('baris_id', $baris->pluck('id'))->groupBy('baris_id')->selectRaw('baris_id, -SUM(nilai) n')->pluck('n', 'baris_id')->map(fn ($x) => (int) $x)->all();
        foreach ($baris->filter(fn ($b) => $b->asal_baris_id && ! isset($hasil[$b->id])) as $b) {
            $a = $b->asalBaris;
            $n = -(int) StokMutasi::where('sumber_type', 'Dokumen')->where('baris_id', $b->asal_baris_id)->where('jenis', 'pengiriman')->sum('nilai');
            if ($n && $a) {
                $hasil[$b->id] = Uang::kaliBagi($n, $b->qty, $a->qty);
            }
        }

        return $hasil;
    }

    public function labaFaktur(): Tabel
    {
        $t = new Tabel('Laba per faktur', $this->s->rentang());
        foreach (['Tanggal' => 'tanggal', 'Nomor' => 'teks', 'Pelanggan' => 'teks', 'Penjualan' => 'uang', 'Harga pokok' => 'uang', 'Laba kotor' => 'uang', 'Margin' => 'persen'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $dok = $this->dok(['faktur_jual'])->with('kontak')->orderBy('tanggal')->get();
        $hpp = $this->hppDok($dok->pluck('id'));
        $j = [0, 0];
        foreach ($dok as $d) {
            $n = self::dpp($d);
            $h = $hpp[$d->id] ?? 0;
            $t->baris([$d->tanggal->toDateString(), $d->nomor, $d->namaKontak(), $n, $h, $n - $h, $n ? Uang::kaliBagi($n - $h, 1000000, $n) : null], "/dokumen/{$d->id}");
            $j = [$j[0] + $n, $j[1] + $h];
        }
        $t->total(['Jumlah', null, null, $j[0], $j[1], $j[0] - $j[1], $j[0] ? Uang::kaliBagi($j[0] - $j[1], 1000000, $j[0]) : null]);

        return $t;
    }

    public function umur(string $sisi): Tabel
    {
        $jual = $sisi === 'jual';
        $t = new Tabel($jual ? 'Umur piutang' : 'Umur utang', 'Per '.$this->s->sampai->translatedFormat('j F Y'));
        foreach (['Kontak' => 'teks', 'Belum tempo' => 'uang', '1-30 hari' => 'uang', '31-60 hari' => 'uang', '61-90 hari' => 'uang', 'Lebih 90 hari' => 'uang', 'Jumlah' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $isi = [];
        foreach (self::terbuka($sisi, $this->s->sampai->toDateString(), $this->s) as [$d, $sisa]) {
            $hari = $d->jatuh_tempo ? (int) $d->jatuh_tempo->diffInDays($this->s->sampai, false) : 0;
            $i = $hari <= 0 ? 0 : min(4, intdiv($hari - 1, 30) + 1);
            $k = $d->kontak_id ?? 0;
            $isi[$k] ??= [$d->namaKontak(), array_fill(0, 6, 0)];
            $isi[$k][1][$i] += $sisa;
            $isi[$k][1][5] += $sisa;
        }
        uasort($isi, fn ($a, $b) => $b[1][5] <=> $a[1][5]);
        $j = array_fill(0, 6, 0);
        foreach ($isi as $id => [$nama, $n]) {
            $t->baris([$nama, ...$n], $id ? "/laporan/kartu_kontak?kontak_id={$id}&sisi={$sisi}" : null);
            $j = array_map(fn ($a, $b) => $a + $b, $j, $n);
        }
        $t->total(['Jumlah', ...$j]);
        $t->grafik = ['jenis' => 'batang', 'label' => array_column(array_slice($t->kolom, 1, 5), 0), 'seri' => [$jual ? 'Piutang' : 'Utang' => array_slice($j, 0, 5)]];

        return $t;
    }

    /** Dokumen dengan sisa pada tanggal tertentu, termasuk yang baru lunas setelahnya. */
    public static function terbuka(string $sisi, string $per, ?Saringan $s = null): array
    {
        $jenis = $sisi === 'jual' ? ['faktur_jual', 'retur_jual'] : ['faktur_beli', 'biaya', 'retur_beli'];
        $q = Dokumen::with('kontak')->whereIn('jenis', $jenis)->whereIn('status', Dokumen::SAH)->whereNull('akun_kas_id')->where('tanggal', '<=', $per)->when($s?->id('kontak_id'), fn ($x, $k) => $x->where('kontak_id', $k));
        $s?->dimensi($q);
        $bayar = DB::table('pembayaran_alokasi as a')->join('pembayaran as p', 'p.id', '=', 'a.pembayaran_id')->where('p.perusahaan_id', Konteks::id())->where('p.status', 'posting')->where('p.tanggal', '<=', $per)
            ->groupBy('a.dokumen_id')->selectRaw('a.dokumen_id, SUM(a.nilai_dasar) n')->pluck('n', 'dokumen_id');
        $hasil = [];
        foreach ($q->orderBy('tanggal')->get() as $d) {
            $sisa = $d->total_dasar - (int) ($bayar[$d->id] ?? 0);
            if ($sisa) {
                $hasil[] = [$d, str_starts_with($d->jenis, 'retur') ? -$sisa : $sisa];
            }
        }

        return $hasil;
    }

    /** Kartu piutang atau utang per kontak; juga dipakai sebagai surat rekening pelanggan. */
    public function kartuKontak(): Tabel
    {
        $jual = $this->s->get('sisi', 'jual') === 'jual';
        $kontak = $this->s->id('kontak_id') ? Kontak::find($this->s->id('kontak_id')) : null;
        $t = new Tabel($jual ? 'Kartu piutang' : 'Kartu utang', ($kontak ? $kontak->nama.', ' : '').$this->s->rentang());
        foreach (['Tanggal' => 'tanggal', 'Nomor' => 'teks', 'Uraian' => 'teks', 'Tagihan' => 'uang', 'Pembayaran' => 'uang', 'Saldo' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        if (! $kontak) {
            return $t->catatan('Pilih kontak untuk melihat kartunya.');
        }
        $jenis = $jual ? ['faktur_jual', 'retur_jual'] : ['faktur_beli', 'biaya', 'retur_beli'];
        $isi = [];
        foreach (Dokumen::whereIn('jenis', $jenis)->whereIn('status', Dokumen::SAH)->whereNull('akun_kas_id')->where('kontak_id', $kontak->id)->where('tanggal', '<=', $this->s->sampai->toDateString())->get() as $d) {
            $retur = str_starts_with($d->jenis, 'retur');
            $isi[] = [$d->tanggal->toDateString(), 0, $d->nomor, $d->info('label'), $retur ? 0 : $d->total_dasar, $retur ? $d->total_dasar : 0, "/dokumen/{$d->id}"];
        }
        foreach (Pembayaran::with('alokasi.dokumen')->where('kontak_id', $kontak->id)->where('arah', $jual ? 'terima' : 'bayar')->where('status', 'posting')->where('metode', '!=', 'nota')->where('tanggal', '<=', $this->s->sampai->toDateString())->get() as $p) {
            $n = $p->alokasi->sum(fn ($a) => str_starts_with($a->dokumen->jenis, 'retur') ? -$a->nilai_dasar : $a->nilai_dasar);
            $isi[] = [$p->tanggal->toDateString(), 1, $p->nomor, Pembayaran::METODE[$p->metode] ?? $p->metode, 0, $n, "/pembayaran/{$p->id}"];
        }
        usort($isi, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $saldo = 0;
        $dari = $this->s->dari->toDateString();
        foreach ($isi as $x) {
            if ($x[0] < $dari) {
                $saldo += $x[4] - $x[5];
            }
        }
        $t->baris([null, null, 'Saldo awal', null, null, $saldo], null, 0, 'sub');
        $j = [0, 0];
        foreach ($isi as [$tgl, , $no, $ur, $a, $b, $url]) {
            if ($tgl >= $dari) {
                $saldo += $a - $b;
                $j = [$j[0] + $a, $j[1] + $b];
                $t->baris([$tgl, $no, $ur, $a ?: null, $b ?: null, $saldo], $url);
            }
        }
        $t->total(['Jumlah', null, null, $j[0], $j[1], $saldo]);

        return $t;
    }

    public function komisi(): Tabel
    {
        $t = new Tabel('Komisi penjualan', $this->s->rentang());
        $t->kolom('Tenaga penjual')->kolom('Penjualan', 'uang')->kolom('Laba kotor', 'uang')->kolom('Sudah dibayar pelanggan', 'uang')->kolom('Tarif', 'persen')->kolom('Komisi', 'uang')->kolom('Target', 'uang')->kolom('Tercapai', 'persen');
        $dasar = Konteks::perusahaan()->setelan('komisi_dasar', 'penjualan');
        $dok = $this->dok(['faktur_jual', 'retur_jual'])->whereNotNull('sales_id')->with('sales')->get();
        $hpp = $this->hppDok($dok->pluck('id'));
        $target = TargetPenjualan::whereRaw('tahun * 100 + bulan BETWEEN ? AND ?', [$this->s->dari->format('Ym'), $this->s->sampai->format('Ym')])->groupBy('sales_id')->selectRaw('sales_id, SUM(jumlah) j')->pluck('j', 'sales_id');
        $j = [0, 0, 0, 0];
        foreach ($dok->groupBy('sales_id') as $id => $g) {
            $f = fn ($d) => $d->jenis === 'retur_jual' ? -1 : 1;
            $jual = $g->sum(fn ($d) => $f($d) * self::dpp($d));
            $laba = $jual - $g->sum(fn ($d) => $hpp[$d->id] ?? 0);
            $lunas = $g->sum(fn ($d) => $f($d) * ($d->total ? Uang::kaliBagi(self::dpp($d), $d->terbayar, $d->total) : 0));
            $tarif = $g->first()->sales?->komisi_persen ?? 0;
            $n = Uang::persen(['penjualan' => $jual, 'laba' => $laba, 'terbayar' => $lunas][$dasar] ?? $jual, $tarif);
            $tg = (int) ($target[$id] ?? 0);
            $t->baris([$g->first()->sales?->nama ?? '-', $jual, $laba, $lunas, $tarif, $n, $tg ?: null, $tg ? Uang::kaliBagi($jual, 1000000, $tg) : null]);
            $j = [$j[0] + $jual, $j[1] + $laba, $j[2] + $lunas, $j[3] + $n];
        }
        $t->total(['Jumlah', $j[0], $j[1], $j[2], null, $j[3], null, null]);
        $t->catatan('Komisi dihitung dari '.['penjualan' => 'nilai penjualan', 'laba' => 'laba kotor', 'terbayar' => 'penjualan yang sudah dibayar'][$dasar].'. Ubah di Pengaturan, Penjualan.');

        return $t;
    }

    public function pesananTerbuka(string $sisi): Tabel
    {
        $t = new Tabel($sisi === 'jual' ? 'Pesanan penjualan yang belum selesai' : 'Pesanan pembelian yang belum selesai', 'Per '.today()->translatedFormat('j F Y'));
        foreach (['Tanggal' => 'tanggal', 'Nomor' => 'teks', 'Kontak' => 'teks', 'Barang' => 'teks', 'Dipesan' => 'qty', $sisi === 'jual' ? 'Terkirim' : 'Diterima' => 'qty', 'Ditagih' => 'qty', 'Sisa' => 'qty'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        foreach (Dokumen::with('baris', 'kontak')->where('jenis', $sisi === 'jual' ? 'pesanan_jual' : 'pesanan_beli')->whereIn('status', Dokumen::TERBUKA)->orderBy('tanggal')->get() as $d) {
            foreach ($d->baris as $b) {
                if ($b->qty_terpenuhi < $b->qty || $b->qty_ditagih < $b->qty) {
                    $t->baris([$d->tanggal->toDateString(), $d->nomor, $d->namaKontak(), $b->deskripsi, $b->qty, $b->qty_terpenuhi, $b->qty_ditagih, $b->qty - $b->qty_terpenuhi], "/dokumen/{$d->id}");
                }
            }
        }

        return $t;
    }

    public function pembayaran(): Tabel
    {
        $t = new Tabel('Daftar pembayaran', $this->s->rentang());
        foreach (['Tanggal' => 'tanggal', 'Nomor' => 'teks', 'Arah' => 'teks', 'Kontak' => 'teks', 'Cara' => 'teks', 'Akun' => 'teks', 'Masuk' => 'uang', 'Keluar' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $j = [0, 0];
        foreach (Pembayaran::with('kontak', 'akunKas')->where('status', 'posting')->where('metode', '!=', 'nota')->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()])->when($this->s->id('kontak_id'), fn ($q, $k) => $q->where('kontak_id', $k))->orderBy('tanggal')->get() as $p) {
            $n = Uang::keDasar($p->jumlah, $p->kurs) * ($p->arah === 'terima' ? 1 : -1);
            $t->baris([$p->tanggal->toDateString(), $p->nomor, $p->arah === 'terima' ? 'Terima' : 'Bayar', $p->kontak?->nama, Pembayaran::METODE[$p->metode] ?? $p->metode, $p->akunKas?->nama, max($n, 0) ?: null, max(-$n, 0) ?: null], "/pembayaran/{$p->id}");
            $j = [$j[0] + max($n, 0), $j[1] + max(-$n, 0)];
        }
        $t->total(['Jumlah', null, null, null, null, null, ...$j]);

        return $t;
    }

    // ---------- Persediaan ----------

    public function nilaiStok(): Tabel
    {
        $t = new Tabel('Nilai persediaan', 'Per '.$this->s->sampai->translatedFormat('j F Y'));
        $gudang = Gudang::orderBy('id')->get();
        $t->kolom('Kode')->kolom('Barang')->kolom('Satuan');
        foreach ($gudang as $g) {
            $t->kolom($g->nama, 'qty');
        }
        $t->kolom('Jumlah', 'qty')->kolom('Harga pokok', 'uang')->kolom('Nilai', 'uang');
        $m = StokMutasi::where('tanggal', '<=', $this->s->sampai->toDateString())->groupBy('produk_id', 'gudang_id')->selectRaw('produk_id, gudang_id, SUM(qty) q, SUM(nilai) n')->get()->groupBy('produk_id');
        $total = 0;
        foreach (Produk::where('jenis', 'barang')->when($this->s->id('kategori_id'), fn ($q, $k) => $q->where('kategori_id', $k))->orderBy('kode')->get() as $p) {
            $x = $m[$p->id] ?? collect();
            $q = (int) $x->sum('q');
            $n = (int) $x->sum('n');
            if (! $q && ! $n && ! $this->s->get('nol')) {
                continue;
            }
            $t->baris([$p->kode, $p->namaLengkap(), $p->satuan, ...$gudang->map(fn ($g) => (int) ($x->firstWhere('gudang_id', $g->id)->q ?? 0) ?: null), $q, $q > 0 ? Uang::kaliBagi($n, 10000, $q) : null, $n], "/laporan/kartu_stok?produk_id={$p->id}");
            $total += $n;
        }
        $t->total(['Jumlah', null, null, ...$gudang->map(fn () => null), null, null, $total]);

        return $t;
    }

    public function kartuStok(): Tabel
    {
        $p = $this->s->id('produk_id') ? Produk::find($this->s->id('produk_id')) : null;
        $t = new Tabel('Kartu stok', ($p ? $p->kode.' '.$p->namaLengkap().', ' : '').$this->s->rentang());
        foreach (['Tanggal' => 'tanggal', 'Jenis' => 'teks', 'Dokumen' => 'teks', 'Gudang' => 'teks', 'Batch atau seri' => 'teks', 'Masuk' => 'qty', 'Keluar' => 'qty', 'Saldo' => 'qty', 'Nilai' => 'uang', 'Saldo nilai' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        if (! $p) {
            return $t->catatan('Pilih barang untuk melihat kartunya.');
        }
        $q = StokMutasi::with('gudang')->where('produk_id', $p->id)->when($this->s->id('gudang_id'), fn ($x, $g) => $x->where('gudang_id', $g));
        $awal = (clone $q)->where('tanggal', '<', $this->s->dari->toDateString())->selectRaw('SUM(qty) q, SUM(nilai) n')->first();
        [$sq, $sn] = [(int) $awal->q, (int) $awal->n];
        $t->baris([null, 'Saldo awal', null, null, null, null, null, $sq, null, $sn], null, 0, 'sub');
        $nomor = fn ($m) => $m->sumber_type === 'Dokumen' ? Dokumen::find($m->sumber_id)?->nomor : \App\Models\GerakStok::find($m->sumber_id)?->nomor;
        foreach ($q->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()])->orderBy('tanggal')->orderByDesc('tetap')->orderBy('id')->get() as $m) {
            $sq += $m->qty;
            $sn += $m->nilai;
            $t->baris([$m->tanggal->toDateString(), ucfirst(str_replace('_', ' ', $m->jenis)), $nomor($m), $m->gudang->nama, $m->batch ?? $m->seri, $m->qty > 0 ? $m->qty : null, $m->qty < 0 ? -$m->qty : null, $sq, $m->nilai, $sn],
                $m->sumber_type === 'Dokumen' ? "/dokumen/{$m->sumber_id}" : "/gerak-stok/{$m->sumber_id}");
        }

        return $t;
    }

    public function mutasiStok(): Tabel
    {
        $t = new Tabel('Ringkasan mutasi stok', $this->s->rentang());
        foreach (['Barang' => 'teks', 'Awal' => 'qty', 'Masuk' => 'qty', 'Keluar' => 'qty', 'Akhir' => 'qty', 'Nilai awal' => 'uang', 'Nilai masuk' => 'uang', 'Nilai keluar' => 'uang', 'Nilai akhir' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $d = $this->s->dari->toDateString();
        $q = StokMutasi::with('produk')->where('tanggal', '<=', $this->s->sampai->toDateString())->when($this->s->id('gudang_id'), fn ($x, $g) => $x->where('gudang_id', $g))->groupBy('produk_id')->selectRaw(
            'produk_id, SUM(CASE WHEN tanggal < ? THEN qty ELSE 0 END) qa, SUM(CASE WHEN tanggal >= ? AND qty > 0 THEN qty ELSE 0 END) qm, SUM(CASE WHEN tanggal >= ? AND qty < 0 THEN -qty ELSE 0 END) qk,
             SUM(CASE WHEN tanggal < ? THEN nilai ELSE 0 END) na, SUM(CASE WHEN tanggal >= ? AND qty >= 0 THEN nilai ELSE 0 END) nm, SUM(CASE WHEN tanggal >= ? AND qty < 0 THEN -nilai ELSE 0 END) nk', array_fill(0, 6, $d));
        $j = [0, 0, 0, 0];
        foreach ($q->get()->sortBy('produk.kode') as $m) {
            $n = [(int) $m->na, (int) $m->nm, (int) $m->nk, $m->na + $m->nm - $m->nk];
            $t->baris([$m->produk->kode.' '.$m->produk->namaLengkap(), (int) $m->qa, (int) $m->qm, (int) $m->qk, $m->qa + $m->qm - $m->qk, ...$n], "/laporan/kartu_stok?produk_id={$m->produk_id}");
            $j = array_map(fn ($a, $b) => $a + $b, $j, $n);
        }
        $t->total(['Jumlah', null, null, null, null, ...$j]);

        return $t;
    }

    public function stokMinimum(): Tabel
    {
        $t = new Tabel('Barang yang perlu dipesan', 'Per '.today()->translatedFormat('j F Y'));
        $t->kolom('Barang')->kolom('Stok', 'qty')->kolom('Sedang dipesan', 'qty')->kolom('Batas minimum', 'qty')->kolom('Terjual 30 hari', 'qty')->kolom('Saran pesan', 'qty')->kolom('Pemasok');
        foreach (self::perluPesan() as [$p, $datang, $laku, $saran]) {
            $t->baris([$p->kode.' '.$p->namaLengkap(), $p->stok, $datang, $p->stok_minimum, $laku, $saran, Kontak::find($p->pemasok_id)?->nama], "/produk/{$p->id}");
        }

        return $t;
    }

    public static function perluPesan(): array
    {
        $datang = DokumenBaris::whereHas('dokumen', fn ($q) => $q->where('jenis', 'pesanan_beli')->whereIn('status', Dokumen::TERBUKA))->whereNotNull('produk_id')->get()->groupBy('produk_id')->map(fn ($g) => $g->sum(fn ($b) => Uang::kaliBagi($b->qty - $b->qty_terpenuhi, $b->konversi, 10000)));
        $laku = StokMutasi::whereIn('jenis', ['penjualan', 'pengiriman'])->where('tanggal', '>=', today()->subDays(30)->toDateString())->groupBy('produk_id')->selectRaw('produk_id, -SUM(qty) q')->pluck('q', 'produk_id');
        $hasil = [];
        foreach (Produk::where('jenis', 'barang')->where('aktif', true)->where('stok_minimum', '>', 0)->whereColumn('stok', '<=', 'stok_minimum')->orderBy('kode')->get() as $p) {
            $d = (int) ($datang[$p->id] ?? 0);
            if ($p->stok + $d > $p->stok_minimum) {
                continue;
            }
            $l = (int) ($laku[$p->id] ?? 0);
            $hasil[] = [$p, $d, $l, max($p->jumlah_pesan, $p->stok_minimum * 2 - $p->stok - $d, $l - $p->stok - $d)];
        }

        return $hasil;
    }

    public function kedaluwarsa(): Tabel
    {
        $t = new Tabel('Batch dan kedaluwarsa', 'Per '.today()->translatedFormat('j F Y'));
        $t->kolom('Barang')->kolom('Batch')->kolom('Gudang')->kolom('Kedaluwarsa', 'tanggal')->kolom('Sisa hari', 'bulat')->kolom('Sisa', 'qty')->kolom('Keadaan');
        $gudang = Gudang::pluck('nama', 'id');
        $produk = Produk::where('lacak', 'batch')->get()->keyBy('id');
        foreach (StokLapis::whereIn('produk_id', $produk->keys())->where('qty_sisa', '>', 0)->whereNotNull('kedaluwarsa')->orderBy('kedaluwarsa')->get() as $l) {
            $h = (int) today()->diffInDays($l->kedaluwarsa, false);
            $t->baris([$produk[$l->produk_id]->namaLengkap(), $l->batch, $gudang[$l->gudang_id], $l->kedaluwarsa->toDateString(), $h, $l->qty_sisa, $h < 0 ? 'Kedaluwarsa' : ($h <= 30 ? 'Segera habis masa' : 'Aman')], "/produk/{$l->produk_id}");
        }

        return $t;
    }

    /** Analisis ABC dan perputaran stok. */
    public function analisisStok(): Tabel
    {
        $t = new Tabel('Analisis ABC dan perputaran stok', $this->s->rentang());
        $t->kolom('Barang')->kolom('Kelas')->kolom('Terjual', 'qty')->kolom('Harga pokok terjual', 'uang')->kolom('Porsi kumulatif', 'persen')->kolom('Nilai stok', 'uang')->kolom('Perputaran setahun', 'teks')->kolom('Umur stok', 'teks');
        $hari = $this->s->dari->diffInDays($this->s->sampai) + 1;
        $laku = StokMutasi::whereIn('jenis', ['penjualan', 'pengiriman', 'retur_jual'])->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()])->groupBy('produk_id')->selectRaw('produk_id, -SUM(qty) q, -SUM(nilai) n')->get()->keyBy('produk_id');
        $total = max(1, (int) $laku->sum('n'));
        $kum = 0;
        $umur = StokLapis::where('qty_sisa', '>', 0)->get()->groupBy('produk_id')->map(fn ($g) => $g->sum(fn ($l) => $l->tanggal->diffInDays(today()) * $l->qty_sisa) / max(1, $g->sum('qty_sisa')));
        foreach (Produk::where('jenis', 'barang')->get()->sortByDesc(fn ($p) => (int) ($laku[$p->id]->n ?? 0)) as $p) {
            $n = (int) ($laku[$p->id]->n ?? 0);
            if (! $n && ! $p->stok) {
                continue;
            }
            $kelas = $n <= 0 ? 'Tidak laku' : ($kum < $total * 0.8 ? 'A' : ($kum < $total * 0.95 ? 'B' : 'C'));
            $kum += $n;
            $t->baris([$p->kode.' '.$p->namaLengkap(), $kelas, (int) ($laku[$p->id]->q ?? 0), $n, Uang::kaliBagi($kum, 1000000, $total), $p->nilai_stok,
                $p->nilai_stok > 0 ? number_format($n / $p->nilai_stok * 365 / $hari, 1, ',', '.').' kali' : '-', isset($umur[$p->id]) ? round($umur[$p->id]).' hari' : '-'], "/produk/{$p->id}");
        }
        $t->catatan('Kelas A mengisi 80% pertama harga pokok terjual, B 15% berikutnya, C sisanya.');

        return $t;
    }

    public function konsinyasi(): Tabel
    {
        $t = new Tabel('Barang titipan (konsinyasi)', 'Per '.today()->translatedFormat('j F Y'));
        $t->kolom('Tempat titip')->kolom('Barang')->kolom('Sisa', 'qty')->kolom('Nilai pokok', 'uang');
        foreach (Gudang::where('jenis', 'konsinyasi')->get() as $g) {
            foreach (StokMutasi::with('produk')->where('gudang_id', $g->id)->groupBy('produk_id')->selectRaw('produk_id, SUM(qty) q')->havingRaw('SUM(qty) <> 0')->get() as $m) {
                $t->baris([$g->nama, $m->produk->kode.' '.$m->produk->namaLengkap(), (int) $m->q, Uang::kaliQty($m->produk->hppRata(), (int) $m->q)]);
            }
        }
        $t->catatan('Pindahkan barang ke gudang berjenis konsinyasi saat dititipkan. Saat laku, buat faktur dari gudang itu.');

        return $t;
    }

    public function biaya(): Tabel
    {
        $t = new Tabel('Biaya per akun dan pemasok', $this->s->rentang());
        $t->kolom('Akun')->kolom('Pemasok')->kolom('Jumlah', 'uang');
        $j = 0;
        $isi = DB::table('jurnal_baris as b')->join('akun as a', 'a.id', '=', 'b.akun_id')->leftJoin('kontak as k', 'k.id', '=', 'b.kontak_id')->where('b.perusahaan_id', Konteks::id())->where('b.posting', true)
            ->whereBetween('b.tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()])->whereIn('a.tipe', ['beban', 'beban_lain'])
            ->whereNotIn('b.jurnal_id', fn ($q) => $q->select('id')->from('jurnal')->where('jenis', 'penutup')->where('perusahaan_id', Konteks::id()))
            ->groupBy('a.id', 'a.kode', 'a.nama', 'k.nama')->selectRaw('a.id, a.kode, a.nama, k.nama as pemasok, SUM(b.debit - b.kredit) n')->orderBy('a.kode')->orderByDesc('n')->get();
        foreach ($isi->groupBy('kode') as $g) {
            $t->judul($g[0]->kode.' '.$g[0]->nama);
            foreach ($g as $x) {
                $t->baris([null, $x->pemasok ?? 'Tanpa pemasok', (int) $x->n], "/laporan/buku_besar?akun_id={$x->id}&dari={$this->s->dari->toDateString()}&sampai={$this->s->sampai->toDateString()}", 1);
            }
            $t->sub(['Jumlah', null, (int) $g->sum('n')]);
            $j += (int) $g->sum('n');
        }
        $t->total(['Jumlah biaya', null, $j]);

        return $t;
    }
}
