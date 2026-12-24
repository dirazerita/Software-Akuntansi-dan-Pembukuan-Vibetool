<?php

namespace Tests\Feature;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\MesinAset;
use App\Akuntansi\MesinBerulang;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinGaji;
use App\Akuntansi\MesinKas;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\Peta;
use App\Akuntansi\Tarif;
use App\Laporan\Laporan;
use App\Laporan\Pajakan;
use App\Models\Akun;
use App\Models\Amortisasi;
use App\Models\Aset;
use App\Models\Berulang;
use App\Models\Dokumen;
use App\Models\Jurnal;
use App\Models\Karyawan;
use App\Models\Kurs;
use App\Models\Pajak;
use App\Models\Perusahaan;
use App\Models\SlipGaji;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\BukaPerusahaan;
use Tests\TestCase;

class ModulTest extends TestCase
{
    use BukaPerusahaan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buka();
    }

    private function aset(array $lain = []): Aset
    {
        return MesinAset::simpan($lain + ['nama' => 'Mesin', 'tanggal_beli' => '2026-01-10', 'harga' => 48000000_00, 'umur_bulan' => 48, 'akun_aset_id' => Peta::id('aset_peralatan'), 'akun_lawan_id' => Peta::id('bank'), 'kelompok_fiskal' => '1']);
    }

    public function test_semua_metode_penyusutan_habis_tepat(): void
    {
        foreach (['garis_lurus', 'saldo_menurun', 'angka_tahun'] as $m) {
            $a = $this->aset(['metode' => $m, 'residu' => 1234567_00, 'umur_bulan' => 37, 'harga' => 50000001_00]);
            $j = MesinAset::jadwal($a);
            $this->assertCount(37, $j);
            $this->assertSame(50000001_00 - 1234567_00, array_sum($j), $m);
            $this->assertGreaterThanOrEqual(0, min($j));
        }
        $a = $this->aset(['metode' => 'angka_tahun', 'umur_bulan' => 48]);
        $this->assertSame(48000000_00 * 4 / 10, array_sum(array_slice(MesinAset::jadwal($a), 0, 12)));
    }

    public function test_penyusutan_pelepasan_dan_revaluasi(): void
    {
        $a = $this->aset();
        $this->assertSame(3, MesinAset::susutkan('2026-03'));
        $this->assertSame(0, MesinAset::susutkan('2026-03'));
        $this->assertSame(3000000_00, $this->saldo('akumulasi'));
        MesinAset::lepas($a->fresh(), '2026-05-15', 45000000_00, Peta::id('bank'));
        $this->assertSame([0, 0], [$this->saldo('akumulasi'), $this->saldo('aset_peralatan')]);
        $this->assertSame(1000000_00, $this->saldo('laba_aset')); // buku 44 juta, dijual 45 juta
        $b = $this->aset(['nama' => 'Gedung']);
        MesinAset::revaluasi($b, '2026-07-01', 60000000_00, 60);
        $this->assertSame(18000000_00, $this->saldo('surplus_revaluasi'));
        MesinAset::susutkan('2026-07');
        $this->assertSame(1000000_00, $b->fresh()->akumulasi);
        $this->periksaBuku();
        $t = Laporan::buat('arus_kas', ['dari' => '2026-01-01', 'sampai' => '2026-12-31']);
        $this->assertSame(45000000_00 - 96000000_00, $t->nilai('Kas bersih dari aktivitas investasi'));
        $this->assertSame([], $t->catatan);
    }

    public function test_akumulasi_awal_aset_lama_tidak_disusutkan_dua_kali(): void
    {
        $a = $this->aset(['tanggal_beli' => '2025-01-01', 'akumulasi_awal' => 12000000_00, 'akun_lawan_id' => null]);
        MesinAset::susutkan('2026-01');
        $this->assertSame(13000000_00, $a->fresh()->akumulasi);
    }

    public function test_penyusutan_fiskal(): void
    {
        $a = $this->aset(['tanggal_beli' => '2026-07-01']);
        $this->assertSame(6000000_00, MesinAset::fiskal($a, 2026)); // 25% x 6/12
        $this->assertSame(12000000_00, MesinAset::fiskal($a, 2027));
        $b = $this->aset(['tanggal_beli' => '2026-07-01', 'metode_fiskal' => 'saldo_menurun']);
        $this->assertSame([12000000_00, 18000000_00, 9000000_00], [MesinAset::fiskal($b, 2026), MesinAset::fiskal($b, 2027), MesinAset::fiskal($b, 2028)]);
        $this->assertSame(48000000_00, array_sum(array_map(fn ($y) => MesinAset::fiskal($b, $y), range(2026, 2032))));
    }

    public function test_pinjaman_anuitas_flat_dan_efektif(): void
    {
        foreach (['anuitas', 'flat', 'efektif'] as $m) {
            $j = MesinKas::jadwalPinjaman(100000000_00, 120000, 12, $m, '2026-01-31');
            $this->assertSame(100000000_00, array_sum(array_column($j, 'pokok')), $m);
        }
        $j = MesinKas::jadwalPinjaman(100000000_00, 120000, 12, 'anuitas', '2026-01-31');
        $this->assertSame('2026-02-28', $j[0]['jatuh_tempo']);
        $this->assertEqualsWithDelta(8884879_00, $j[0]['pokok'] + $j[0]['bunga'], 100);
        $p = MesinKas::pinjaman(['nama' => 'KUR', 'tanggal' => '2026-01-01', 'pokok' => 12000000_00, 'bunga_tahun' => 60000, 'tenor' => 2, 'metode' => 'efektif', 'akun_pokok_id' => Peta::id('pinjaman'), 'akun_bunga_id' => Peta::id('beban_bunga'), 'akun_kas_id' => Peta::id('bank')]);
        foreach ($p->angsuran as $a) {
            MesinKas::bayarAngsuran($a, $a->jatuh_tempo->toDateString());
        }
        $this->assertSame([0, 'lunas'], [$this->saldo('pinjaman'), $p->fresh()->status]);
        $this->assertSame(90000_00, $this->saldo('beban_bunga'));
        $this->periksaBuku();
    }

    public function test_amortisasi_biaya_di_muka(): void
    {
        $a = Amortisasi::create(['nama' => 'Sewa', 'jenis' => 'beban', 'akun_asal_id' => Peta::id('biaya_dimuka'), 'akun_tujuan_id' => Peta::id('beban_sewa'), 'jumlah' => 10000000_00, 'mulai' => '2026-01-15', 'bulan' => 3]);
        MesinKas::amortisasi('2026-02');
        MesinKas::amortisasi('2026-06');
        $this->assertSame([10000000_00, 'selesai'], [$this->saldo('beban_sewa'), $a->fresh()->status]);
        $this->periksaBuku();
    }

    public function test_transfer_dan_revaluasi_kurs(): void
    {
        Kurs::create(['mata_uang' => 'USD', 'tanggal' => '2026-01-01', 'nilai' => 16000_0000]);
        Kurs::create(['mata_uang' => 'USD', 'tanggal' => '2026-01-31', 'nilai' => 16200_0000]);
        $usd = Akun::create(['kode' => '1011', 'nama' => 'Bank USD', 'tipe' => 'kas_bank', 'mata_uang' => 'USD']);
        $t = MesinKas::transfer(['tanggal' => '2026-01-05', 'dari_akun_id' => Peta::id('bank'), 'ke_akun_id' => $usd->id, 'jumlah' => 1600000_00, 'biaya_admin' => 5000_00]);
        $this->assertSame(100_00, $t->jumlah_diterima);
        MesinKas::revaluasiKurs('2026-01-31');
        $this->assertSame(1620000_00, MesinJurnal::saldo($usd->id, '2026-01-31'));
        $this->assertSame(1600000_00, MesinJurnal::saldo($usd->id, '2026-02-01'));
        $this->periksaBuku();
    }

    // ---------- Gaji ----------

    private function karyawan(array $lain = []): Karyawan
    {
        return Karyawan::create($lain + ['nama' => 'Sari', 'masuk' => '2025-01-01', 'gaji_pokok' => 10000000_00, 'ptkp' => 'TK/0']);
    }

    /** Contoh resmi di leaflet DJP: bruto Rp15 juta, K/0, iuran pensiun Rp150 ribu; Desember Rp1.155.000. */
    public function test_pph21_sesuai_contoh_djp(): void
    {
        $k = $this->karyawan(['gaji_pokok' => 15000000_00, 'ptkp' => 'K/0', 'bpjs_kesehatan' => false, 'bpjs_ketenagakerjaan' => false]);
        for ($b = 1; $b <= 11; $b++) {
            $p = MesinGaji::buat(2026, $b);
            $this->assertSame(900000_00, $p->slip[0]->pph21);
            $p->slip[0]->update(['iuran_pensiun' => 150000_00]);
            MesinGaji::posting($p->fresh());
        }
        $des = MesinGaji::buat(2026, 12);
        $this->assertSame(1155000_00, MesinGaji::pph21($des, $k, 15000000_00, 150000_00, now()->setDate(2026, 12, 31)));
    }

    public function test_batas_tarif_ter_inklusif(): void
    {
        $this->assertSame(0, Tarif::ter('TK/0', 5400000_00));
        $this->assertSame(2500, Tarif::ter('TK/0', 5400001_00));
        $this->assertSame(340000, Tarif::ter('K/3', 1419000001_00));
        $this->assertSame([44, 40, 41], array_map(fn ($x) => count(Tarif::data("ter.{$x}")), ['A', 'B', 'C']));
    }

    public function test_bpjs_batas_upah_dan_jurnal_gaji(): void
    {
        $this->karyawan(['gaji_pokok' => 20000000_00]);
        $p = MesinGaji::buat(2026, 4);
        $b = $p->slip[0]->rincian['bpjs'];
        $this->assertSame([480000_00, 120000_00], [$b['kes'], $b['kes_k']]); // batas Rp12 juta
        $this->assertSame([22172600, 11086300], [$b['jp'], $b['jp_k']]); // batas Rp11.086.300
        $this->assertSame([740000_00, 400000_00, 48000_00, 60000_00], [$b['jht'], $b['jht_k'], $b['jkk'], $b['jkm']]);
        MesinGaji::posting($p);
        MesinGaji::bayar($p->fresh(), Peta::id('bank'), '2026-04-30');
        $this->assertSame(0, $this->saldo('utang_gaji'));
        $s = $p->slip()->first();
        $this->assertSame($s->pendapatan - $s->bpjs_karyawan - $s->pph21, $s->bersih);
        $this->periksaBuku();
        MesinGaji::batal($p->fresh());
        $this->assertSame([0, 0], [$this->saldo('beban_gaji'), $this->saldo('utang_pph21')]);
    }

    public function test_thr_kasbon_gross_up_dan_net(): void
    {
        $k = $this->karyawan();
        MesinGaji::kasbon(['karyawan_id' => $k->id, 'tanggal' => '2026-02-01', 'jumlah' => 1000000_00, 'cicilan' => 400000_00, 'akun_kas_id' => Peta::id('kas')]);
        $g = MesinGaji::buat(2026, 3);
        $this->assertSame(400000_00, $g->slip[0]->kasbon);
        MesinGaji::posting($g);
        $thr = MesinGaji::buat(2026, 3, 'thr', '2026-03-15');
        $s = $thr->slip[0];
        $this->assertSame(10000000_00, $s->pendapatan);
        $gabung = $g->slip()->first()->bruto_pajak + $s->bruto_pajak;
        $this->assertSame(intdiv(\App\Akuntansi\Uang::persen($gabung, Tarif::ter('TK/0', $gabung)), 100) * 100, $g->slip()->first()->pph21 + $s->pph21);
        $k->update(['metode_pajak' => 'gross_up']);
        $s = MesinGaji::buat(2026, 5)->slip[0];
        $tunj = collect($s->rincian['masuk'])->firstWhere('nama', 'Tunjangan pajak')['jumlah'];
        $this->assertSame($s->pph21, $tunj);
        $this->assertEqualsWithDelta(\App\Akuntansi\Uang::persen($s->bruto_pajak, Tarif::ter('TK/0', $s->bruto_pajak)), $s->pph21, 200);
        $k->update(['metode_pajak' => 'net']);
        $p = MesinGaji::buat(2026, 6);
        $this->assertSame($p->slip[0]->pendapatan - $p->slip[0]->bpjs_karyawan - $p->slip[0]->kasbon, $p->slip[0]->bersih);
        MesinGaji::posting($p);
        $this->periksaBuku();
    }

    // ---------- Pajak ----------

    public function test_pph_badan_pasal_31e(): void
    {
        $this->assertSame(110000000_00, Pajakan::pphBadan(1000000000_00, 4000000000_00)[0]);
        // Omzet 30 miliar, PKP 3 miliar: fasilitas 480 juta x 11% + 2,52 miliar x 22%
        $this->assertSame(607200000_00, Pajakan::pphBadan(3000000000_00, 30000000000_00)[0]);
        $this->assertSame(220000000_00, Pajakan::pphBadan(1000000000_00, 60000000000_00)[0]);
    }

    public function test_status_umkm_menurut_pp_20_2026(): void
    {
        $s = fn (string $b, ?string $t, int $y) => Pajakan::statusUmkm(new Perusahaan(['bentuk_usaha' => $b, 'tanggal_terdaftar' => $t]), $y)[0];
        $this->assertTrue($s('orang_pribadi', '2015-01-01', 2030));
        $this->assertTrue($s('pt', '2024-05-01', 2026));
        $this->assertFalse($s('pt', '2024-05-01', 2027));
        $this->assertTrue($s('cv', '2024-05-01', 2027));
        $this->assertFalse($s('pt', '2026-04-22', 2026));
        $this->assertTrue($s('pt', '2026-04-21', 2028));
    }

    public function test_umkm_bebas_500_juta_orang_pribadi(): void
    {
        $this->usaha->update(['bentuk_usaha' => 'orang_pribadi', 'pkp' => false]);
        $j = $this->barang('J', ['jenis' => 'jasa']);
        $this->dok('faktur_jual', [[$j, 1, 400000000]], '2026-01-10');
        $this->dok('faktur_jual', [[$j, 1, 300000000]], '2026-02-10');
        $t = Laporan::buat('umkm', ['sampai' => '2026-12-31']);
        $this->assertSame([0, 1000000_00], [$t->nilai('Januari', 5), $t->nilai('Februari', 5)]);
    }

    // ---------- Laporan ----------

    private function isiSetahun(): void
    {
        $a = $this->barang();
        $jasa = $this->barang('J', ['jenis' => 'jasa']);
        $ppn = ['pajak_id' => $this->ppn()->id];
        $pph = ['potong_id' => Pajak::where('kode_objek', '24-104-01')->value('id')];
        MesinJurnal::tulis(['tanggal' => '2025-12-01', 'keterangan' => 'Modal'], [['akun_id' => Peta::id('bank'), 'debit' => 100000000_00], ['akun_id' => Peta::id('modal'), 'kredit' => 100000000_00]]);
        $this->dok('faktur_beli', [[$a, 100, 10000, $ppn]], '2025-12-05');
        $this->bayar($this->dok('faktur_jual', [[$a, 20, 15000, $ppn]], '2025-12-10'), null, '2026-01-05');
        for ($b = 1; $b <= 6; $b++) {
            $this->dok('faktur_beli', [[$a, 10, 10000 + $b * 100, $ppn]], "2026-0{$b}-02");
            $f = $this->dok('faktur_jual', [[$a, 8, 16000, $ppn], [$jasa, 1, 2000000, $ppn + $pph]], "2026-0{$b}-10", ['ongkir' => 15000_00]);
            $this->bayar($f, intdiv($f->total, 200), "2026-0{$b}-20");
            $this->dok('biaya', [], "2026-0{$b}-25", ['akun_kas_id' => Peta::id('bank'), 'baris' => [['akun_id' => Peta::id('beban_sewa'), 'harga' => 1500000_00]]]);
        }
        $this->aset();
        MesinAset::susutkan('2026-06');
    }

    public function test_laporan_saling_cocok(): void
    {
        $this->isiSetahun();
        $s = ['dari' => '2026-01-01', 'sampai' => '2026-06-30'];
        $n = Laporan::buat('neraca', $s + ['banding' => 'periode']);
        foreach ([1, 2] as $k) {
            $this->assertSame($n->nilai('Jumlah aset', $k), $n->nilai('Jumlah kewajiban dan ekuitas', $k));
        }
        $this->assertSame([], $n->catatan);
        $lr = Laporan::buat('laba_rugi', $s);
        $laba = $lr->nilai('Laba bersih');
        $this->assertSame($laba, $n->nilai('Laba tahun berjalan'));
        $this->assertSame($laba, Laporan::buat('laba_rugi_118', $s)->nilai('Laba rugi'));
        $this->assertSame($laba, array_sum(Laporan::buat('laba_rugi_bulanan', $s)->grafik['seri']['Laba bersih']));
        $ak = Laporan::buat('arus_kas', $s);
        $this->assertSame([], $ak->catatan);
        $this->assertSame($n->nilai('Jumlah kas dan setara kas'), $ak->nilai('Kas akhir periode'));
        $this->assertSame($ak->nilai('Kas akhir periode'), Laporan::buat('arus_kas_langsung', $s)->nilai('Kas akhir periode', 3));
        $this->assertSame($n->nilai('Jumlah ekuitas'), Laporan::buat('perubahan_ekuitas', $s)->nilai('Jumlah', 5));
        $ns = Laporan::buat('neraca_saldo', $s);
        foreach ([1, 3, 5] as $k) {
            $this->assertSame($ns->nilai('Jumlah', $k), $ns->nilai('Jumlah', $k + 1));
        }
        $this->assertSame($n->nilai('1100') ?? $n->nilai('Jumlah piutang'), Laporan::buat('umur_piutang', $s)->nilai('Jumlah', 6));
        $this->assertSame($n->nilai('Jumlah persediaan'), collect(Laporan::buat('nilai_stok', $s)->baris)->last()['sel'][count(Laporan::buat('nilai_stok', $s)->kolom) - 1]);
        $ppn = Laporan::buat('ppn', $s);
        $this->assertSame(6 * (128000 + 2000000) * 11, $ppn->nilai('Jumlah pajak keluaran', 8));
        $produk = Laporan::buat('jual_produk', $s);
        $this->assertSame($lr->nilai('4100') ?? 0, 6 * 128000_00);
        $this->assertSame(6 * 2128000_00, $produk->nilai('Jumlah', 2));
        $this->assertSame($lr->nilai('Jumlah beban pokok penjualan'), $produk->nilai('Jumlah', 3));
        $this->assertSame($produk->nilai('Jumlah', 3), Laporan::buat('laba_faktur', $s)->nilai('Jumlah', 4));
    }

    public function test_tutup_tahun_tidak_mengubah_laporan(): void
    {
        $this->isiSetahun();
        $s = ['dari' => '2025-01-01', 'sampai' => '2025-12-31'];
        $laba = Laporan::buat('laba_rugi', $s)->nilai('Laba bersih');
        $aset = Laporan::buat('neraca', $s)->nilai('Jumlah aset');
        MesinKas::tutupTahun($this->usaha, '2025-12-31');
        $n = Laporan::buat('neraca', $s);
        $this->assertSame([$laba, $aset, $laba], [Laporan::buat('laba_rugi', $s)->nilai('Laba bersih'), $n->nilai('Jumlah aset'), $n->nilai('Laba tahun berjalan')]);
        $this->assertSame($n->nilai('Jumlah aset'), $n->nilai('Jumlah kewajiban dan ekuitas'));
        $n26 = Laporan::buat('neraca', ['sampai' => '2026-06-30']);
        $this->assertSame($n26->nilai('Jumlah aset'), $n26->nilai('Jumlah kewajiban dan ekuitas'));
        $this->assertSame($laba, $n26->nilai('3300'));
        $this->expectException(GalatAkuntansi::class);
        MesinKas::tutupTahun($this->usaha, '2025-12-31');
    }

    public function test_semua_laporan_bisa_dibuka(): void
    {
        $this->isiSetahun();
        foreach (Laporan::daftar() as $isi) {
            foreach (array_keys($isi) as $k) {
                $t = Laporan::buat($k, ['dari' => '2026-01-01', 'sampai' => '2026-06-30', 'produk_id' => 1, 'kontak_id' => $this->budi->id]);
                $this->assertNotEmpty($t->kolom, $k);
                foreach ($t->baris as $b) {
                    $this->assertLessThanOrEqual(count($t->kolom), count($b['sel']), $k);
                }
            }
        }
    }

    public function test_basis_kas_hanya_mengakui_yang_dibayar(): void
    {
        $j = $this->barang('J', ['jenis' => 'jasa']);
        $f = $this->dok('faktur_jual', [[$j, 1, 1000000]], '2026-01-10');
        $this->bayar($f, 250000, '2026-02-10');
        $t = Laporan::buat('laba_rugi', ['dari' => '2026-01-01', 'sampai' => '2026-03-31', 'basis' => 'kas']);
        $this->assertSame(250000_00, $t->nilai('Laba bersih'));
    }

    public function test_transaksi_berulang(): void
    {
        $j = $this->barang('J', ['jenis' => 'jasa']);
        Berulang::create(['nama' => 'Langganan', 'jenis' => 'faktur_jual', 'frekuensi' => 'bulanan', 'berikutnya' => '2026-01-31', 'langsung_posting' => true, 'isi' => ['kontak_id' => $this->budi->id, 'baris' => [['produk_id' => $j->id, 'harga' => 100000_00]]]]);
        $this->assertSame(3, MesinBerulang::jalankan('2026-03-31'));
        $this->assertSame(3, Dokumen::where('jenis', 'faktur_jual')->count());
        $this->assertSame(0, MesinBerulang::jalankan('2026-03-31'));
    }

    public function test_persetujuan_bertingkat(): void
    {
        $peran = \App\Models\Peran::where('nama', 'Pemilik')->first();
        foreach ([1, 2] as $t) {
            \App\Models\AturanPersetujuan::create(['jenis' => 'pesanan_beli', 'minimal' => 1000000_00, 'tingkat' => $t, 'peran_id' => $peran->id]);
        }
        $a = $this->barang();
        $this->assertSame('terbuka', $this->dok('pesanan_beli', [[$a, 1, 10000]])->status);
        $d = $this->dok('pesanan_beli', [[$a, 100, 10000]]);
        $this->assertSame('menunggu', $d->status);
        \App\Akuntansi\Persetujuan::putuskan($d, true);
        $this->assertSame('menunggu', $d->fresh()->status);
        \App\Akuntansi\Persetujuan::putuskan($d->fresh(), true);
        $this->assertSame('terbuka', $d->fresh()->status);
    }
}
