<?php

namespace Tests\Feature;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinToko;
use App\Akuntansi\Peta;
use App\Models\Dokumen;
use App\Models\KirimanPajak;
use App\Models\Pajak;
use App\Models\Sambungan;
use App\Models\User;
use App\Support\Cadangan;
use App\Support\Coretax;
use App\Support\DataContoh;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Kirim;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\BukaPerusahaan;
use Tests\TestCase;

class SambunganPajakTest extends TestCase
{
    use BukaPerusahaan, RefreshDatabase;

    private const RAHASIA = 'frasa-sangat-rahasia';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buka();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-24 10:00:00');
        $this->budi->update(['npwp' => '3171234567890001', 'alamat' => 'Jl. Contoh 1', 'kota' => 'Surabaya', 'email' => 'budi@contoh.test']);
    }

    private function sipajak(bool $coba): Sambungan
    {
        $this->post('/sambungan/baru/pajak/sipajak', ['nama' => 'Sipajak', 'pengguna' => 'u', 'sandi' => 'p', 'nik' => '3578000000000001', 'tempat' => 'Surabaya', 'percobaan' => $coba ? 1 : 0, 'aktif' => 1])->assertSessionHas('pesan');

        return Sambungan::latest('id')->first();
    }

    private function faktur(): Dokumen
    {
        return MesinDokumen::simpan(['jenis' => 'faktur_jual', 'kontak_id' => $this->budi->id, 'tanggal' => '2026-11-10', 'baris' => [['produk_id' => $this->barang('J', ['jenis' => 'jasa'])->id, 'qty' => 2_0000, 'harga' => 600000_00, 'diskon' => 100000_00, 'pajak_id' => $this->ppn()->id]]], true);
    }

    private function kirim(string $jenis, array $lain)
    {
        return $this->post('/pajak/kirim', $lain + ['jenis' => $jenis, 'bulan' => '2026-11', 'passphrase' => self::RAHASIA]);
    }

    public function test_faktur_dikirim_sekali_disetujui_lalu_dibatalkan(): void
    {
        $f = $this->faktur();
        $this->get('/pajak/kirim?bulan=2026-11')->assertOk()->assertSee('Belum ada akun PJAP yang aktif');
        $this->sipajak(false);
        $isi = null;
        $status = 'SIGNING_IN_PROGRESS';
        Http::fake(['gateway-integration.sipajak.com/*' => function (Kirim $r) use (&$isi, &$status) {
            if (! $r->hasHeader('Authorization', 'Basic '.base64_encode('u:p')) || ! $r->hasHeader('npwp', '0000000000000001')) {
                return Http::response([], 401);
            }
            if (str_ends_with($r->url(), 'create-faktur-pk')) {
                $isi = $r->data();

                return Http::response(['data' => ['status' => '1', 'nomorFaktur' => '', 'idFaktur' => 'ID-9', 'statusFaktur' => $status]]);
            }

            return str_ends_with($r->url(), 'cancel-faktur-pk') ? Http::response(['data' => ['status' => '1']]) : Http::response(['data' => ['status' => '1', 'nomorFaktur' => '04002600000000012', 'idFaktur' => 'ID-9', 'statusFaktur' => $status]]);
        }]);
        $this->get('/pajak/kirim?bulan=2026-11')->assertSee('Server produksi')->assertSee($f->nomor);
        $this->kirim('faktur', ['pilih' => [(string) $f->id]])->assertSessionHas('pesan', '1 menunggu DJP.');
        // DPP 1.100.000, DPP nilai lain 11/12, PPN 12% dari nilai lain.
        $this->assertEquals(['TD.00304', '10112026', '3171234567890001', 1100000, 1008333.33, 121000, self::RAHASIA], [$isi['detailTransaksi'], $isi['tanggalFaktur'], $isi['npwpPembeli'], $isi['totalDpp'], $isi['totalDppLain'], $isi['totalPpn'], $isi['passphrasePenandatangan']]);
        $o = $isi['objekFaktur'][0];
        $this->assertEquals([600000, 2, 1200000, 100000, true, 0.12, 'SERVICES'], [$o['hargaSatuan'], $o['jmlBrgJasa'], $o['totalHarga'], $o['diskon'], $o['cekDppLain'], $o['tarifPpn'], $o['brgJasa']]);
        // Passphrase tidak pernah tersimpan di mana pun.
        $this->assertStringNotContainsString(self::RAHASIA, json_encode([DB::table('kiriman_pajak')->get(), DB::table('jejak_audit')->get(), DB::table('sambungan')->get()]));
        // Klik kedua tidak mengirim lagi.
        $this->kirim('faktur', ['pilih' => [(string) $f->id]])->assertSessionHas('galat');
        $this->assertSame(1, KirimanPajak::count());
        $status = 'APPROVED';
        $k = KirimanPajak::first();
        $this->post("/pajak/kiriman/{$k->id}/cek")->assertSessionHas('pesan');
        $this->assertSame('04002600000000012', $f->fresh()->nomor_faktur_pajak);
        $this->post("/pajak/kiriman/{$k->id}/batal", ['passphrase' => self::RAHASIA])->assertSessionHas('pesan');
        $this->assertSame(['batal', null], [$k->fresh()->status, $f->fresh()->nomor_faktur_pajak]);
    }

    public function test_putus_di_tengah_jalan_harus_dicek_dulu(): void
    {
        $f = $this->faktur();
        $this->sipajak(true);
        Http::fake(['staging-gateway-integration.sipajak.com/*' => fn () => throw new ConnectionException('timeout')]);
        $this->kirim('faktur', ['pilih' => [(string) $f->id]])->assertSessionHas('galat');
        $this->assertStringNotContainsString(self::RAHASIA, json_encode(session()->all()));
        $this->kirim('faktur', ['pilih' => 'bukan daftar'])->assertSessionHasErrors('pilih');
        $this->assertStringNotContainsString(self::RAHASIA, json_encode(session()->all()));
        $k = KirimanPajak::first();
        $this->assertSame(['tanya', true], [$k->status, $k->percobaan]);
        $this->kirim('faktur', ['pilih' => [(string) $f->id]])->assertSessionHas('galat');
        $this->assertSame(1, KirimanPajak::count());
        $this->post("/pajak/kiriman/{$k->id}/tandai", ['status' => 'disetujui', 'nomor' => '123'])->assertSessionHas('pesan');
        // Hasil percobaan tidak masuk ke fakturnya.
        $this->assertNull($f->fresh()->nomor_faktur_pajak);
    }

    public function test_ditolak_boleh_diulang_dan_bukti_potong_billing_spt(): void
    {
        $this->sipajak(false);
        $this->toko->update(['nik' => '3578000000000009']);
        $w = Pajak::where('kode_objek', '24-104-01')->first();
        MesinDokumen::simpan(['jenis' => 'biaya', 'kontak_id' => $this->toko->id, 'tanggal' => '2026-11-12', 'baris' => [['akun_id' => Peta::id('beban_lain_lain'), 'deskripsi' => 'Jasa servis', 'qty' => 1_0000, 'harga' => 1000000_00, 'potong_id' => $w->id]]], true);
        $isi = [];
        $sah = false;
        Http::fake(['gateway-integration.sipajak.com/*' => function (Kirim $r) use (&$isi, &$sah) {
            $j = basename(parse_url($r->url(), PHP_URL_PATH));
            $isi[$j] = $r->data();

            return Http::response(['data' => match ($j) {
                'create-bpu-a0-21' => $sah ? ['status' => '1', 'noBupot' => 'BP01', 'idBupot' => 'B1'] : ['status' => '0', 'message' => 'Passphrase salah'], 'create' => ['idBilling' => '826112345678901', 'tglKadaluarsa' => '2027-01-23'],
                'create-spt' => ['idSpt' => 'S1'], 'submit-spt' => ['ntte' => 'NTTE1'], 'verify-spt' => ['noBps' => $sah ? 'BPS-7' : null],
            }]);
        }]);
        $h = $this->get('/pajak/kirim?bulan=2026-11')->assertOk()->getContent();
        preg_match('/name="pilih\[\]" value="([^"]*pembayaran[^"]*|[^"]*dokumen[^"]*)"/', $h, $m);
        $kunci = html_entity_decode($m[1]);
        $this->kirim('bupot', ['pilih' => [$kunci]])->assertSessionHas('galat', '1 ditolak. Passphrase salah');
        $sah = true;
        $this->kirim('bupot', ['pilih' => [$kunci]])->assertSessionHas('pesan', '1 disetujui.');
        $this->assertEquals(['411124', '104', 20000, 'NIK', '3578000000000009'], [$isi['create-bpu-a0-21']['dataDetilBpu']['kap'], $isi['create-bpu-a0-21']['dataDetilBpu']['kjs'], $isi['create-bpu-a0-21']['dataDetilBpu']['pphDipotong'], $isi['create-bpu-a0-21']['fgNpwpNik'], $isi['create-bpu-a0-21']['nik']]);

        $this->post('/pajak/kirim', ['jenis' => 'billing', 'bulan' => '2026-11', 'kode' => '411124-104', 'jumlah' => '20.000'])->assertSessionHas('pesan', '1 disetujui.');
        $this->assertSame([20000, '11112026', '411124', '104'], [$isi['create']['billingAmount'], $isi['create']['detail'][0]['periode'], $isi['create']['detail'][0]['kdMAP'], $isi['create']['detail'][0]['kjs']]);
        $this->assertArrayNotHasKey('passphrasePenandatangan', $isi['create']);
        // Kode yang sama ditolak selama masih berlaku, kecuali disengaja; setelah kedaluwarsa boleh dibuat lagi.
        $lagi = ['jenis' => 'billing', 'bulan' => '2026-11', 'kode' => '411124-104', 'jumlah' => '20.000'];
        $this->post('/pajak/kirim', $lagi)->assertSessionHas('galat');
        $this->post('/pajak/kirim', $lagi + ['lagi' => 1])->assertSessionHas('pesan', '1 disetujui.');
        $this->post('/pajak/kirim', $lagi + ['lagi' => 1])->assertSessionHas('galat');
        $this->travelTo('2027-01-24 10:00:00');
        $this->post('/pajak/kirim', $lagi)->assertSessionHas('pesan', '1 disetujui.');
        $this->travelTo('2026-12-24 10:00:00');
        $this->post('/pajak/kirim', ['jenis' => 'billing', 'bulan' => '2026-11', 'kode' => 'x', 'jumlah' => '1'])->assertSessionHasErrors('kode');

        $this->kirim('spt', ['bulan' => '2026-12'])->assertSessionHas('galat', 'Masa pajak itu belum selesai.');
        $this->kirim('spt', [])->assertSessionHas('pesan', '1 menunggu DJP.');
        $this->assertSame(['S1', '1111', '2026', 'VAT_VATR'], [$isi['submit-spt']['idSpt'], $isi['submit-spt']['msPjk'], $isi['submit-spt']['thnPjk'], $isi['submit-spt']['jenisSpt']]);
        $k = KirimanPajak::where('jenis', 'spt')->first();
        $this->post("/pajak/kiriman/{$k->id}/cek");
        $this->assertSame(['disetujui', 'BPS-7'], [$k->fresh()->status, $k->fresh()->nomor]);
        $this->get('/pajak/kirim?bulan=2026-11')->assertSee('826112345678901')->assertSee('BPS-7');
    }

    public function test_cadangan_yang_dipulihkan_tetap_tahu_yang_sudah_dikirim(): void
    {
        // Nomor faktur di basis data bergeser, supaya nomor lama dan baru tidak kebetulan sama.
        $lain = $this->faktur();
        $f = MesinDokumen::simpan(['jenis' => 'faktur_jual', 'kontak_id' => $this->budi->id, 'tanggal' => '2026-11-11', 'baris' => [['produk_id' => $lain->baris[0]->produk_id, 'qty' => 1_0000, 'harga' => 600000_00, 'pajak_id' => $this->ppn()->id]]], true);
        $this->assertNotSame($lain->id, $f->id);
        KirimanPajak::create(['jenis' => 'faktur', 'kunci' => (string) $f->id, 'dokumen_id' => $f->id, 'status' => 'disetujui', 'percobaan' => false, 'isi' => []]);
        KirimanPajak::create(['jenis' => 'bupot', 'kunci' => "/dokumen/{$f->id}|{$this->ppn()->id}|1", 'status' => 'disetujui', 'percobaan' => false, 'isi' => []]);
        MesinToko::simpanAtur('shopee', ['akun_id' => Peta::id('bank'), 'pajak_id' => $this->ppn()->id]);
        $z = tempnam(sys_get_temp_dir(), 'cd');
        Cadangan::buat($z);
        $p = Cadangan::pulihkan($z, User::first());
        Konteks::pakai($p);
        $k = KirimanPajak::where('jenis', 'faktur')->first();
        $this->assertNotSame($f->id, $k->dokumen_id);
        $this->assertSame((string) $k->dokumen_id, $k->kunci);
        $pajak = Pajak::where('nama', $this->ppn()->nama)->value('id');
        $this->assertSame("/dokumen/{$k->dokumen_id}|{$pajak}|1", KirimanPajak::where('jenis', 'bupot')->value('kunci'));
        $a = MesinToko::atur('shopee');
        $this->assertSame([Peta::id('bank'), $pajak], [$a['akun_id'], $a['pajak_id']]);
    }

    public function test_simulasi_hanya_di_contoh_dan_nomornya_tidak_masuk_faktur(): void
    {
        $this->get('/sambungan/baru/pajak/simulasi')->assertNotFound();
        $u = User::create(['name' => 'P', 'email' => 'c@contoh.test', 'password' => 'rahasia-123']);
        Konteks::pakai(null);
        $p = DataContoh::buat($u);
        $this->actingAs($u->fresh());
        Konteks::pakai($p);
        $this->post('/sambungan/baru/pajak/simulasi', ['nama' => 'Coba', 'aktif' => 1])->assertSessionHas('pesan');
        $f = Dokumen::with('kontak', 'baris.pajakRef')->where('jenis', 'faktur_jual')->where('pajak', '>', 0)->whereNull('nomor_faktur_pajak')->get()->first(fn ($d) => ! Coretax::masalah($d));
        $b = $f->tanggal->format('Y-m');
        $this->get("/pajak/kirim?bulan={$b}")->assertSee('Ini simulasi');
        $this->kirim('faktur', ['bulan' => $b, 'passphrase' => 'salah', 'pilih' => [(string) $f->id]])->assertSessionHas('galat');
        $this->post('/pajak/kirim', ['jenis' => 'faktur', 'bulan' => $b, 'passphrase' => 'x', 'pilih' => [(string) $f->id]])->assertSessionHas('pesan', '1 disetujui.');
        $this->assertNull($f->fresh()->nomor_faktur_pajak);
        $this->assertStringStartsWith('SIMULASI-', KirimanPajak::latest('id')->value('nomor'));
    }
}
