<?php

namespace Tests\Feature;

use App\Akuntansi\MesinDokumen;
use App\Models\Dokumen;
use App\Models\Kontak;
use App\Models\Lampiran;
use App\Models\Pemberitahuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\BukaPerusahaan;
use Tests\TestCase;

class PemasokTest extends TestCase
{
    use BukaPerusahaan, RefreshDatabase;

    public function test_harga_pemasok_dibandingkan_lalu_dipakai(): void
    {
        $this->buka();
        $p = $this->barang();
        $pr = $this->dok('permintaan_beli', [[$p, 10, 0]]);
        $lain = Kontak::create(['nama' => 'CV Lain', 'pemasok' => true]);
        $rfq = [];
        foreach ([$this->toko, $lain] as $k) {
            $isi = MesinDokumen::salinUntuk($pr, 'permintaan_harga');
            $rfq[] = MesinDokumen::simpan(['kontak_id' => $k->id, 'tanggal' => today()->toDateString()] + $isi);
        }
        [$a, $b] = $rfq;
        $this->get("/f/{$a->token}")->assertOk()->assertSee('Kirim harga')->assertDontSee('CV Lain');
        $this->post("/f/{$a->token}/pemasok", ['nama' => 'Tono', 'harga' => [$a->baris[0]->id => '12.500'], 'berlaku_sampai' => today()->addWeek()->toDateString()])->assertSessionHas('pesan');
        $this->post("/f/{$b->token}/pemasok", ['nama' => 'Sari', 'harga' => [$b->baris[0]->id => '11.000', 99999 => '1']])->assertSessionHas('pesan');
        $this->post("/f/{$b->token}/pemasok", ['nama' => 'Sari', 'harga' => [99999 => '1']])->assertSessionHas('galat');
        $this->assertSame([$b->baris[0]->id => 1100000], $b->fresh()->meta['tawaran']['harga']);

        $this->actingAs(User::first());
        $this->get("/dokumen/{$pr->id}")->assertOk()->assertSee('Harga dari pemasok')->assertSee('12.500')->assertSee('11.000');
        $this->post("/dokumen/{$b->id}/pakai_harga")->assertRedirect("/dokumen/baru/pesanan_beli?asal={$b->id}");
        $b = $b->fresh('baris');
        $this->assertSame(1100000, $b->baris[0]->harga);
        $this->assertSame([$b->baris[0]->id => 1100000], $b->meta['tawaran']['harga']);
        $po = MesinDokumen::simpan(['tanggal' => today()->toDateString()] + MesinDokumen::salinUntuk($b, 'pesanan_beli'));
        auth()->logout();
        $this->post("/f/{$po->token}/pemasok", ['nama' => 'Sari', 'jawab' => 'setuju', 'kirim_pada' => today()->addDays(3)->toDateString()])->assertSessionHas('pesan');
        $this->post("/f/{$po->token}/pemasok", ['nama' => 'Sari', 'jawab' => 'tolak'])->assertSessionHas('galat');
        $this->assertSame('setuju', $po->fresh()->meta['jawaban']);
        $this->actingAs(User::first())->get("/dokumen/{$po->id}")->assertSee('Pemasok menyanggupi pesanan ini.');
        $this->post("/f/{$pr->token}/pemasok", ['nama' => 'x', 'jawab' => 'setuju'])->assertNotFound();
    }

    public function test_tagihan_dari_portal_menjadi_draf(): void
    {
        Storage::fake();
        $this->buka();
        $this->toko->update(['token' => str_repeat('a', 40)]);
        $url = '/p/'.str_repeat('a', 40);
        $po = $this->dok('pesanan_beli', [[$this->barang(), 4, 10000]]);
        $this->dok('biaya', [[$this->barang('B'), 1, 777000]], today()->toDateString(), ['nomor' => 'RAHASIA-1']);
        $this->get($url)->assertOk()->assertSee($po->nomor)->assertSee('Kirim tagihan')->assertDontSee('RAHASIA-1');
        $isi = ['nomor' => 'T-01', 'jumlah' => '40.000', 'tanggal' => today()->toDateString(), 'pesanan_id' => $po->id, 'berkas' => UploadedFile::fake()->create('tagihan.pdf', 30, 'application/pdf')];
        $this->post("{$url}/tagihan", $isi)->assertSessionHas('pesan');
        $this->post("{$url}/tagihan", $isi)->assertSessionHas('galat');
        $d = Dokumen::where('jenis', 'faktur_beli')->first();
        $this->assertSame(['draf', 'T-01', $po->id, 4000000], [$d->status, $d->referensi, $d->asal_id, $d->total]);
        $this->assertSame(1, Lampiran::where('sumber_id', $d->id)->count());
        $this->assertSame('pembelian.lihat', Pemberitahuan::latest('id')->value('izin'));
        $this->get($url)->assertSee('Sedang diperiksa');
        // Draf buatan staf tidak terlihat pemasok, dan utang dihitung dari semua tagihan, bukan 100 yang tampil.
        MesinDokumen::simpan(['jenis' => 'faktur_beli', 'kontak_id' => $this->toko->id, 'tanggal' => today()->toDateString(), 'referensi' => 'DRAF-DALAM', 'baris' => [['produk_id' => $this->barang('C')->id, 'qty' => 10000, 'harga' => 100000]]], false);
        $b = $this->barang('D');
        for ($i = 0; $i < 101; $i++) {
            $this->dok('faktur_beli', [[$b, 1, 1000]]);
        }
        $this->get($url)->assertDontSee('DRAF-DALAM')->assertSee('101.000');
        // Pelanggan biasa tidak bisa mengirim tagihan.
        $this->budi->update(['token' => str_repeat('b', 40)]);
        $this->post('/p/'.str_repeat('b', 40).'/tagihan', $isi)->assertNotFound();
        $this->post("{$url}/tagihan", ['nomor' => 'T-02', 'berkas' => UploadedFile::fake()->create('x.php', 1, 'text/x-php')] + $isi)->assertSessionHasErrors('berkas');
        $this->actingAs(User::first())->get("/dokumen/{$d->id}")->assertOk()->assertSee('lewat portal');
    }
}
