<?php

namespace App\Support;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\Peta;
use App\Akuntansi\Uang;
use App\Models\Dokumen;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\Produk;
use App\Models\StokMutasi;
use Illuminate\Support\Facades\DB;

/** Mencocokkan buku pembantu dengan buku besar, supaya selisih ketahuan sebelum tutup buku. */
final class Pemeriksa
{
    /** @return array<int,array{0:string,1:bool,2:string,3:?string}> judul, beres, penjelasan, tautan */
    public static function jalankan(): array
    {
        $h = [];
        $pincang = JurnalBaris::where('posting', true)->select('jurnal_id')->groupBy('jurnal_id')->havingRaw('SUM(debit) <> SUM(kredit)')->pluck('jurnal_id');
        $h[] = ['Semua jurnal seimbang', $pincang->isEmpty(), $pincang->isEmpty() ? Jurnal::where('status', 'posting')->count().' jurnal diperiksa.' : $pincang->count().' jurnal debit dan kreditnya beda.', $pincang->isEmpty() ? null : '/jurnal/'.$pincang[0]];

        foreach (['piutang' => [['faktur_jual'], ['retur_jual'], 1, 'Piutang usaha'], 'utang' => [['faktur_beli', 'biaya'], ['retur_beli'], -1, 'Utang usaha']] as $k => [$f, $n, $t, $nama]) {
            $q = fn (array $j) => (int) Dokumen::whereIn('jenis', $j)->whereIn('status', Dokumen::TERBUKA)->sum(DB::raw('total_dasar - terbayar_dasar'));
            $rinci = $q($f) - $q($n);
            $buku = $t * MesinJurnal::saldo(Peta::id($k));
            $h[] = ["{$nama} sama dengan tagihan terbuka", $rinci === $buku, $rinci === $buku ? Uang::rp($buku).'.' : 'Buku besar '.Uang::rp($buku).', tagihan terbuka '.Uang::rp($rinci).'. Biasanya karena ada jurnal umum yang langsung memakai akun ini.', '/laporan/'.($k === 'piutang' ? 'umur_piutang' : 'umur_utang')];
        }
        $stok = (int) StokMutasi::sum('nilai');
        $akun = Produk::with('kategori')->where('jenis', 'barang')->get()->toBase()->map(fn ($p) => $p->akunId('persediaan'))->push(Peta::id('persediaan'))->unique();
        $buku = $akun->sum(fn ($a) => MesinJurnal::saldo($a));
        $h[] = ['Nilai stok sama dengan akun persediaan', $stok === $buku, $stok === $buku ? Uang::rp($stok).'.' : 'Buku besar '.Uang::rp($buku).', kartu stok '.Uang::rp($stok).'.', '/laporan/nilai_stok'];
        $beda = 0;
        $mutasi = StokMutasi::groupBy('produk_id')->select('produk_id', DB::raw('SUM(qty) q'), DB::raw('SUM(nilai) n'))->get()->keyBy('produk_id');
        foreach (Produk::where('jenis', 'barang')->get(['id', 'stok', 'nilai_stok', 'perusahaan_id']) as $p) {
            $m = $mutasi[$p->id] ?? null;
            $beda += (int) ($m?->q ?? 0) !== $p->stok || (int) ($m?->n ?? 0) !== $p->nilai_stok ? 1 : 0;
        }
        $h[] = ['Stok tiap produk sama dengan kartunya', $beda === 0, $beda ? "{$beda} produk berbeda. Jalankan hitung ulang stok." : 'Tidak ada selisih.', $beda ? '/stok/hitung-ulang' : null];
        $minus = Produk::where('jenis', 'barang')->where('stok', '<', 0)->count();
        $h[] = ['Tidak ada stok minus', $minus === 0, $minus ? "{$minus} produk stoknya minus. Catat penerimaan yang tertinggal." : 'Semua stok nol atau lebih.', $minus ? '/laporan/nilai_stok' : null];
        $kas = \App\Models\Akun::kas()->whereDoesntHave('anak')->get()->filter(fn ($a) => MesinJurnal::saldo($a->id) < 0);
        $h[] = ['Tidak ada kas minus', $kas->isEmpty(), $kas->isEmpty() ? 'Semua saldo kas dan bank nol atau lebih.' : $kas->map->namaLengkap()->join(', ').' bersaldo minus.', $kas->isEmpty() ? null : '/kas'];
        $awal = MesinJurnal::saldo(Peta::id('saldo_awal'));
        $h[] = ['Penyeimbang saldo awal sudah nol', $awal === 0, $awal === 0 ? 'Saldo awal seimbang.' : 'Masih '.Uang::rp(abs($awal)).'. Lengkapi saldo awal, atau pindahkan sisanya ke modal.', $awal === 0 ? null : '/saldo-awal'];
        $draf = Dokumen::where('status', 'draf')->count() + Jurnal::where('status', 'draf')->count();
        $h[] = ['Tidak ada draf tertinggal', $draf === 0, $draf ? "{$draf} draf belum dicatat, jadi belum masuk laporan." : 'Tidak ada draf.', null];

        return $h;
    }
}
