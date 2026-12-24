<?php

namespace Tests\Feature;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\Peta;
use App\Laporan\Laporan;
use App\Models\Akun;
use App\Models\Anggota;
use App\Models\Dokumen;
use App\Models\Integrasi;
use App\Models\Jurnal;
use App\Models\Kontak;
use App\Models\Pembayaran;
use App\Models\Peran;
use App\Models\Perusahaan;
use App\Models\Produk;
use App\Models\TautanBayar;
use App\Models\User;
use App\Support\Cadangan;
use App\Support\DataContoh;
use App\Support\Pemeriksa;
use App\Support\Pengimpor;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\BukaPerusahaan;
use Tests\TestCase;

/** Alur lewat peramban dan API, termasuk hak akses dan batas antarperusahaan. */
class HttpTest extends TestCase
{
    use BukaPerusahaan, RefreshDatabase;

    private function sebagai(string $peran): User
    {
        $u = User::create(['name' => $peran, 'email' => str_replace(' ', '', $peran).'@contoh.test', 'password' => 'rahasia-123']);
        Anggota::create(['perusahaan_id' => $this->usaha->id, 'user_id' => $u->id, 'peran_id' => Peran::where('nama', $peran)->value('id')]);

        return $u;
    }

    private function semuaBeres(): void
    {
        foreach (Pemeriksa::jalankan() as [$judul, $beres, $ket]) {
            $this->assertTrue($beres, "{$judul}: {$ket}");
        }
    }

    public function test_daftar_lalu_membuat_perusahaan_dan_faktur(): void
    {
        $this->get('/')->assertRedirect('/masuk');
        $this->get('/masuk')->assertRedirect('/daftar');
        $this->post('/daftar', ['name' => 'Ani', 'email' => 'Ani@Contoh.test', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123'])->assertRedirect();
        $this->get('/')->assertRedirect('/perusahaan/baru');
        $this->get('/perusahaan/baru')->assertOk()->assertSee('Dibuat Oleh : Harindra Darmawan. Powered By', false);
        $this->post('/perusahaan', ['nama' => 'Usaha Ani', 'bentuk_usaha' => 'pt', 'bidang' => 'dagang', 'bulan_awal' => 1, 'metode_hpp' => 'rata', 'pkp' => 1])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Usaha Ani')->assertSee('https://vibetool.id', false);
        Konteks::pakai(Perusahaan::first());

        $this->post('/data/kontak', ['nama' => 'CV Pelanggan', 'pelanggan' => 1, 'termin_hari' => 30])->assertSessionHasNoErrors();
        $k = Kontak::where('nama', 'CV Pelanggan')->first();
        $this->assertNotNull($k);
        $this->post('/produk', ['nama' => 'Teh kotak', 'jenis' => 'barang', 'satuan' => 'pcs', 'lacak' => 'tidak', 'harga_jual' => '5.000', 'harga_beli' => '3.000', 'dijual' => 1, 'dibeli' => 1, 'aktif' => 1, 'stok_awal' => '100', 'tanggal_awal' => '2026-01-01', 'gudang_awal' => \App\Models\Gudang::utama()->id])->assertSessionHasNoErrors();
        $p = Produk::where('nama', 'Teh kotak')->first();
        $this->assertSame(1000000, $p->stok);

        $ke = $this->postJson('/dokumen/baru/faktur_jual', ['posting' => true, 'tanggal' => '2026-02-01', 'kontak_id' => $k->id, 'baris' => [['produk_id' => $p->id, 'qty' => 10, 'harga' => 5000, 'pajak_id' => $this->ppn()->id]]])->assertOk()->json('ke');
        $f = Dokumen::where('jenis', 'faktur_jual')->first();
        $this->assertSame(55500_00, $f->total);
        $this->get($ke)->assertOk()->assertSee('Rp55.500');
        $this->post('/bayar/terima', ['tanggal' => '2026-02-10', 'kontak_id' => $k->id, 'metode' => 'transfer', 'mata_uang' => 'IDR', 'akun_kas_id' => Peta::id('bank'), 'alokasi' => [$f->id => ['jumlah' => '55.500']]])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('lunas', $f->fresh()->status);
        $this->periksaBuku();
        $this->get("/dokumen/{$f->id}/cetak")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // Pesan salah sampai ke layar dengan bahasa biasa.
        $this->postJson('/dokumen/baru/faktur_jual', ['posting' => true, 'tanggal' => '2026-02-01', 'kontak_id' => $k->id, 'baris' => [['produk_id' => $p->id, 'qty' => 1000, 'harga' => 5000]]])->assertStatus(422)->assertJsonFragment(['pesan' => 'Stok Teh kotak tidak cukup per 2026-02-01: tersedia 90, diminta 1.000.']);
    }

    public function test_kasir_menolak_uang_kurang_dan_menghitung_kembalian(): void
    {
        $this->buka();
        $p = $this->barang();
        $this->dok('faktur_beli', [[$p, 10, 10000]], today()->toDateString());
        $isi = ['akun_kas_id' => Peta::id('kas'), 'baris' => [['produk_id' => $p->id, 'qty' => 2, 'harga' => 15000]]];
        $this->postJson('/kasir', $isi + ['diterima' => 20000])->assertStatus(422);
        $this->assertSame(0, Dokumen::where('jenis', 'faktur_jual')->count());
        $r = $this->postJson('/kasir', $isi + ['diterima' => 50000])->assertOk();
        $this->assertEquals(20000, $r->json('kembali'));
        $this->get($r->json('struk'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(30000_00, $this->saldo('kas'));
        $this->periksaBuku();
    }

    public function test_jurnal_harus_seimbang_dan_periode_terkunci(): void
    {
        $this->buka();
        $kas = Peta::id('kas');
        $modal = Peta::id('modal');
        $isi = fn ($d, $k) => ['posting' => true, 'jenis' => 'umum', 'tanggal' => '2026-03-01', 'keterangan' => 'Setor', 'baris' => [['akun_id' => $kas, 'debit' => $d, 'kredit' => 0], ['akun_id' => $modal, 'debit' => 0, 'kredit' => $k]]];
        $this->postJson('/jurnal', $isi(1000, 900))->assertStatus(422);
        $this->postJson('/jurnal', $isi(1000, 1000))->assertOk();
        $j = Jurnal::where('keterangan', 'Setor')->first();
        $this->putJson("/jurnal/{$j->id}", $isi(2500, 2500))->assertOk();
        $this->assertSame(2500_00, $this->saldo('kas'));
        $this->post('/tutup-buku/kunci', ['kunci_sampai' => '2026-03-31'])->assertSessionHas('pesan');
        $this->postJson('/jurnal', $isi(1000, 1000))->assertStatus(422);
        $this->assertSame(2500_00, $this->saldo('kas'));
    }

    public function test_peran_membatasi_halaman_dan_tindakan(): void
    {
        $this->buka();
        $p = $this->barang();
        $this->dok('faktur_beli', [[$p, 10, 10000]]);
        $f = $this->dok('faktur_jual', [[$p, 1, 15000]]);
        $this->actingAs($this->sebagai('Kasir'));
        $this->get('/kasir')->assertOk();
        $this->get("/dokumen/{$f->id}")->assertOk()->assertDontSee('Jurnal otomatis');
        foreach (['/gaji', '/jurnal', '/pengaturan', '/kas', '/laporan/laba_rugi', '/laporan/gaji', '/pajak', '/pengaturan/cadangan/unduh', '/dokumen/daftar/faktur_beli'] as $u) {
            $this->assertSame(403, $this->get($u)->getStatusCode(), $u);
        }
        $this->post("/dokumen/{$f->id}/batal")->assertForbidden();
        $this->post('/pengaturan/pengguna', ['name' => 'x', 'email' => 'x@x.test', 'peran_id' => 1])->assertForbidden();
        $this->actingAs($this->sebagai('Hanya melihat'));
        $this->get('/laporan/laba_rugi')->assertOk();
        $this->get('/laporan/gaji')->assertForbidden();
        $this->post('/catat', [])->assertForbidden();
        $this->postJson('/dokumen/baru/faktur_jual', [])->assertForbidden();
    }

    public function test_data_perusahaan_lain_tidak_bisa_dibuka(): void
    {
        $this->buka();
        $p = $this->barang();
        $this->dok('faktur_beli', [[$p, 10, 10000]]);
        $f = $this->dok('faktur_jual', [[$p, 1, 15000]]);
        $b = $this->bayar($f);
        $j = Jurnal::first()->id;
        $kontak = $this->budi->id;
        $bank = Peta::id('bank');
        $this->buka(['nama' => 'Usaha Lain']);
        foreach (["/dokumen/{$f->id}", "/dokumen/{$f->id}/cetak", "/pembayaran/{$b->id}", "/jurnal/{$j}", "/kontak/{$kontak}", "/produk/{$p->id}", "/data/kontak/{$kontak}", "/kas/{$bank}/mutasi"] as $u) {
            $this->assertSame(404, $this->get($u)->getStatusCode(), $u);
        }
        $this->postJson('/dokumen/baru/faktur_jual', ['posting' => true, 'tanggal' => '2026-03-01', 'kontak_id' => $kontak, 'baris' => [['deskripsi' => 'x', 'akun_id' => Peta::id('pendapatan'), 'qty' => 1, 'harga' => 1000]]])->assertStatus(404);
        $this->postJson('/dokumen/baru/faktur_jual', ['posting' => true, 'tanggal' => '2026-03-01', 'kontak_id' => $this->budi->id, 'baris' => [['produk_id' => $p->id, 'qty' => 1, 'harga' => 1000]]])->assertStatus(404);
        $this->post('/bayar/terima', ['tanggal' => '2026-03-01', 'kontak_id' => $this->budi->id, 'metode' => 'transfer', 'akun_kas_id' => $bank, 'uang_muka' => '1.000'])->assertStatus(404);
        $this->post("/dokumen/{$f->id}/batal")->assertNotFound();
        $this->assertSame(0, Dokumen::count());
    }

    public function test_masuk_dengan_dua_langkah(): void
    {
        $this->buka();
        $u = $this->pemilik;
        $this->get('/akun-saya')->assertOk();
        $r = session('rahasia_2fa');
        $this->post('/akun-saya/dua-langkah', ['kode' => '000000'])->assertSessionHasErrors();
        $this->post('/akun-saya/dua-langkah', ['kode' => Totp::kode($r)])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $u->fresh()->pakai_2fa);
        $this->post('/keluar');
        $this->post('/masuk', ['email' => $u->email, 'password' => 'salah'])->assertSessionHasErrors();
        $this->post('/masuk', ['email' => $u->email, 'password' => 'rahasia-sekali'])->assertRedirect('/masuk/kode');
        $this->assertGuest();
        $this->post('/masuk/kode', ['kode' => '111111'])->assertSessionHasErrors();
        $this->travel(31)->seconds();
        $this->post('/masuk/kode', ['kode' => Totp::kode($r)]);
        $this->assertAuthenticatedAs($u);
    }

    public function test_api_dengan_kunci(): void
    {
        $this->buka();
        $this->post('/pengaturan/kunci-api', ['nama' => 'Toko', 'tulis' => 1]);
        $tulis = session('kunci_baru');
        $this->post('/pengaturan/kunci-api', ['nama' => 'Baca']);
        $baca = session('kunci_baru');
        $bank = Peta::id('bank');
        $jual = Peta::id('pendapatan');
        $this->getJson('/api/v1/kontak')->assertStatus(401);
        $this->withToken('salah')->getJson('/api/v1/kontak')->assertStatus(401);
        $this->withToken($baca)->getJson('/api/v1/kontak')->assertOk()->assertJsonPath('jumlah', Kontak::withoutGlobalScopes()->count());
        $this->withToken($baca)->postJson('/api/v1/kontak', ['nama' => 'Tidak boleh'])->assertForbidden();
        $k = $this->withToken($tulis)->postJson('/api/v1/kontak', ['nama' => 'Dari API'])->assertCreated()->json('id');
        $d = $this->withToken($tulis)->postJson('/api/v1/dokumen/faktur_jual', ['tanggal' => '2026-04-01', 'kontak_id' => $k, 'baris' => [['akun_id' => $jual, 'deskripsi' => 'Jasa', 'qty' => 1.5, 'harga' => 200000]]])->assertCreated();
        $this->assertEquals(300000, $d->json('total'));
        $this->withToken($tulis)->postJson('/api/v1/pembayaran', ['arah' => 'terima', 'tanggal' => '2026-04-02', 'kontak_id' => $k, 'akun_kas_id' => $bank, 'alokasi' => [['dokumen_id' => $d->json('id'), 'jumlah' => 300000]]])->assertCreated();
        $this->withToken($baca)->getJson('/api/v1/dokumen/faktur_jual/'.$d->json('id'))->assertOk()->assertJsonPath('status', 'lunas');
        $this->withToken($baca)->getJson('/api/v1/laporan/neraca?sampai=2026-04-30')->assertOk()->assertJsonStructure(['judul', 'kolom', 'baris']);
    }

    public function test_pembayaran_daring_hanya_diterima_dengan_tanda_tangan_benar(): void
    {
        $this->buka();
        $f = $this->dok('faktur_jual', [[$this->barang('J', ['jenis' => 'jasa']), 2, 50000]], today()->toDateString());
        $this->get("/f/{$f->token}")->assertOk()->assertDontSee('Bayar sekarang');
        $this->post('/pengaturan/integrasi/midtrans', ['aktif' => 1, 'server_key' => '', 'akun_kas_id' => Peta::id('bank')])->assertSessionHas('galat');
        $this->post('/pengaturan/integrasi/midtrans', ['aktif' => 1, 'server_key' => 'SB-kunci', 'akun_kas_id' => Peta::id('bank')])->assertSessionHas('pesan');
        $this->assertStringNotContainsString('SB-kunci', $this->get('/pengaturan/integrasi')->getContent());
        $this->assertStringNotContainsString('SB-kunci', (string) \DB::table('integrasi')->value('isi'));
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/x'], 201)]);
        $this->get("/f/{$f->token}")->assertSee('Bayar sekarang');
        $this->post("/f/{$f->token}/bayar")->assertRedirect('https://app.sandbox.midtrans.com/snap/v4/x');
        $kode = TautanBayar::value('kode');
        $isi = ['order_id' => $kode, 'status_code' => '200', 'gross_amount' => '100000.00', 'transaction_status' => 'settlement'];
        $this->postJson('/api/bayar/midtrans', $isi + ['signature_key' => 'palsu'])->assertForbidden();
        $this->assertSame('terbuka', $f->fresh()->status);
        $sah = $isi + ['signature_key' => hash('sha512', $kode.'200'.'100000.00'.'SB-kunci')];
        $this->postJson('/api/bayar/midtrans', $sah)->assertOk();
        $this->postJson('/api/bayar/midtrans', $sah)->assertOk();
        Konteks::pakai($this->usaha);
        $this->assertSame('lunas', $f->fresh()->status);
        $this->assertSame(1, Pembayaran::count());
        $this->assertSame(100000_00, $this->saldo('bank'));
        $this->periksaBuku();
    }

    public function test_xendit_memeriksa_token(): void
    {
        $this->buka();
        $f = $this->dok('faktur_jual', [[$this->barang('J', ['jenis' => 'jasa']), 1, 50000]], today()->toDateString());
        $this->post('/pengaturan/integrasi/xendit', ['aktif' => 1, 'secret_key' => 'xnd_x', 'token_webhook' => 'tok', 'akun_kas_id' => Peta::id('bank')])->assertSessionHas('pesan');
        Http::fake(['api.xendit.co/*' => Http::response(['invoice_url' => 'https://checkout.xendit.co/web/x'])]);
        $this->post("/f/{$f->token}/bayar")->assertRedirect('https://checkout.xendit.co/web/x');
        $isi = ['external_id' => TautanBayar::value('kode'), 'status' => 'PAID', 'paid_amount' => 50000];
        $this->postJson('/api/bayar/xendit', $isi, ['x-callback-token' => 'salah'])->assertForbidden();
        $this->postJson('/api/bayar/xendit', $isi, ['x-callback-token' => 'tok'])->assertOk();
        Konteks::pakai($this->usaha);
        $this->assertSame('lunas', $f->fresh()->status);
    }

    public function test_semua_laporan_bisa_diunduh_dan_angkanya_sama(): void
    {
        $u = User::create(['name' => 'P', 'email' => 'p@contoh.test', 'password' => 'rahasia-123']);
        DataContoh::buat($u);
        Konteks::pakai(Perusahaan::first());
        $this->actingAs($u->fresh());
        $this->semuaBeres();
        foreach (Laporan::daftar() as $g) {
            foreach (array_keys($g) as $k) {
                foreach (['csv', 'xlsx', 'pdf'] as $j) {
                    if ($j === 'pdf' && ! in_array($k, ['neraca', 'laba_rugi', 'buku_besar', 'ppn', 'gaji', 'calk', 'umur_piutang'], true)) {
                        continue;
                    }
                    $r = $this->get("/laporan/{$k}?unduh={$j}");
                    $this->assertSame(200, $r->getStatusCode(), "{$k}.{$j} ".$r->exception?->getMessage());
                    $this->assertStringStartsWith(['csv' => "\xEF\xBB\xBF", 'xlsx' => 'PK', 'pdf' => '%PDF'][$j], $r->getContent(), "{$k}.{$j}");
                }
            }
        }
        $f = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($f, $this->get('/laporan/neraca?unduh=xlsx')->getContent());
        $s = collect(IOFactory::load($f)->getActiveSheet()->toArray(null, false, false))->keyBy(0);
        unlink($f);
        $t = Laporan::buat('neraca');
        $this->assertEquals($t->nilai('Jumlah aset') / 100, $s['Jumlah aset'][1]);
        $this->assertEquals($s['Jumlah aset'][1], $s['Jumlah kewajiban dan ekuitas'][1]);
    }

    public function test_templat_impor_bisa_langsung_diimpor(): void
    {
        $this->buka();
        foreach (['akun', 'kontak', 'produk', 'saldo_awal', 'faktur_beli', 'faktur_jual', 'biaya', 'jurnal', 'karyawan'] as $j) {
            $r = $this->get("/impor/templat/{$j}")->assertOk();
            $f = UploadedFile::fake()->createWithContent("{$j}.xlsx", $r->getContent());
            $x = $this->post('/impor', ['jenis' => $j, 'berkas' => $f]);
            $this->assertNull(session('galat'), "{$j}: ".session('galat'));
            $x->assertSessionHasNoErrors()->assertSessionHas('pesan');
        }
        $this->assertSame(500000, Produk::where('kode', 'BRG-001')->value('stok'));
        $this->periksaBuku();
        $csv = "Nama;Telepon\nToko CSV;0811\n;0812\n";
        $this->post('/impor', ['jenis' => 'kontak', 'berkas' => UploadedFile::fake()->createWithContent('a.csv', $csv)])->assertSessionHas('galat');
        $this->assertFalse(Kontak::where('nama', 'Toko CSV')->exists());
    }

    public function test_cadangan_dipulihkan_dengan_neraca_saldo_yang_sama(): void
    {
        $u = User::create(['name' => 'P', 'email' => 'p@contoh.test', 'password' => 'rahasia-123']);
        DataContoh::buat($u);
        $asal = Perusahaan::first();
        Konteks::pakai($asal);
        Integrasi::create(['jenis' => 'midtrans', 'isi' => ['server_key' => 'rahasia-sekali'], 'aktif' => true]);
        $saldo = fn () => array_map(fn ($b) => $b['sel'], Laporan::buat('neraca_saldo')->baris);
        $lama = $saldo();
        $dok = Dokumen::count();
        $f = tempnam(sys_get_temp_dir(), 'c');
        Cadangan::buat($f);
        $this->assertStringNotContainsString('rahasia-sekali', file_get_contents($f));
        $this->actingAs($u->fresh())->post('/cadangan/pulihkan', ['berkas' => new UploadedFile($f, 'cadangan.zip', 'application/zip', null, true)])->assertSessionHasNoErrors()->assertRedirect('/');
        $this->assertNull(session('galat'), (string) session('galat'));
        $baru = Perusahaan::whereKeyNot($asal->id)->first();
        Konteks::pakai($baru);
        $this->assertEquals($lama, $saldo());
        $this->assertSame($dok, Dokumen::count());
        $this->semuaBeres();
        $this->periksaBuku();
        // Buku pulihan tidak menunjuk ke buku asal.
        foreach (['dokumen' => 'kontak_id', 'jurnal_baris' => 'akun_id', 'stok_mutasi' => 'produk_id', 'pembayaran' => 'akun_kas_id'] as $t => $k) {
            $i = ['kontak_id' => 'kontak', 'akun_id' => 'akun', 'produk_id' => 'produk', 'akun_kas_id' => 'akun'][$k];
            $this->assertSame(0, \DB::table("{$t} as a")->join("{$i} as b", 'b.id', '=', "a.{$k}")->whereColumn('a.perusahaan_id', '!=', 'b.perusahaan_id')->count(), "{$t}.{$k}");
        }
        // Menghapus pulihan tidak menyentuh asalnya.
        $this->actingAs($u->fresh())->post('/pengaturan/hapus-perusahaan', ['nama' => 'salah'])->assertSessionHas('galat');
        $this->post('/pengaturan/hapus-perusahaan', ['nama' => $baru->nama])->assertRedirect('/')->assertSessionHas('pesan');
        $this->assertNull(Perusahaan::find($baru->id));
        Konteks::pakai($asal);
        $this->assertEquals($lama, $saldo());
    }

    public function test_coretax_xml_sah_dan_memuat_nilai_lain(): void
    {
        $this->buka(['npwp' => '0123456789012345']);
        $this->usaha->update(['npwp' => '0123456789012345']);
        $this->budi->update(['npwp' => '1234567890123456', 'alamat' => 'Jl. Uji 1', 'email' => 'a@b.test']);
        $this->dok('faktur_jual', [[$this->barang('J', ['jenis' => 'jasa', 'nama' => 'Jasa <uji> & rakit']), 1, 1200000, ['pajak_id' => $this->ppn()->id]]], '2026-05-10');
        $r = $this->get('/pajak/ekspor/faktur?bulan=2026-05');
        $this->assertSame(200, $r->getStatusCode(), (string) session('galat'));
        $x = simplexml_load_string($r->getContent());
        $this->assertNotFalse($x);
        $b = $x->ListOfTaxInvoice->TaxInvoice->ListOfGoodService->GoodService;
        $this->assertSame('Jasa <uji> & rakit', (string) $b->Name);
        $this->assertEquals(1200000, (float) $b->TaxBase);
        $this->assertEquals(1100000, (float) $b->OtherTaxBase);
        $this->assertEquals(12, (float) $b->VATRate);
        $this->assertEquals(132000, (float) $b->VAT);
    }

    public function test_tautan_pelanggan_dan_portal(): void
    {
        $this->buka();
        $j = $this->barang('J', ['jenis' => 'jasa']);
        $f = $this->dok('faktur_jual', [[$j, 1, 50000]], today()->toDateString());
        $draf = \App\Akuntansi\MesinDokumen::simpan(['jenis' => 'faktur_jual', 'tanggal' => today()->toDateString(), 'kontak_id' => $this->budi->id, 'baris' => [['produk_id' => $j->id, 'qty' => 10000, 'harga' => 100]]], false);
        $p = $this->dok('penawaran', [[$j, 1, 75000]], today()->toDateString());
        $this->post("/kontak/{$this->budi->id}/portal");
        $t = $this->budi->fresh()->token;
        $this->post('/keluar');
        $this->get("/f/{$f->token}")->assertOk()->assertSee($f->nomor)->assertHeader('X-Robots-Tag', 'noindex');
        $this->get("/f/{$f->token}/pdf")->assertOk();
        $this->assertNotNull($f->fresh()->dilihat_pada);
        $this->get("/f/{$draf->token}")->assertNotFound();
        $this->get('/f/'.str_repeat('a', 40))->assertNotFound();
        $this->get("/p/{$t}")->assertOk()->assertSee($f->nomor)->assertDontSee($draf->nomor);
        $this->post("/f/{$p->token}/jawab", ['jawab' => 'setuju', 'nama' => 'Budi'])->assertSessionHas('pesan');
        $this->post("/f/{$p->token}/jawab", ['jawab' => 'tolak', 'nama' => 'Budi']);
        $this->assertSame('setuju', $p->fresh()->meta['jawaban']);
    }

    public function test_impor_mutasi_bank_dan_rekonsiliasi(): void
    {
        $this->buka();
        $f = $this->dok('faktur_jual', [[$this->barang('J', ['jenis' => 'jasa']), 1, 50000]], '2026-05-01');
        $bank = Peta::id('bank');
        $csv = "Tanggal;Keterangan;Debit;Kredit;Saldo\n02/05/2026;TRF BUDI;0;50.000,00;50.000,00\n03/05/2026;BIAYA ADM;6.500,00;0;43.500,00\n";
        $unggah = fn () => $this->post("/kas/{$bank}/mutasi", ['berkas' => UploadedFile::fake()->createWithContent('m.csv', $csv)]);
        $unggah()->assertSessionHas('pesan');
        $unggah();
        $m = \App\Models\MutasiBank::orderBy('tanggal')->get();
        $this->assertCount(2, $m);
        $this->assertSame([50000_00, -6500_00], $m->pluck('jumlah')->all());
        $this->get("/kas/{$bank}/mutasi")->assertOk()->assertSee('Lunasi faktur ini');
        $this->post("/mutasi/{$m[0]->id}/faktur", ['dokumen_id' => $f->id])->assertSessionHas('pesan');
        $this->post("/mutasi/{$m[1]->id}/catat", ['akun_id' => Peta::id('biaya_bank')])->assertSessionHas('pesan');
        $this->assertSame('lunas', $f->fresh()->status);
        $this->assertSame(43500_00, $this->saldo('bank'));
        $b = \App\Models\JurnalBaris::where('akun_id', $bank)->pluck('id')->all();
        $this->post("/kas/{$bank}/rekonsiliasi", ['tanggal' => '2026-05-31', 'saldo_bank' => '40.000', 'pilih' => $b])->assertSessionHas('galat');
        $this->post("/kas/{$bank}/rekonsiliasi", ['tanggal' => '2026-05-31', 'saldo_bank' => '43.500', 'pilih' => $b])->assertSessionHas('pesan');
        $this->periksaBuku();
    }

    public function test_pengguna_baru_mendapat_sandi_sekali_dan_pemilik_terakhir_terlindungi(): void
    {
        $this->buka();
        $this->post('/pengaturan/pengguna', ['name' => 'Akuntan', 'email' => 'akuntan@contoh.test', 'peran_id' => Peran::where('nama', 'Akuntan')->value('id')])->assertSessionHas('sandi_baru');
        [$e, $s] = session('sandi_baru');
        $a = Anggota::where('user_id', $this->pemilik->id)->value('id');
        $this->post("/pengaturan/pengguna/{$a}", ['hapus' => 1])->assertSessionHas('galat');
        $this->post('/keluar');
        $this->post('/masuk', ['email' => $e, 'password' => $s])->assertRedirect('/');
        $this->get('/laporan/neraca')->assertOk();
        $this->get('/pengaturan/pengguna')->assertForbidden();
    }

    public function test_perintah_harian(): void
    {
        $this->buka();
        $j = $this->barang('J', ['jenis' => 'jasa']);
        $f = $this->dok('faktur_jual', [[$j, 1, 50000]], today()->subMonthNoOverflow()->toDateString());
        $this->post('/berulang', ['nama' => 'Langganan', 'dokumen_id' => $f->id, 'frekuensi' => 'bulanan', 'setiap' => 1, 'berikutnya' => today()->toDateString(), 'langsung_posting' => 1])->assertSessionHas('pesan');
        $this->artisan('akuntansi:harian')->assertSuccessful();
        $this->artisan('akuntansi:harian')->assertSuccessful();
        Konteks::pakai($this->usaha);
        $this->assertSame(2, Dokumen::where('jenis', 'faktur_jual')->count());
        $this->assertSame(today()->toDateString(), Dokumen::latest('id')->first()->tanggal->toDateString());
        $this->artisan('akuntansi:sandi', ['email' => $this->pemilik->email])->assertSuccessful();
    }

    public function test_asisten_membaca_laporan_lewat_perkakas(): void
    {
        $this->buka();
        $this->dok('faktur_jual', [[$this->barang('J', ['jenis' => 'jasa']), 1, 50000]], today()->toDateString());
        $this->postJson('/asisten', ['pesan' => [['dari' => 'saya', 'teks' => 'Laba?']]])->assertStatus(422);
        Integrasi::create(['jenis' => 'asisten', 'isi' => ['kunci' => 'k', 'model' => 'model-uji'], 'aktif' => true]);
        $minta = [];
        $jawab = [
            ['stop_reason' => 'tool_use', 'content' => [['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'buka_laporan', 'input' => ['laporan' => 'laba_rugi', 'dari' => today()->startOfMonth()->toDateString(), 'sampai' => today()->toDateString()]]]],
            ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Laba Rp50.000 menurut laba rugi.', 'citations' => null]]],
        ];
        $this->app->instance('asisten.http', new class($minta, $jawab) implements \Psr\Http\Client\ClientInterface
        {
            public function __construct(private array &$minta, private array $jawab) {}

            public function sendRequest(\Psr\Http\Message\RequestInterface $r): \Psr\Http\Message\ResponseInterface
            {
                $this->minta[] = json_decode((string) $r->getBody(), true);
                $j = array_shift($this->jawab) + ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'model-uji', 'stop_sequence' => null, 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]];

                return new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], json_encode($j));
            }
        });
        $this->postJson('/asisten', ['pesan' => [['dari' => 'saya', 'teks' => 'Berapa laba bulan ini?']]])->assertOk()->assertJson(['teks' => 'Laba Rp50.000 menurut laba rugi.']);
        $this->assertCount(2, $minta);
        $hasil = json_encode(end($minta[1]['messages']));
        $this->assertStringContainsString('tu_1', $hasil);
        $this->assertStringContainsString('50.000', str_replace('50000', '50.000', $hasil));
    }

    public function test_klaim_karyawan_sampai_diganti(): void
    {
        $this->buka();
        $pemilik = User::first();
        $k = $this->sebagai('Karyawan');
        $akun = \App\Models\Akun::where('tipe', 'beban')->whereDoesntHave('anak')->value('id');
        $this->actingAs($k)->get('/klaim')->assertOk();
        $this->get('/')->assertOk();
        $this->get('/pembayaran')->assertForbidden();
        $this->get('/dokumen/daftar/biaya')->assertForbidden();
        $this->post('/klaim', ['tanggal' => today()->toDateString(), 'akun_id' => $akun, 'jumlah' => '150.000', 'keterangan' => 'Bensin antar barang', 'nota' => \Illuminate\Http\UploadedFile::fake()->create('nota.pdf', 20, 'application/pdf')])->assertSessionHas('pesan');
        $d = Dokumen::where('jenis', 'biaya')->latest('id')->first();
        $this->assertSame(['draf', 15000000], [$d->status, $d->total]);
        $this->get("/klaim/{$d->id}/nota")->assertOk();
        $this->get("/dokumen/{$d->id}")->assertForbidden();
        $this->post('/klaim', ['tanggal' => today()->toDateString(), 'akun_id' => \App\Akuntansi\Peta::id('kas'), 'jumlah' => '1.000', 'keterangan' => 'Salah akun'])->assertSessionHas('galat');
        // Kabar pemeriksaan sampai ke pemilik, tetapi tidak ke karyawan.
        $this->get('/pemberitahuan')->assertDontSee('perlu diperiksa');
        $this->actingAs($this->sebagai('Kasir'))->get("/klaim/{$d->id}/nota")->assertForbidden();
        $this->actingAs($pemilik->fresh())->get('/pemberitahuan')->assertSee('perlu diperiksa');
        $this->get("/dokumen/{$d->id}")->assertOk()->assertSee('nota.pdf');
        $this->post("/dokumen/{$d->id}/sahkan")->assertSessionHasNoErrors();
        $this->assertSame('terbuka', $d->fresh()->status);
        $this->actingAs($k->fresh())->get('/klaim')->assertSee('Disetujui, belum dibayar');
    }

    public function test_jalur_untuk_aplikasi_hp(): void
    {
        $this->getJson('/aplikasi.json')->assertOk()->assertExactJson(['aplikasi' => 'akuntansi-vibetool', 'versi' => config('app.versi')]);
        $this->getJson('/pemberitahuan/baru')->assertUnauthorized();
        $u = \App\Models\User::create(['name' => 'Ani', 'email' => 'ani@hp.test', 'password' => 'rahasia-123']);
        \App\Support\DataContoh::buat($u);
        \App\Akuntansi\Konteks::pakai(\App\Models\Perusahaan::first());
        \App\Models\Pemberitahuan::query()->update(['dibaca_pada' => now()]);
        $a = \App\Models\Pemberitahuan::create(['jenis' => 'uji', 'judul' => 'Satu', 'tautan' => '/kontak/1']);
        $b = \App\Models\Pemberitahuan::create(['jenis' => 'uji', 'judul' => 'Dua', 'tautan' => 'https://jahat.test']);
        $j = $this->actingAs($u->fresh())->getJson('/pemberitahuan/baru?sesudah='.$a->id)->assertOk()->json();
        $this->assertSame($b->id, $j['terakhir']);
        $this->assertSame(['Dua'], array_column($j['data'], 'judul'));
        $this->assertSame('/pemberitahuan', $j['data'][0]['tautan']);
        // Mengambil untuk HP tidak menandai sudah dibaca di web.
        $this->assertSame(2, count($this->actingAs($u->fresh())->getJson('/pemberitahuan/baru')->json('data')));
    }
}
