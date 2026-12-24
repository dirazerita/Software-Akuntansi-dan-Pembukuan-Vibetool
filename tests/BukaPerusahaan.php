<?php

namespace Tests;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinPembayaran;
use App\Akuntansi\PembuatPerusahaan;
use App\Akuntansi\Peta;
use App\Models\Akun;
use App\Models\Anggota;
use App\Models\Dokumen;
use App\Models\JurnalBaris;
use App\Models\Kontak;
use App\Models\Pajak;
use App\Models\Perusahaan;
use App\Models\Produk;
use App\Models\StokMutasi;
use App\Models\User;

trait BukaPerusahaan
{
    protected Perusahaan $usaha;

    protected User $pemilik;

    protected Kontak $budi;

    protected Kontak $toko;

    /** Permintaan web menutup perusahaan aktif di akhir; uji membukanya lagi. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $p = Konteks::ada() ? Konteks::perusahaan() : null;
        $r = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        if ($p && ! Konteks::ada() && Perusahaan::whereKey($p->id)->exists()) {
            Konteks::pakai($p->fresh());
        }

        return $r;
    }

    protected function buka(array $lain = []): void
    {
        $this->pemilik = User::create(['name' => 'Pemilik', 'email' => 'pemilik'.random_int(1, 1e9).'@contoh.test', 'password' => 'rahasia-sekali']);
        $this->usaha = PembuatPerusahaan::buat($lain + ['nama' => 'Toko Uji', 'bentuk_usaha' => 'pt', 'bidang' => 'dagang', 'pkp' => true, 'npwp' => '0000000000000001'], $this->pemilik);
        Konteks::pakai($this->usaha, Anggota::where('perusahaan_id', $this->usaha->id)->first());
        $this->actingAs($this->pemilik);
        $this->budi = Kontak::create(['nama' => 'Budi', 'pelanggan' => true, 'termin_hari' => 30]);
        $this->toko = Kontak::create(['nama' => 'Pemasok Jaya', 'pemasok' => true, 'termin_hari' => 14]);
    }

    protected function barang(string $kode = 'A', array $lain = []): Produk
    {
        return Produk::create($lain + ['kode' => $kode, 'nama' => "Barang {$kode}", 'harga_jual' => 15000_00, 'harga_beli' => 10000_00]);
    }

    protected function ppn(): Pajak
    {
        return Pajak::where('kode_transaksi', '04')->first();
    }

    /** @param array $baris [[produk, qty, harga rupiah], ...] */
    protected function dok(string $jenis, array $baris, string $tanggal = '2026-03-01', array $lain = []): Dokumen
    {
        $jual = Dokumen::JENIS[$jenis]['sisi'] === 'jual';

        return MesinDokumen::simpan($lain + [
            'jenis' => $jenis, 'tanggal' => $tanggal, 'kontak_id' => $jual ? $this->budi->id : $this->toko->id,
            'baris' => array_map(fn ($b) => ['produk_id' => $b[0]->id, 'qty' => (int) round($b[1] * 10000), 'harga' => $b[2] * 100] + ($b[3] ?? []), $baris),
        ]);
    }

    protected function bayar(Dokumen $d, ?int $rupiah = null, string $tanggal = '2026-03-10', array $alok = [], array $lain = [])
    {
        return MesinPembayaran::simpan($lain + [
            'arah' => $d->info('sisi') === 'jual' ? 'terima' : 'bayar', 'tanggal' => $tanggal, 'kontak_id' => $d->kontak_id, 'akun_kas_id' => Peta::id('bank'),
            'mata_uang' => $d->mata_uang, 'alokasi' => [$alok + ['dokumen_id' => $d->id, 'jumlah' => $rupiah === null ? $d->sisa() : $rupiah * 100]],
        ]);
    }

    protected function saldo(string $peran): int
    {
        $a = Peta::akun($peran);
        $s = (int) JurnalBaris::where('akun_id', $a->id)->where('posting', true)->sum(\DB::raw('debit - kredit'));

        return $a->normalDebit() ? $s : -$s;
    }

    /** Pemeriksaan yang harus selalu benar, apa pun transaksinya. */
    protected function periksaBuku(): void
    {
        $this->assertSame(0, (int) JurnalBaris::where('posting', true)->sum(\DB::raw('debit - kredit')), 'Buku besar tidak seimbang');
        $timpang = \DB::table('jurnal_baris')->select('jurnal_id')->groupBy('jurnal_id')->havingRaw('SUM(debit) <> SUM(kredit)')->pluck('jurnal_id')->count();
        $this->assertSame(0, $timpang, 'Ada jurnal yang tidak seimbang');

        $akunStok = Akun::where('tipe', 'persediaan')->pluck('id');
        $buku = (int) JurnalBaris::whereIn('akun_id', $akunStok)->where('posting', true)->sum(\DB::raw('debit - kredit'));
        $this->assertSame((int) StokMutasi::sum('nilai'), $buku, 'Nilai kartu stok beda dengan buku besar');
        $this->assertSame((int) Produk::sum('nilai_stok'), $buku, 'Nilai stok produk beda dengan buku besar');
        foreach (Produk::all() as $p) {
            $this->assertSame((int) StokMutasi::where('produk_id', $p->id)->sum('qty'), $p->stok, "Jumlah stok {$p->nama} beda dengan kartu stok");
        }

        $piutang = (int) Dokumen::whereIn('status', Dokumen::TERBUKA)->where('jenis', 'faktur_jual')->sum(\DB::raw('total_dasar - terbayar_dasar'))
            - (int) Dokumen::whereIn('status', Dokumen::TERBUKA)->where('jenis', 'retur_jual')->sum(\DB::raw('total_dasar - terbayar_dasar'));
        $this->assertSame($piutang, $this->saldo('piutang'), 'Umur piutang beda dengan buku besar');
        $utang = (int) Dokumen::whereIn('status', Dokumen::TERBUKA)->whereIn('jenis', ['faktur_beli', 'biaya'])->sum(\DB::raw('total_dasar - terbayar_dasar'))
            - (int) Dokumen::whereIn('status', Dokumen::TERBUKA)->where('jenis', 'retur_beli')->sum(\DB::raw('total_dasar - terbayar_dasar'));
        $this->assertSame($utang, $this->saldo('utang'), 'Umur utang beda dengan buku besar');
    }
}
