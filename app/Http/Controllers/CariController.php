<?php

namespace App\Http\Controllers;

use App\Akuntansi\Konteks;
use App\Models\Akun;
use App\Models\Dokumen;
use App\Models\Jurnal;
use App\Models\Kontak;
use App\Models\Pembayaran;
use App\Models\Produk;
use App\Support\Bahasa;
use Illuminate\Http\Request;

class CariController extends Dasar
{
    public function produk(Request $r)
    {
        $c = trim((string) $r->q);
        $hanyaAkun = $r->hanya === 'akun';
        // Nama akun bawaan tampil dalam bahasa pilihan, jadi harus bisa dicari dengan bahasa itu juga.
        $lain = $c && Bahasa::kini() !== 'id' ? Akun::pluck('nama', 'id')->filter(fn ($n) => mb_stripos(Bahasa::t($n), $c) !== false)->keys() : [];
        $hasil = $hanyaAkun ? [] : Produk::with('satuanLain')->where('aktif', true)
            ->when($r->boolean('kasir'), fn ($q) => $q->where('dijual', true))->when($r->boolean('stok'), fn ($q) => $q->where('jenis', 'barang'))
            ->when($r->sisi === 'jual', fn ($q) => $q->where('dijual', true))->when($r->sisi === 'beli', fn ($q) => $q->where('dibeli', true)->where('jenis', '!=', 'bundel'))
            ->when($c, fn ($q) => $q->where(fn ($x) => $x->where('nama', 'like', "%{$c}%")->orWhere('kode', 'like', "%{$c}%")->orWhere('varian', 'like', "%{$c}%")->orWhere('barcode', $c)->orWhereHas('satuanLain', fn ($s) => $s->where('barcode', $c))))
            ->orderBy('nama')->limit($r->boolean('kasir') ? 60 : 25)->get()->map(fn ($p) => self::barang($p))->all();
        if ($hanyaAkun || $r->boolean('akun') && ($c || count($hasil) < 8)) {
            foreach (Akun::where('aktif', true)->whereDoesntHave('anak')->whereNotIn('tipe', ['kas_bank'])->when($c, fn ($q) => $q->where(fn ($x) => $x->where('nama', 'like', "%{$c}%")->orWhere('kode', 'like', "{$c}%")->orWhereIn('id', $lain)))
                ->when(! $c, fn ($q) => $q->whereIn('tipe', $r->sisi === 'jual' ? ['pendapatan', 'pendapatan_lain'] : ['beban', 'aset_tetap']))->orderBy('kode')->limit($hanyaAkun ? 60 : 15)->get() as $a) {
                $hasil[] = ['id' => 'a'.$a->id, 'akun_id' => $a->id, 'jenis' => 'akun', 'nama' => $a->nama, 'label' => Bahasa::t(($hanyaAkun ? '' : 'Akun ').$a->namaLengkap())];
            }
        }

        return $hasil;
    }

    public static function barang(Produk $p): array
    {
        return [
            'id' => $p->id, 'jenis' => $p->jenis, 'kode' => $p->kode, 'barcode' => $p->barcode, 'nama' => $p->namaLengkap(), 'label' => $p->kode.' '.$p->namaLengkap(), 'satuan' => $p->satuan,
            'satuanAda' => [$p->satuan, ...$p->satuanLain->pluck('satuan')], 'harga_jual' => $p->harga_jual / 100, 'harga_beli' => $p->harga_beli / 100,
            'pajak_jual_id' => $p->pajak_jual_id, 'pajak_beli_id' => $p->pajak_beli_id, 'lacak' => $p->lacak, 'stok' => $p->berstok() ? $p->stok / 10000 : null,
        ];
    }

    public function harga(Request $r, int $id)
    {
        $p = Produk::with('satuanLain', 'hargaKhusus')->findOrFail($id);

        return ['harga' => $p->hargaUntuk($r->kontak_id ? Kontak::with('levelHarga')->find($r->kontak_id) : null, max(1, (int) round((float) $r->qty * 10000)), $r->satuan ?: null, $r->tanggal ?: null) / 100];
    }

    public function kontak(Request $r)
    {
        $c = trim((string) $r->q);

        return Kontak::where('aktif', true)->when(in_array($r->jenis, ['pelanggan', 'pemasok'], true), fn ($q) => $q->where($r->jenis, true))
            ->when($c, fn ($q) => $q->where(fn ($x) => $x->where('nama', 'like', "%{$c}%")->orWhere('kode', 'like', "%{$c}%")->orWhere('telepon', 'like', "%{$c}%")))
            ->orderBy('nama')->limit(25)->get()->map(fn ($k) => ['id' => $k->id, 'label' => $k->nama, 'termin' => $k->termin_hari, 'sales_id' => $k->sales_id]);
    }

    /** Pencarian menyeluruh di bilah atas. */
    public function semua(Request $r)
    {
        $c = trim((string) $r->q);
        if (mb_strlen($c) < 2) {
            return view('cari', ['q' => $c, 'hasil' => []]);
        }
        $like = "%{$c}%";
        $hasil = [];
        if (Konteks::boleh('penjualan.lihat') || Konteks::boleh('pembelian.lihat')) {
            $jenis = array_keys(array_filter(Dokumen::JENIS, fn ($j, $k) => Konteks::boleh(Dokumen::modul($k).'.lihat'), ARRAY_FILTER_USE_BOTH));
            foreach (Dokumen::with('kontak')->whereIn('jenis', $jenis)->where(fn ($q) => $q->where('nomor', 'like', $like)->orWhere('referensi', 'like', $like)->orWhereHas('kontak', fn ($k) => $k->where('nama', 'like', $like)))->latest('tanggal')->limit(20)->get() as $d) {
                $hasil['Dokumen'][] = ["/dokumen/{$d->id}", $d->info('label').' '.$d->nomor, $d->namaKontak().', '.$d->tanggal->translatedFormat('j M Y').', '.\App\Akuntansi\Uang::rp($d->total, $d->mata_uang)];
            }
        }
        if (Konteks::boleh('kontak.lihat')) {
            foreach (Kontak::where('nama', 'like', $like)->orWhere('telepon', 'like', $like)->limit(10)->get() as $k) {
                $hasil['Kontak'][] = ["/kontak/{$k->id}", $k->nama, trim("{$k->telepon} {$k->kota}")];
            }
        }
        if (Konteks::boleh('persediaan.lihat')) {
            foreach (Produk::where('nama', 'like', $like)->orWhere('kode', 'like', $like)->limit(10)->get() as $p) {
                $hasil['Produk'][] = ["/produk/{$p->id}", $p->namaLengkap(), $p->kode];
            }
        }
        if (Konteks::boleh('kas.lihat')) {
            foreach (Pembayaran::where('nomor', 'like', $like)->orWhere('referensi', 'like', $like)->limit(10)->get() as $p) {
                $hasil['Pembayaran'][] = ["/pembayaran/{$p->id}", $p->nomor, \App\Akuntansi\Uang::rp($p->jumlah, $p->mata_uang)];
            }
        }
        if (Konteks::boleh('akuntansi.lihat')) {
            foreach (Jurnal::whereNull('sumber_type')->where(fn ($q) => $q->where('nomor', 'like', $like)->orWhere('keterangan', 'like', $like))->limit(10)->get() as $j) {
                $hasil['Jurnal'][] = ["/jurnal/{$j->id}", $j->nomor, $j->keterangan];
            }
        }

        return view('cari', ['q' => $c, 'hasil' => $hasil]);
    }
}
