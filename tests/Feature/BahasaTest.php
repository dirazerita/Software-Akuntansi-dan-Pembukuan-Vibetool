<?php

namespace Tests\Feature;

use App\Akuntansi\Konteks;
use App\Akuntansi\Uang;
use App\Laporan\Tabel;
use App\Models\Kontak;
use App\Models\Perusahaan;
use App\Models\User;
use App\Support\Bahasa;
use App\Support\DataContoh;
use App\Support\Ekspor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BahasaTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_pengguna_dan_isian_tidak_berubah(): void
    {
        Bahasa::pakai('en');
        $h = Bahasa::halaman('<html lang="id"><p>Nama: '.Bahasa::e('Toko Berkah').'</p><input value="Harga" placeholder="Harga"><textarea>Harga</textarea><script>var a = "Harga";</script><button x-text="n ? \'Pilih faktur dulu\' : \'bundel\'">Simpan</button></html>');
        $this->assertStringContainsString('Toko Berkah', $h);
        $this->assertStringContainsString('<input value="Harga" placeholder="Price">', $h);
        $this->assertStringContainsString('<textarea>Harga</textarea><script>var a = "Harga";</script>', $h);
        $this->assertStringContainsString("'Choose invoices first' : 'bundel'", $h);
        $this->assertStringContainsString('>Save</button>', $h);
        $this->assertStringContainsString('<html lang="en">', $h);
        $this->assertDoesNotMatchRegularExpression('/[\x{E000}\x{E001}]/u', $h);
        // Tanda dalam teks pengguna tetap diamankan.
        $this->assertStringContainsString('&lt;b&gt;', Bahasa::halaman('<p>'.Bahasa::e('<b>').'</p>'));
    }

    public function test_pola_akun_dan_nomor(): void
    {
        Bahasa::pakai('en');
        $this->assertSame('1010 Cash', Bahasa::t('1010 Kas'));
        $this->assertSame('Sales invoice INV/2026/07/0001, Kedai Senja', Bahasa::t('Faktur penjualan INV/2026/07/0001, Kedai Senja'));
        $this->assertSame('Not enough stock of Gula as of 1 Jan 2026: 2 available, 5 requested.', Bahasa::t('Stok Gula tidak cukup per 1 Jan 2026: tersedia 2, diminta 5.'));
        $this->assertSame('127 days', Bahasa::t('127 hari'));
        $this->assertSame('Kopi susu gula aren', Bahasa::t('Kopi susu gula aren'));
        $this->assertSame('one hundred twenty-one thousand point fifty rupiah', Uang::terbilang(12100050));
        Bahasa::pakai('id');
        $this->assertSame('Harga', Bahasa::t('Harga'));
        $this->assertSame('lima puluh ribu rupiah', Uang::terbilang(5000000));
    }

    public function test_pilih_bahasa_pesan_kesalahan_dan_ekspor(): void
    {
        $u = User::create(['name' => 'Ani', 'email' => 'ani@contoh.test', 'password' => 'rahasia-123']);
        DataContoh::buat($u);
        $this->get('/masuk')->assertSee('Kata sandi')->assertDontSee('Password');
        $this->from('/masuk')->post('/bahasa', ['bahasa' => 'en'])->assertRedirect('/masuk')->assertCookie('bahasa', 'en');
        $this->withCookie('bahasa', 'en')->get('/masuk')->assertSee('Password');
        $u = $u->fresh();
        $this->actingAs($u)->post('/bahasa', ['bahasa' => 'en']);
        $this->assertSame('en', $u->fresh()->bahasa);
        $this->actingAs($u->fresh())->post('/bahasa', ['bahasa' => 'xx'])->assertSessionHasErrors();
        $this->actingAs($u->fresh())->get('/laporan/neraca')->assertSee('Balance sheet')->assertSee('Dibuat Oleh : Harindra Darmawan. Powered By')->assertDontSee('Kewajiban');
        $this->actingAs($u->fresh())->from('/data/kontak/baru')->post('/data/kontak', [])->assertSessionHasErrors(['nama' => 'The name field is required.']);
        // Mencari akun dengan nama Inggrisnya, dan yang disimpan tetap nama aslinya.
        $a = $this->actingAs($u->fresh())->getJson('/cari/produk?hanya=akun&q=Rent')->json();
        $this->assertNotEmpty($a);
        $this->assertStringContainsStringIgnoringCase('rent', $a[0]['label']);
        $this->assertStringContainsStringIgnoringCase('sewa', $a[0]['nama']);

        Konteks::pakai(Perusahaan::first());
        $t = new Tabel('Neraca', '');
        $t->kolom = [['Akun', 'teks'], ['Jumlah', 'uang']];
        $t->baris = [['sel' => ['Piutang usaha', 100], 'jenis' => 'rinci', 'level' => 0]];
        Bahasa::pakai('en');
        $csv = Ekspor::csv($t);
        $this->assertStringContainsString('Account;Amount', $csv);
        $this->assertStringContainsString('Trade receivables', $csv);
    }

    public function test_faktur_memakai_bahasa_kontak(): void
    {
        $u = User::create(['name' => 'Ani', 'email' => 'ani@contoh.test', 'password' => 'rahasia-123']);
        DataContoh::buat($u);
        Konteks::pakai(Perusahaan::first());
        $d = \App\Models\Dokumen::where('jenis', 'faktur_jual')->whereNotNull('kontak_id')->first();
        $d->token ?: $d->update(['token' => str_repeat('a', 40)]);
        Kontak::whereKey($d->kontak_id)->first()->update(['bahasa' => 'en']);
        $this->get('/f/'.$d->fresh()->token)->assertOk()->assertSee('Sales invoice', false);
        $this->assertStringContainsString($d->nomor, \App\Support\Penerima::pesan($d->fresh()));
    }
}
