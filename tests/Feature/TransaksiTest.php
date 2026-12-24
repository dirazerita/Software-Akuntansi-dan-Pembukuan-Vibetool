<?php

namespace Tests\Feature;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinGerak;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\MesinPembayaran;
use App\Akuntansi\MesinStok;
use App\Akuntansi\Peta;
use App\Models\Gudang;
use App\Models\Kurs;
use App\Models\Pajak;
use App\Models\Produk;
use App\Models\ProdukSatuan;
use App\Models\StokMutasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\BukaPerusahaan;
use Tests\TestCase;

class TransaksiTest extends TestCase
{
    use BukaPerusahaan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buka();
    }

    public function test_jurnal_timpang_ditolak(): void
    {
        $this->expectException(GalatAkuntansi::class);
        MesinJurnal::tulis(['tanggal' => '2026-01-01'], [['akun_id' => Peta::id('kas'), 'debit' => 100], ['akun_id' => Peta::id('modal'), 'kredit' => 99]]);
    }

    public function test_beli_jual_dengan_ppn_dan_harga_pokok_rata_rata(): void
    {
        $a = $this->barang();
        $ppn = ['pajak_id' => $this->ppn()->id];
        $this->dok('faktur_beli', [[$a, 10, 10000, $ppn]], '2026-01-05');
        $this->dok('faktur_beli', [[$a, 10, 12000, $ppn]], '2026-01-06');
        $f = $this->dok('faktur_jual', [[$a, 5, 15000, $ppn]], '2026-01-07');

        $this->assertSame(82500_00 - 0, $f->dpp + $f->pajak - 750_00); // 75.000 + PPN 8.250
        $this->assertSame(8250_00, $f->pajak);
        $this->assertSame(83250_00, $this->saldo('piutang'));
        $this->assertSame(55000_00, $this->saldo('hpp')); // rata-rata 11.000 x 5
        $this->assertSame(165000_00, $this->saldo('persediaan'));
        $this->assertSame(24200_00, $this->saldo('ppn_masukan'));
        $this->periksaBuku();
    }

    public function test_harga_termasuk_ppn(): void
    {
        $a = $this->barang();
        $this->dok('faktur_beli', [[$a, 1, 10000]], '2026-01-05');
        $f = $this->dok('faktur_jual', [[$a, 1, 111000, ['pajak_id' => $this->ppn()->id]]], '2026-01-07', ['termasuk_pajak' => true]);
        $this->assertSame([100000_00, 11000_00, 111000_00], [$f->dpp, $f->pajak, $f->total]);
        $this->periksaBuku();
    }

    public function test_perusahaan_bukan_pkp_memasukkan_ppn_ke_nilai_barang(): void
    {
        $this->usaha->update(['pkp' => false]);
        $a = $this->barang();
        $this->dok('faktur_beli', [[$a, 10, 10000, ['pajak_id' => $this->ppn()->id]]], '2026-01-05');
        $this->assertSame(111000_00, $this->saldo('persediaan'));
        $this->assertSame(0, $this->saldo('ppn_masukan'));
        $this->periksaBuku();
    }

    public function test_metode_fifo(): void
    {
        $this->usaha->update(['metode_hpp' => 'fifo']);
        $a = $this->barang();
        $this->dok('faktur_beli', [[$a, 10, 10000]], '2026-01-05');
        $this->dok('faktur_beli', [[$a, 10, 12000]], '2026-01-06');
        $this->dok('faktur_jual', [[$a, 12, 15000]], '2026-01-07');
        $this->assertSame(124000_00, $this->saldo('hpp')); // 10 x 10.000 + 2 x 12.000
        $this->periksaBuku();
    }

    public function test_pembelian_mundur_menghitung_ulang_harga_pokok(): void
    {
        $a = $this->barang();
        $this->dok('faktur_beli', [[$a, 10, 10000]], '2026-01-05');
        $this->dok('faktur_jual', [[$a, 10, 15000]], '2026-01-20');
        $this->assertSame(100000_00, $this->saldo('hpp'));
        $this->dok('faktur_beli', [[$a, 10, 14000]], '2026-01-10');
        $this->assertSame(120000_00, $this->saldo('hpp'));
        $this->assertSame(120000_00, $this->saldo('persediaan'));
        $this->periksaBuku();
    }

    public function test_stok_tidak_boleh_minus_kecuali_diizinkan(): void
    {
        $a = $this->barang();
        try {
            $this->dok('faktur_jual', [[$a, 1, 15000]]);
            $this->fail('Seharusnya ditolak');
        } catch (GalatAkuntansi $e) {
            $this->assertStringContainsString('tidak cukup', $e->getMessage());
        }
        $this->usaha->simpanSetelan(['stok_minus' => true]);
        $this->dok('faktur_jual', [[$a, 3, 15000]], '2026-03-01');
        $this->periksaBuku();
        $this->dok('faktur_beli', [[$a, 10, 11000]], '2026-03-05');
        $this->periksaBuku();
        MesinStok::hitungUlang([$a->id]);
        $this->periksaBuku();
    }

    public function test_alur_pesanan_surat_jalan_faktur_bertahap(): void
    {
        $a = $this->barang();
        $this->dok('faktur_beli', [[$a, 9, 10000]], '2026-01-02');
        $so = $this->dok('pesanan_jual', [[$a, 9, 15000]], '2026-01-03');
        $sj = MesinDokumen::simpan(['tanggal' => '2026-01-04'] + MesinDokumen::salinUntuk($so, 'surat_jalan'));
        $this->assertSame(90000_00, $this->saldo('barang_terkirim'));
        $this->assertSame(0, $this->saldo('hpp'));
        $salin = MesinDokumen::salinUntuk($sj, 'faktur_jual');
        $salin['baris'][0]['qty'] = 40000;
        $f1 = MesinDokumen::simpan(['tanggal' => '2026-01-05'] + $salin);
        $this->assertSame(40000_00, $this->saldo('hpp'));
        $this->assertSame('sebagian', $so->fresh()->status);
        $f2 = MesinDokumen::simpan(['tanggal' => '2026-01-06'] + MesinDokumen::salinUntuk($sj->fresh(), 'faktur_jual'));
        $this->assertSame(50000, $f2->baris[0]->qty);
        $this->assertSame(0, $this->saldo('barang_terkirim'));
        $this->assertSame(90000_00, $this->saldo('hpp'));
        $this->assertSame('selesai', $so->fresh()->status);
        $this->assertSame('selesai', $sj->fresh()->status);
        $this->periksaBuku();

        // Biaya bahan mundur ikut mengubah harga pokok faktur yang berasal dari surat jalan.
        $this->dok('faktur_beli', [[$a, 9, 12000]], '2026-01-01');
        $this->assertSame(99000_00, $this->saldo('hpp'));
        $this->assertSame(0, $this->saldo('barang_terkirim'));
        MesinDokumen::batal($f2);
        $this->assertSame('sebagian', $so->fresh()->status);
        $this->periksaBuku();
    }

    public function test_penerimaan_lalu_faktur_beli_dengan_selisih_harga(): void
    {
        $a = $this->barang();
        $po = $this->dok('pesanan_beli', [[$a, 10, 10000]], '2026-01-02');
        $gr = MesinDokumen::simpan(['tanggal' => '2026-01-03'] + MesinDokumen::salinUntuk($po, 'penerimaan'));
        $this->assertSame(100000_00, $this->saldo('penerimaan_belum_ditagih'));
        $data = MesinDokumen::salinUntuk($gr, 'faktur_beli');
        $data['baris'][0]['harga'] = 10500_00;
        MesinDokumen::simpan(['tanggal' => '2026-01-04'] + $data);
        $this->assertSame(0, $this->saldo('penerimaan_belum_ditagih'));
        $this->assertSame(5000_00, $this->saldo('selisih_harga'));
        $this->assertSame(100000, $a->fresh()->stok);
        $this->assertSame('selesai', $po->fresh()->status);
        $this->periksaBuku();
    }

    public function test_retur_jual_memotong_faktur_dan_mengembalikan_harga_pokok(): void
    {
        $a = $this->barang();
        $ppn = ['pajak_id' => $this->ppn()->id];
        $this->dok('faktur_beli', [[$a, 10, 10000]], '2026-01-02');
        $f = $this->dok('faktur_jual', [[$a, 4, 15000, $ppn]], '2026-01-03');
        $data = MesinDokumen::salinUntuk($f, 'retur_jual');
        $data['baris'][0]['qty'] = 10000;
        $r = MesinDokumen::simpan(['tanggal' => '2026-01-04'] + $data);
        $this->assertSame('lunas', $r->status);
        $this->assertSame(49950_00, $f->fresh()->sisa());
        $this->assertSame(30000_00, $this->saldo('hpp'));
        $this->assertSame(4950_00, $this->saldo('ppn_keluaran'));
        $this->periksaBuku();
        MesinDokumen::batal($r);
        $this->assertSame(66600_00, $f->fresh()->sisa());
        $this->periksaBuku();
    }

    public function test_retur_beli(): void
    {
        $a = $this->barang();
        $f = $this->dok('faktur_beli', [[$a, 10, 10000, ['pajak_id' => $this->ppn()->id]]], '2026-01-02');
        $data = MesinDokumen::salinUntuk($f, 'retur_beli');
        $data['baris'][0]['qty'] = 20000;
        MesinDokumen::simpan(['tanggal' => '2026-01-04'] + $data);
        $this->assertSame(88800_00, $this->saldo('utang'));
        $this->assertSame(8800_00, $this->saldo('ppn_masukan'));
        $this->assertSame(0, $this->saldo('selisih_harga'));
        $this->periksaBuku();
    }

    public function test_uang_muka_dengan_ppn_ditarik_di_faktur_akhir(): void
    {
        $jasa = $this->barang('J', ['jenis' => 'jasa']);
        $ppn = ['pajak_id' => $this->ppn()->id];
        $dp = MesinDokumen::simpan(['jenis' => 'faktur_jual', 'tanggal' => '2026-02-01', 'kontak_id' => $this->budi->id, 'baris' => [['akun_id' => Peta::id('uang_muka_jual'), 'deskripsi' => 'Uang muka 30%', 'harga' => 300000_00] + $ppn]]);
        $this->bayar($dp, null, '2026-02-02');
        $akhir = MesinDokumen::simpan(['jenis' => 'faktur_jual', 'tanggal' => '2026-02-20', 'kontak_id' => $this->budi->id, 'baris' => [
            ['produk_id' => $jasa->id, 'harga' => 1000000_00] + $ppn, ['akun_id' => Peta::id('uang_muka_jual'), 'deskripsi' => 'Tarik uang muka', 'harga' => -300000_00] + $ppn,
        ]]);
        $this->assertSame(777000_00, $akhir->total);
        $this->assertSame(0, $this->saldo('uang_muka_jual'));
        $this->assertSame(1000000_00, $this->saldo('pendapatan_jasa'));
        $this->assertSame(110000_00, $this->saldo('ppn_keluaran'));
        $this->periksaBuku();
    }

    public function test_pembayaran_banyak_faktur_dengan_pph_diskon_dan_uang_muka(): void
    {
        $jasa = $this->barang('J', ['jenis' => 'jasa']);
        $f1 = $this->dok('faktur_jual', [[$jasa, 1, 1000000]], '2026-02-01');
        $f2 = $this->dok('faktur_jual', [[$jasa, 1, 500000]], '2026-02-02');
        $pph = Pajak::where('kode_objek', '24-104-01')->first();
        $b = MesinPembayaran::simpan(['arah' => 'terima', 'tanggal' => '2026-02-10', 'kontak_id' => $this->budi->id, 'akun_kas_id' => Peta::id('bank'), 'biaya_admin' => 6500_00, 'uang_muka' => 100000_00, 'alokasi' => [
            ['dokumen_id' => $f1->id, 'jumlah' => 1000000_00, 'potong_id' => $pph->id, 'potongan' => 20000_00], ['dokumen_id' => $f2->id, 'jumlah' => 200000_00, 'diskon' => 10000_00],
        ]]);
        $this->assertSame(1263500_00, $b->jumlah);
        $this->assertSame(1263500_00, $this->saldo('bank'));
        $this->assertSame(20000_00, $this->saldo('pph_dimuka'));
        $this->assertSame(['lunas', 'sebagian'], [$f1->fresh()->status, $f2->fresh()->status]);
        $this->periksaBuku();
        MesinPembayaran::simpan(['arah' => 'terima', 'tanggal' => '2026-02-11', 'kontak_id' => $this->budi->id, 'metode' => 'uang_muka', 'alokasi' => [['dokumen_id' => $f2->id, 'jumlah' => 100000_00]]]);
        $this->assertSame(0, MesinPembayaran::saldoUangMuka($this->budi->id, 'terima'));
        $this->periksaBuku();
        $this->expectException(GalatAkuntansi::class);
        MesinPembayaran::batal($b);
    }

    public function test_mata_uang_asing_dan_selisih_kurs(): void
    {
        Kurs::create(['mata_uang' => 'USD', 'tanggal' => '2026-01-01', 'nilai' => 16000_0000]);
        Kurs::create(['mata_uang' => 'USD', 'tanggal' => '2026-02-01', 'nilai' => 16500_0000]);
        $jasa = $this->barang('J', ['jenis' => 'jasa']);
        $f = $this->dok('faktur_jual', [[$jasa, 1, 100]], '2026-01-10', ['mata_uang' => 'USD']);
        $this->assertSame(1600000_00, $f->total_dasar);
        $this->bayar($f, 40, '2026-02-05');
        $this->bayar($f->fresh(), null, '2026-02-06');
        $this->assertSame('lunas', $f->fresh()->status);
        $this->assertSame(0, $this->saldo('piutang'));
        $this->assertSame(50000_00, $this->saldo('selisih_kurs'));
        $this->periksaBuku();
    }

    public function test_giro_cair_dan_tolak(): void
    {
        $jasa = $this->barang('J', ['jenis' => 'jasa']);
        $f = $this->dok('faktur_jual', [[$jasa, 1, 1000000]], '2026-02-01');
        $b = $this->bayar($f, null, '2026-02-02', [], ['metode' => 'giro', 'giro_nomor' => 'BG-1', 'giro_jatuh_tempo' => '2026-03-01']);
        $this->assertSame(1000000_00, $this->saldo('piutang_giro'));
        MesinPembayaran::tolakGiro($b->giro, '2026-03-01');
        $this->assertSame([0, 1000000_00], [$this->saldo('piutang_giro'), $f->fresh()->sisa()]);
        $b = $this->bayar($f->fresh(), null, '2026-03-02', [], ['metode' => 'giro', 'giro_nomor' => 'BG-2']);
        MesinPembayaran::cairkanGiro($b->giro, Peta::id('bank'), '2026-03-05');
        $this->assertSame(1000000_00, $this->saldo('bank'));
        $this->periksaBuku();
    }

    public function test_bundel_satuan_lain_dan_batch(): void
    {
        $a = $this->barang('A');
        ProdukSatuan::create(['produk_id' => $a->id, 'satuan' => 'dus', 'konversi' => 120000]);
        $this->dok('faktur_beli', [[$a, 2, 120000, ['satuan' => 'dus']]], '2026-01-01');
        $this->assertSame(240000, $a->fresh()->stok);
        $paket = $this->barang('P', ['jenis' => 'bundel']);
        $paket->komponen()->create(['komponen_id' => $a->id, 'qty' => 30000]);
        $this->dok('faktur_jual', [[$paket, 2, 40000]], '2026-01-02');
        $this->assertSame(180000, $a->fresh()->stok);
        $this->assertSame(60000_00, $this->saldo('hpp'));

        $susu = $this->barang('S', ['lacak' => 'batch']);
        $this->dok('faktur_beli', [[$susu, 5, 8000, ['batch' => 'B2', 'kedaluwarsa' => '2026-12-01']], [$susu, 5, 8000, ['batch' => 'B1', 'kedaluwarsa' => '2026-06-01']]], '2026-01-01');
        $f = $this->dok('faktur_jual', [[$susu, 7, 12000]], '2026-01-05');
        $keluar = StokMutasi::where('sumber_id', $f->id)->where('sumber_type', 'Dokumen')->pluck('qty', 'batch')->all();
        $this->assertEquals(['B1' => -50000, 'B2' => -20000], $keluar);
        $this->periksaBuku();
    }

    public function test_nomor_seri(): void
    {
        $hp = $this->barang('HP', ['lacak' => 'seri']);
        $this->dok('faktur_beli', [[$hp, 3, 1000000, ['seri' => 'X1, X2, X3']]], '2026-01-01');
        $f = $this->dok('faktur_jual', [[$hp, 1, 1500000, ['seri' => 'X2']]], '2026-01-02');
        $r = MesinDokumen::simpan(['tanggal' => '2026-01-03'] + MesinDokumen::salinUntuk($f, 'retur_jual'));
        $this->assertSame(30000, $hp->fresh()->stok);
        $this->periksaBuku();
        $this->expectException(GalatAkuntansi::class);
        $this->dok('faktur_jual', [[$hp, 1, 1500000, ['seri' => 'X9']]], '2026-01-04');
    }

    public function test_gerak_stok_opname_pindah_produksi_bongkar_dan_nilai(): void
    {
        $tepung = $this->barang('T');
        $gula = $this->barang('G');
        $roti = $this->barang('R');
        $this->dok('faktur_beli', [[$tepung, 10, 10000], [$gula, 10, 5000]], '2026-01-01');
        $g2 = Gudang::create(['nama' => 'Cabang']);
        $u = Gudang::utama()->id;
        MesinGerak::simpan(['jenis' => 'pindah', 'tanggal' => '2026-01-02', 'gudang_id' => $u, 'gudang_tujuan_id' => $g2->id, 'baris' => [['produk_id' => $tepung->id, 'qty' => 30000]]]);
        $this->assertEquals([$u => 70000, $g2->id => 30000], MesinStok::perGudang($tepung->id));
        MesinGerak::simpan(['jenis' => 'produksi', 'tanggal' => '2026-01-03', 'gudang_id' => $u, 'produk_id' => $roti->id, 'qty_hasil' => 100000, 'biaya_tambahan' => 15000_00, 'baris' => [['produk_id' => $tepung->id, 'qty' => 20000], ['produk_id' => $gula->id, 'qty' => 10000]]]);
        $this->assertSame(40000_00, $roti->fresh()->nilai_stok);
        MesinGerak::simpan(['jenis' => 'opname', 'tanggal' => '2026-01-04', 'gudang_id' => $u, 'baris' => [['produk_id' => $gula->id, 'qty' => 85000]]]);
        $this->assertSame(2500_00, $this->saldo('penyesuaian_stok'));
        MesinGerak::simpan(['jenis' => 'nilai', 'tanggal' => '2026-01-05', 'gudang_id' => $u, 'akun_id' => Peta::id('beban_ongkir'), 'baris' => [['produk_id' => $tepung->id, 'qty' => 0, 'nilai' => 8000_00]]]);
        $this->assertSame(88000_00, $tepung->fresh()->nilai_stok);
        MesinGerak::simpan(['jenis' => 'bongkar', 'tanggal' => '2026-01-06', 'gudang_id' => $u, 'produk_id' => $roti->id, 'qty_hasil' => 50000, 'baris' => [['produk_id' => $tepung->id, 'qty' => 10000], ['produk_id' => $gula->id, 'qty' => 5000]]]);
        $this->periksaBuku();

        // Bahan jadi lebih mahal secara mundur: nilai roti dan jurnal produksi ikut berubah.
        $lama = $this->saldo('hpp');
        $f = $this->dok('faktur_jual', [[$roti, 5, 9000]], '2026-01-10');
        $sebelum = $this->saldo('hpp') - $lama;
        $this->dok('faktur_beli', [[$tepung, 10, 20000]], '2026-01-01');
        $this->assertGreaterThan($sebelum, $this->saldo('hpp') - $lama);
        $this->periksaBuku();
    }

    public function test_periode_terkunci(): void
    {
        $a = $this->barang();
        $f = $this->dok('faktur_beli', [[$a, 1, 10000]], '2026-01-05');
        $this->usaha->update(['kunci_sampai' => '2026-01-31']);
        foreach ([fn () => $this->dok('faktur_beli', [[$a, 1, 10000]], '2026-01-31'), fn () => MesinDokumen::batal($f), fn () => $this->bayar($f, null, '2026-01-20')] as $aksi) {
            try {
                $aksi();
                $this->fail('Seharusnya ditolak');
            } catch (GalatAkuntansi $e) {
                $this->assertStringContainsString('sudah ditutup', $e->getMessage());
            }
        }
        $this->dok('faktur_beli', [[$a, 1, 10000]], '2026-02-01');
        $this->periksaBuku();
    }

    public function test_ubah_faktur_yang_sudah_sah(): void
    {
        $a = $this->barang();
        $this->dok('faktur_beli', [[$a, 10, 10000]], '2026-01-01');
        $f = $this->dok('faktur_jual', [[$a, 5, 15000]], '2026-01-02');
        $f = MesinDokumen::simpan(['tanggal' => '2026-01-02', 'kontak_id' => $this->budi->id, 'baris' => [['produk_id' => $a->id, 'qty' => 30000, 'harga' => 16000_00]]], true, $f);
        $this->assertSame([48000_00, 70000], [$f->total, $a->fresh()->stok]);
        $this->periksaBuku();
        $this->bayar($f);
        $this->expectException(GalatAkuntansi::class);
        MesinDokumen::batal($f->fresh());
    }

    /** Ratusan transaksi acak bertanggal acak, termasuk pembatalan; buku harus tetap cocok dan hasil hitung ulang sama. */
    public function test_transaksi_acak_selalu_cocok(): void
    {
        foreach (['rata', 'fifo'] as $metode) {
            $this->buka(['nama' => "Acak {$metode}", 'metode_hpp' => $metode]);
            mt_srand(20261224);
            $barang = [$this->barang('A'), $this->barang('B'), $this->barang('C')];
            $gudang = [Gudang::utama()->id, Gudang::create(['nama' => 'Dua'])->id];
            $ppn = ['pajak_id' => $this->ppn()->id];
            foreach ($barang as $b) {
                $this->dok('faktur_beli', [[$b, 50, mt_rand(5000, 20000)]], '2026-01-01', ['gudang_id' => $gudang[0]]);
            }
            $dibuat = [];
            $ditolak = 0;
            for ($i = 0; $i < 90; $i++) {
                $tgl = sprintf('2026-%02d-%02d', mt_rand(1, 3), mt_rand(2, 28));
                $b = $barang[mt_rand(0, 2)];
                $g = $gudang[mt_rand(0, 1)];
                $harga = mt_rand(5000, 30000) + (mt_rand(0, 3) ? 0 : 0.35);
                try {
                    match (mt_rand(0, 7)) {
                        0, 1 => $dibuat[] = $this->dok('faktur_beli', [[$b, mt_rand(1, 200) / 10, (int) $harga, $ppn + ['diskon_persen' => mt_rand(0, 100000)]]], $tgl, ['gudang_id' => $g, 'ongkir' => mt_rand(0, 9999) * 100]),
                        2, 3, 4 => $dibuat[] = $this->dok('faktur_jual', [[$b, mt_rand(1, 60) / 10, (int) $harga, $ppn]], $tgl, ['gudang_id' => $g, 'diskon' => mt_rand(0, 3000) * 100, 'termasuk_pajak' => (bool) mt_rand(0, 1)]),
                        5 => MesinGerak::simpan(['jenis' => 'pindah', 'tanggal' => $tgl, 'gudang_id' => $gudang[0], 'gudang_tujuan_id' => $gudang[1], 'baris' => [['produk_id' => $b->id, 'qty' => mt_rand(1, 50000)]]]),
                        6 => MesinGerak::simpan(['jenis' => 'produksi', 'tanggal' => $tgl, 'gudang_id' => $gudang[0], 'produk_id' => $barang[2]->id, 'qty_hasil' => 20000, 'baris' => [['produk_id' => $barang[mt_rand(0, 1)]->id, 'qty' => mt_rand(1, 20000)]]]),
                        7 => $dibuat && ($d = $dibuat[array_rand($dibuat)]->fresh())->status === 'terbuka' ? (mt_rand(0, 1) ? MesinDokumen::batal($d) : $this->bayar($d, null, '2026-04-01')) : null,
                    };
                } catch (GalatAkuntansi) {
                    $ditolak++;
                }
            }
            $this->assertLessThan(60, $ditolak);
            $this->periksaBuku();
            $sebelum = Produk::orderBy('id')->pluck('nilai_stok', 'id')->all();
            $this->assertSame(0, MesinStok::hitungUlang(Produk::pluck('id')->all()), 'Hitung ulang tidak boleh mengubah apa pun');
            $this->assertSame($sebelum, Produk::orderBy('id')->pluck('nilai_stok', 'id')->all());
            $this->periksaBuku();
        }
    }
}
