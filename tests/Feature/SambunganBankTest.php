<?php

namespace Tests\Feature;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\MesinMutasi;
use App\Akuntansi\Peta;
use App\Models\Akun;
use App\Models\Anggota;
use App\Models\AturanBank;
use App\Models\MutasiBank;
use App\Models\Pemberitahuan;
use App\Models\Peran;
use App\Models\Sambungan;
use App\Models\User;
use App\Sambungan\Bank\Snap;
use App\Sambungan\Pelaksana;
use App\Support\DataContoh;
use App\Support\Pemeriksa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Kirim;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\BukaPerusahaan;
use Tests\TestCase;

class SambunganBankTest extends TestCase
{
    use BukaPerusahaan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buka();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-24 10:00:00');
    }

    private function moota(array $meta = []): Sambungan
    {
        $this->post('/sambungan/baru/bank/moota', ['nama' => 'BCA lewat Moota', 'token' => 'tok-rahasia', 'rekening' => 'bk1', 'rahasia_kabar' => 'kabar', 'akun_id' => Peta::id('bank'), 'mulai' => '2026-12-20', 'aktif' => 1] + $meta)->assertSessionHas('pesan');

        return Sambungan::latest('id')->first();
    }

    private function baris(string $id, string $tgl, string $ket, int $n, string $t = 'CR'): array
    {
        return ['mutation_id' => $id, 'bank_id' => 'bk1', 'date' => $tgl, 'description' => $ket, 'amount' => (string) $n, 'type' => $t, 'balance' => '1000000.00'];
    }

    public function test_mutasi_masuk_sekali_lunasi_faktur_dan_kunci_tersimpan_terenkripsi(): void
    {
        $f = MesinDokumen::simpan(['jenis' => 'faktur_jual', 'kontak_id' => $this->budi->id, 'tanggal' => '2026-12-21', 'baris' => [['deskripsi' => 'Jasa', 'akun_id' => Peta::id('pendapatan_jasa'), 'qty' => 10000, 'harga' => 150000_00]]], true);
        $s = $this->moota(['cocokkan' => 1, 'jeda' => 15]);
        $this->assertStringNotContainsString('tok-rahasia', DB::table('sambungan')->value('isi'));
        $this->get("/sambungan/{$s->id}")->assertOk()->assertDontSee('tok-rahasia');
        $isi = [$this->baris('m1', '2026-12-22', 'TRSF E-BANKING CR '.str_replace('/', ' ', $f->nomor).' BUDI', 150000), $this->baris('m2', '2026-12-23', 'BIAYA ADM', 15000, 'DB'), $this->baris('m0', '2026-12-10', 'SEBELUM MULAI', 1000)];
        Http::fake(['app.moota.co/api/v2/mutation*' => fn (Kirim $r) => $r->hasHeader('Authorization', 'Bearer tok-rahasia') && $r['page'] == 1
            ? Http::response(['data' => array_slice($isi, 0, 2), 'last_page' => 2]) : Http::response(['data' => array_slice($isi, 2), 'last_page' => 2])]);
        $this->post("/sambungan/{$s->id}/tarik")->assertSessionHas('pesan', '2 mutasi baru, 0 sudah ada, 1 langsung dicatat.');
        $this->post("/sambungan/{$s->id}/tarik")->assertSessionHas('pesan', '0 mutasi baru, 2 sudah ada, 0 langsung dicatat.');
        $this->assertSame([150000_00, -15000_00], MutasiBank::orderBy('id')->pluck('jumlah')->all());
        $this->assertSame('lunas', $f->fresh()->status);
        foreach (Pemeriksa::jalankan() as $x) {
            $this->assertTrue($x[1], $x[0]);
        }
        // Berkas dari internet banking untuk hari yang sama tidak menggandakan yang sudah diambil otomatis.
        $berkas = [['tanggal' => '2026-12-22', 'keterangan' => 'KR OTOMATIS TRSF', 'jumlah' => 150000_00, 'saldo' => 5], ['tanggal' => '2026-12-22', 'keterangan' => 'KR OTOMATIS TRSF', 'jumlah' => 150000_00, 'saldo' => 6]];
        $akun = Akun::find(Peta::id('bank'));
        $this->assertSame([1, 1, 0], MesinMutasi::masukkan($akun, $berkas));
        $this->assertSame([0, 2, 0], MesinMutasi::masukkan($akun, $berkas));
    }

    public function test_mutasi_di_bulan_yang_ditutup_tidak_menghentikan_yang_lain(): void
    {
        AturanBank::create(['nama' => 'Admin', 'arah' => 'keluar', 'mengandung' => 'BIAYA ADM', 'akun_id' => Peta::id('beban_lain_lain'), 'otomatis' => true, 'aktif' => true, 'urutan' => 1]);
        Konteks::perusahaan()->update(['kunci_sampai' => '2026-11-30']);
        $akun = Akun::find(Peta::id('bank'));
        $h = MesinMutasi::masukkan($akun, [['id' => 'a', 'tanggal' => '2026-11-30', 'keterangan' => 'BIAYA ADM', 'jumlah' => -15000_00, 'saldo' => null], ['id' => 'b', 'tanggal' => '2026-12-02', 'keterangan' => 'BIAYA ADM', 'jumlah' => -15000_00, 'saldo' => null]], 'moota:1', true);
        $this->assertSame([2, 0, 1], $h);
        $this->assertSame(['baru', 'cocok'], MutasiBank::orderBy('id')->pluck('status')->all());
        $this->assertSame(-15000_00, MesinJurnal::saldo($akun->id));
    }

    public function test_gagal_terlihat_dan_dikabarkan_sekali(): void
    {
        $s = $this->moota();
        Http::fake(['*' => Http::response(['message' => 'Unauthenticated tok-rahasia'], 401)]);
        foreach ([1, 2] as $x) {
            $this->post("/sambungan/{$s->id}/tarik")->assertSessionHas('galat', 'Moota menolak kunci atau izinnya. Periksa isian sambungan.');
        }
        $this->assertSame(1, Pemberitahuan::where('jenis', 'galat')->count());
        $this->assertNull($s->fresh()->terakhir_pada);
        $this->get('/sambungan')->assertSee('Gagal');
        // Jadwal menghormati jeda.
        $this->assertFalse(Pelaksana::waktunya($s->fresh()));
        $this->travel(61)->minutes();
        $this->assertTrue(Pelaksana::waktunya($s->fresh()));
        Http::fake(['*' => Http::response(['data' => []])]);
    }

    public function test_webhook_hanya_diterima_dengan_tanda_tangan(): void
    {
        $s = $this->moota();
        Http::fake(['*' => Http::response(['data' => [$this->baris('m9', '2026-12-24', 'MASUK', 70000)]])]);
        $isi = '[{"amount":99999999}]';
        $kirim = fn (string $ttd, string $kode) => $this->call('POST', "/api/sambungan/{$kode}", [], [], [], ['HTTP_SIGNATURE' => $ttd, 'CONTENT_TYPE' => 'application/json'], $isi);
        $kirim('salah', $s->kode)->assertForbidden();
        $kirim('x', str_repeat('a', 40))->assertNotFound();
        $this->assertSame(0, MutasiBank::count());
        $kirim(hash_hmac('sha256', $isi, 'kabar'), $s->kode)->assertOk();
        // Nilai diambil dari layanannya, bukan dari isi pemberitahuan.
        $this->assertSame([70000_00], MutasiBank::pluck('jumlah')->all());
    }

    public function test_snap_bertanda_tangan_benar(): void
    {
        // Contoh dari dokumentasi BRI: sidik isi {"hello":"world"}.
        $this->assertSame('93a23971a914e5eacbf0a8d25154cda309c3c1c72fbb9914d47c60f3cb681588', hash('sha256', '{"hello":"world"}'));
        $this->post('/sambungan/baru/bank/snap', ['nama' => 'BCA', 'bank' => 'bca', 'client_key' => 'ck', 'client_secret' => 'cs', 'partner_id' => 'KBBABCINDO', 'kanal' => '95051', 'rekening' => '1234567890', 'akun_id' => Peta::id('bank'), 'mulai' => '2026-12-01', 'aktif' => 1])->assertSessionHas('galat', 'Tersimpan, tetapi belum aktif. Isi Kunci pribadi RSA dulu.');
        $s = Sambungan::first();
        $this->post("/sambungan/{$s->id}/kunci")->assertSessionHas('pesan');
        $s->refresh();
        $publik = Snap::publik($s->isi['kunci_pribadi']);
        $this->get("/sambungan/{$s->id}")->assertSee('BEGIN PUBLIC KEY')->assertDontSee('BEGIN PRIVATE');
        $s->update(['aktif' => true]);
        $rentang = [];
        Http::fake([
            'sandbox.bca.co.id/openapi/v1.0/access-token/b2b' => function (Kirim $r) use ($publik) {
                $ok = openssl_verify('ck|'.$r->header('X-TIMESTAMP')[0], base64_decode($r->header('X-SIGNATURE')[0]), $publik, OPENSSL_ALGO_SHA256) === 1 && $r['grantType'] === 'client_credentials';

                return $ok ? Http::response(['accessToken' => 'akses', 'expiresIn' => '900']) : Http::response(['responseCode' => '4017300'], 401);
            },
            'sandbox.bca.co.id/openapi/v1.0/bank-statement' => function (Kirim $r) use (&$rentang) {
                $harus = base64_encode(hash_hmac('sha512', 'POST:/openapi/v1.0/bank-statement:akses:'.strtolower(hash('sha256', $r->body())).':'.$r->header('X-TIMESTAMP')[0], 'cs', true));
                if ($r->header('X-SIGNATURE')[0] !== $harus || $r->header('CHANNEL-ID')[0] !== '95051' || ! ctype_digit($r->header('X-EXTERNAL-ID')[0])) {
                    return Http::response(['responseCode' => '4011400', 'responseMessage' => 'Unauthorized. Signature'], 401);
                }
                $rentang[] = [$r['fromDateTime'], $r['toDateTime']];
                if (count($rentang) === 2) {
                    return Http::response(['responseCode' => '4041401', 'responseMessage' => 'Transaction Not Found'], 404);
                }
                $x = ['amount' => ['value' => '250000.50', 'currency' => 'IDR'], 'transactionDate' => '2026-12-23T00:00:00+07:00', 'remark' => 'TRSF  E-BANKING', 'type' => 'CREDIT'];

                return Http::response(['responseCode' => '2001400', 'detailData' => [$x, $x, ['type' => 'DEBIT'] + $x]]);
            },
        ]);
        $this->assertSame('3 mutasi baru, 0 sudah ada, 0 langsung dicatat.', Pelaksana::sinkron($s));
        $this->assertSame([25000050, 25000050, -25000050], MutasiBank::orderBy('id')->pluck('jumlah')->all());
        $this->assertSame(['2026-12-01T00:00:00+07:00', '2026-12-24T00:00:00+07:00'], $rentang[0]);
        // Rentang kosong bukan kesalahan.
        $this->assertSame('0 mutasi baru, 0 sudah ada, 0 langsung dicatat.', Pelaksana::sinkron($s->fresh()));
        $s->simpanIsi(['server' => 'https://169.254.169.254']);
        $this->expectException(GalatAkuntansi::class);
        $s->fresh()->penyedia()->uji();
    }

    public function test_simulasi_hanya_di_perusahaan_contoh(): void
    {
        $this->get('/sambungan')->assertOk()->assertDontSee('Simulasi bank');
        $this->get('/sambungan/baru/bank/simulasi')->assertNotFound();
        $this->post('/sambungan/baru/bank/simulasi', ['nama' => 'x', 'aktif' => 1])->assertNotFound();
        $u = User::create(['name' => 'P', 'email' => 'c@contoh.test', 'password' => 'rahasia-123']);
        Konteks::pakai(null);
        $p = DataContoh::buat($u);
        $this->actingAs($u->fresh());
        Konteks::pakai($p);
        $this->get('/sambungan')->assertSee('Simulasi bank');
        $this->get('/sambungan/baru/bank/simulasi')->assertSee('tidak ada pihak luar');
        $this->post('/sambungan/baru/bank/simulasi', ['nama' => 'Bank coba', 'akun_id' => Peta::id('bank'), 'mulai' => '2026-12-01', 'cocokkan' => 1, 'aktif' => 1])->assertSessionHas('pesan');
        $this->artisan('akuntansi:sambungan')->assertSuccessful();
        Konteks::pakai($p);
        $this->assertGreaterThan(3, MutasiBank::where('sumber', 'simulasi')->count());
        $this->assertSame(1, MutasiBank::where('sumber', 'simulasi')->where('status', 'cocok')->where('keterangan', 'like', '%TRSF E-BANKING CR %/%')->count());
        $this->get('/kas/'.Peta::id('bank').'/mutasi')->assertSee('Simulasi');
        foreach (Pemeriksa::jalankan() as $x) {
            $this->assertTrue($x[1], $x[0]);
        }
    }

    public function test_peran_lain_tidak_bisa_membuka_kunci(): void
    {
        $s = $this->moota();
        $g = User::create(['name' => 'G', 'email' => 'g@contoh.test', 'password' => 'rahasia-123']);
        $peran = Peran::create(['nama' => 'Kasir', 'izin' => ['penjualan.lihat', 'penjualan.buat']]);
        Anggota::create(['perusahaan_id' => $this->usaha->id, 'user_id' => $g->id, 'peran_id' => $peran->id]);
        $this->actingAs($g);
        $this->get("/sambungan/{$s->id}")->assertForbidden();
        $this->post("/sambungan/{$s->id}/tarik")->assertForbidden();
        // Perusahaan lain tidak melihatnya.
        $this->buka(['nama' => 'Lain']);
        $this->get("/sambungan/{$s->id}")->assertNotFound();
    }
}
