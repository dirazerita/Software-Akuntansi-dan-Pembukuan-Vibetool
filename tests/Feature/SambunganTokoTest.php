<?php

namespace Tests\Feature;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinGerak;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\MesinPembayaran;
use App\Akuntansi\MesinToko;
use App\Akuntansi\Peta;
use App\Models\Akun;
use App\Models\Dokumen;
use App\Models\Pemberitahuan;
use App\Models\PesananToko;
use App\Models\Produk;
use App\Models\Sambungan;
use App\Models\SkuToko;
use App\Models\User;
use App\Sambungan\Pelaksana;
use App\Sambungan\Toko\Berkas;
use App\Sambungan\Toko\Lazada;
use App\Sambungan\Toko\Tiktok;
use App\Support\DataContoh;
use App\Support\Pemeriksa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Kirim;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\BukaPerusahaan;
use Tests\TestCase;

class SambunganTokoTest extends TestCase
{
    use BukaPerusahaan, RefreshDatabase;

    private Produk $a;

    private Produk $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buka(['pkp' => false]);
        Http::preventStrayRequests();
        $this->travelTo('2026-12-24 10:00:00');
        $this->a = $this->barang('KOPI-1');
        $this->b = $this->barang('GULA-1');
        MesinGerak::simpan(['jenis' => 'saldo_awal', 'tanggal' => '2026-12-01', 'baris' => [['produk_id' => $this->a->id, 'qty' => 100_0000, 'harga' => 10000_00], ['produk_id' => $this->b->id, 'qty' => 100_0000, 'harga' => 5000_00]]]);
    }

    private function cek(): void
    {
        foreach (Pemeriksa::jalankan() as $x) {
            // Uji ini mengisi stok awal tanpa modal, jadi penyeimbangnya memang belum nol.
            $this->assertTrue($x[1] || str_starts_with($x[0], 'Penyeimbang'), "{$x[0]}: {$x[2]}");
        }
    }

    private function csv(array $baris): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'tk').'.csv';
        $h = fopen($f, 'w');
        foreach ($baris as $b) {
            fputcsv($h, $b, ',', '"', '');
        }
        fclose($h);

        return new UploadedFile($f, 'pesanan.csv', 'text/csv', null, true);
    }

    public function test_berkas_shopee_sampai_pencairan_dan_biaya(): void
    {
        $kepala = ['No. Pesanan', 'Status Pesanan', 'Waktu Pesanan Dibuat', 'SKU Induk', 'Nama Produk', 'Nomor Referensi SKU', 'Nama Variasi', 'Jumlah', 'Returned quantity', 'Harga Awal', 'Harga Setelah Diskon', 'Voucher Ditanggung Penjual', 'Username (Pembeli)'];
        $isi = [$kepala,
            ['2612A001', 'Selesai', '2026-12-20 09:00', '', 'Kopi', 'KOPI-1', '', '2', '0', '20.000', '18.000', '5.000', 'ani'],
            ['2612A001', 'Selesai', '2026-12-20 09:00', '', 'Gula', 'gula-x', 'Besar', '1', '0', '9.000', '9.000', '5.000', 'ani'],
            ['2612A002', 'Batal', '2026-12-20 10:00', '', 'Kopi', 'KOPI-1', '', '1', '0', '20.000', '18.000', '0', 'budi'],
            ['2612A003', 'Perlu Dikirim', '2026-12-21 10:00', '', 'Kopi', 'KOPI-1', '', '1', '0', '20.000', '18.000', '0', 'cici']];
        $this->post('/toko/atur/shopee', ['otomatis' => 1, 'sejak' => 'dikirim', 'akun_id' => 'baru'])->assertSessionHas('pesan');
        $this->post('/toko/berkas', ['berkas' => $this->csv($isi)])->assertSessionHas('pesan', 'Berkas pesanan: 3 pesanan baru, 0 berubah, 1 dibatalkan, 1 tertahan dan perlu dilihat.');
        $this->assertSame(['gula-x'], SkuToko::whereNull('produk_id')->pluck('sku')->all());
        $this->get('/toko')->assertOk()->assertSee('SKU belum dipasangkan');
        $this->get('/toko/sku')->assertSee('gula-x');
        $this->post('/toko/sku', ['produk' => [SkuToko::first()->id => $this->b->id]])->assertSessionHas('pesan', '1 SKU diperbarui.');
        $this->post('/toko/catat')->assertSessionHas('pesan', '1 pesanan jadi faktur, 0 pencairan dicatat, 0 tertahan.');
        $o = PesananToko::where('nomor', '2612A001')->first();
        // 2 x 18.000 + 9.000 dikurangi voucher penjual 5.000.
        $this->assertSame(40000_00, $o->dokumen->total);
        $this->assertSame(98_0000, $this->a->fresh()->stok);
        // Berkas yang sama lagi tidak mengubah apa pun.
        $this->post('/toko/berkas', ['berkas' => $this->csv($isi)])->assertSessionHas('pesan', 'Berkas pesanan: 0 pesanan baru, 0 berubah.');
        $this->assertSame(1, Dokumen::where('jenis', 'faktur_jual')->count());

        $cair = [['Laporan Penghasilan'], ['No.', 'No. Pesanan', 'Tanggal Dana Dilepaskan', 'Total Penghasilan'], ['1', '2612A001', '2026-12-23', '35.500'], ['2', '2612ZZZ9', '2026-12-23', '1.000']];
        $this->post('/toko/berkas', ['berkas' => $this->csv($cair)])->assertSessionHas('galat');
        $this->post('/toko/berkas', ['berkas' => $this->csv($cair), 'kanal' => 'shopee'])->assertSessionHas('pesan', 'Berkas pencairan: 0 pesanan baru, 1 berubah, 1 pencairan dicatat, 1 belum ada pesanannya di sini.');
        $o->refresh();
        $this->assertSame('lunas', $o->dokumen->status);
        $this->assertSame(35500_00, MesinJurnal::saldo(Akun::where('nama', 'Saldo Shopee')->value('id')));
        $this->assertSame(4500_00, MesinJurnal::saldo(MesinToko::akunBiaya()->id));
        $this->cek();
        // Dibatalkan sesudah uangnya dicatat: tidak dihapus diam-diam.
        MesinToko::masukkan('shopee', [['nomor' => '2612A001', 'keadaan' => 'batal', 'item' => []]]);
        $this->assertStringContainsString('retur', $o->fresh()->galat);
        $this->assertSame('lunas', $o->dokumen->fresh()->status);
    }

    public function test_berkas_tiktok_tokopedia_dan_lazada(): void
    {
        $f = $this->csv([['Order ID', 'Order Status', 'Seller SKU', 'Product Name', 'Variation', 'Quantity', 'SKU Subtotal Before Discount', 'SKU Platform Discount', 'SKU Seller Discount', 'SKU Subtotal After Discount', 'Created Time', 'Buyer Username', 'Purchase Channel'],
            ['Platform unique order ID.', 'Current order status', '', '', '', '', '', '', '', '', 'Order created time.', '', ''],
            ["578100000000000001\t", 'Shipped', 'KOPI-1', 'Kopi', 'Default', '2', '40000', '3000', '4000', '33000', "22/12/2026 08:10:00\t", 'dedi', 'TikTok'],
            ['578100000000000002', 'Completed', '', 'Gula aren', '1kg', '1', 'IDR 9,000', '0', '0', 'IDR 9,000', '05/12/2026 08:10:00', 'eka', 'Tokopedia']]);
        $this->post('/toko/berkas', ['berkas' => $f])->assertSessionHas('pesan');
        $o = PesananToko::orderBy('id')->get();
        $this->assertSame([['tiktok', '578100000000000001', 36000_00, 'dikirim', '2026-12-22'], ['tokopedia', '578100000000000002', 9000_00, 'selesai', '2026-12-05']], $o->map(fn ($x) => [$x->kanal, $x->nomor, $x->total, $x->keadaan, $x->tanggal->toDateString()])->all());

        [, $k, $isi] = Berkas::baca($this->csv([['orderItemId', 'sellerSku', 'createTime', 'orderNumber', 'paidPrice', 'unitPrice', 'itemName', 'variation', 'status'],
            ['1', 'KOPI-1', '20 Dec 2026 10:00', '900001', '14000', '15000.00', 'Kopi', '', 'delivered'], ['2', 'KOPI-1', '20 Dec 2026 10:00', '900001', '14000', '15000.00', 'Kopi', '', 'delivered'], ['3', 'GULA-1', '20 Dec 2026 10:00', '900001', '7000', '8000.00', 'Gula', '', 'canceled']])->getRealPath(), 'csv');
        $this->assertSame('lazada', $k);
        $this->assertSame([30000_00, 'selesai', 2_0000], [$isi[0]['total'], $isi[0]['keadaan'], $isi[0]['item'][0]['qty']]);
        $this->post('/toko/berkas', ['berkas' => $this->csv([['a', 'b'], ['1', '2']])])->assertSessionHas('galat');
    }

    public function test_woocommerce_langsung_lunas(): void
    {
        $this->post('/toko/atur/woocommerce', ['otomatis' => 1, 'sejak' => 'siap', 'akun_id' => Peta::id('bank'), 'lunas' => 1])->assertSessionHas('pesan');
        $this->post('/sambungan/baru/toko/woocommerce', ['nama' => 'Toko web', 'server' => 'https://93.184.216.34', 'kunci' => 'ck_1', 'rahasia' => 'cs_1', 'rahasia_kabar' => 'wk', 'mulai' => '2026-12-20', 'aktif' => 1])->assertSessionHas('pesan');
        $s = Sambungan::first();
        $o = fn (int $n, string $st) => ['id' => $n, 'number' => (string) $n, 'status' => $st, 'currency' => 'IDR', 'date_created' => '2026-12-22T01:00:00', 'date_created_gmt' => '2026-12-21T18:00:00', 'total' => '45001.00', 'shipping_total' => '10000.00', 'shipping_tax' => '0', 'billing' => ['first_name' => 'Fina', 'last_name' => ''],
            'line_items' => [['sku' => 'KOPI-1', 'name' => 'Kopi', 'quantity' => 3, 'total' => '35001.00', 'total_tax' => '0']]];
        $status = 'pending';
        Http::fake(['93.184.216.34/wp-json/wc/v3/orders*' => function (Kirim $r) use ($o, &$status) {
            return $r->hasHeader('Authorization', 'Basic '.base64_encode('ck_1:cs_1')) && str_starts_with($r['modified_after'], '20') ? Http::response([$o(71, $status)], 200, ['X-WP-TotalPages' => '1']) : Http::response([], 401);
        }]);
        $this->assertSame('1 pesanan baru, 0 berubah.', Pelaksana::sinkron($s));
        // Pembayaran pertama gagal, lalu pembeli mencoba lagi.
        $status = 'failed';
        Pelaksana::sinkron($s->fresh());
        $this->assertSame('baru', PesananToko::first()->status);
        $status = 'cancelled';
        Pelaksana::sinkron($s->fresh());
        $this->assertSame('batal', PesananToko::first()->status);
        $status = 'processing';
        $badan = '{"id":71}';
        $this->call('POST', "/api/sambungan/{$s->kode}", [], [], [], ['HTTP_X_WC_WEBHOOK_SIGNATURE' => base64_encode(hash_hmac('sha256', $badan, 'wk', true)), 'CONTENT_TYPE' => 'application/json'], $badan)->assertOk();
        $p = PesananToko::first();
        $this->assertSame(['dicatat', 45001_00, 10000_00, 'lunas', '2026-12-22'], [$p->status, $p->dokumen->total, $p->dokumen->ongkir, $p->dokumen->status, $p->tanggal->toDateString()]);
        $this->assertSame(45001_00, $p->pembayaran->jumlah);
        $this->cek();
    }

    public function test_shopee_masuk_perbarui_token_dan_batal(): void
    {
        MesinToko::simpanAtur('shopee', ['otomatis' => true, 'sejak' => 'dikirim', 'akun_id' => MesinToko::akunSaldo('shopee')->id, 'pajak_id' => null]);
        $this->post('/sambungan/baru/toko/shopee', ['nama' => 'Shopee', 'partner_id' => '1000', 'partner_key' => 'kunci', 'mulai' => '2026-12-01', 'aktif' => 1])->assertSessionHas('galat');
        $s = Sambungan::first();
        $u = $this->get("/sambungan/{$s->id}/masuk")->assertRedirect()->headers->get('Location');
        parse_str(parse_url($u, PHP_URL_QUERY), $q);
        $this->assertSame(hash_hmac('sha256', '1000/api/v2/shop/auth_partner'.$q['timestamp'], 'kunci'), $q['sign']);
        parse_str(parse_url($q['redirect'], PHP_URL_QUERY), $b);
        $token = ['n' => 0];
        $status = 'SHIPPED';
        Http::fake(function (Kirim $r) use (&$token, &$status) {
            parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);
            $jalur = parse_url($r->url(), PHP_URL_PATH);
            if (str_starts_with($jalur, '/api/v2/auth/')) {
                if ($q['sign'] !== hash_hmac('sha256', '1000'.$jalur.$q['timestamp'], 'kunci') || ($token['n'] && $r['refresh_token'] !== "segar{$token['n']}")) {
                    return Http::response(['error' => 'error_auth', 'message' => 'bad token']);
                }
                $n = ++$token['n'];

                return Http::response(['error' => '', 'access_token' => "akses{$n}", 'refresh_token' => "segar{$n}", 'expire_in' => 14400]);
            }
            if ($q['sign'] !== hash_hmac('sha256', '1000'.$jalur.$q['timestamp'].$q['access_token'].$q['shop_id'], 'kunci') || $q['access_token'] !== "akses{$token['n']}") {
                return Http::response(['error' => 'error_sign', 'message' => 'Wrong sign.']);
            }

            return Http::response(['error' => ''] + ['response' => match ($jalur) {
                '/api/v2/order/get_order_list' => ['more' => false, 'next_cursor' => '', 'order_list' => $q['time_to'] - $q['time_from'] <= 1296000 && $q['time_to'] >= now()->timestamp ? [['order_sn' => '2612SHP1']] : []],
                '/api/v2/order/get_order_detail' => ['order_list' => [['order_sn' => '2612SHP1', 'create_time' => strtotime('2026-12-22 03:00:00 UTC'), 'order_status' => $status, 'buyer_username' => 'gita', 'currency' => 'IDR', 'item_list' => [['item_name' => 'Kopi', 'model_name' => '', 'item_sku' => 'KOPI-1', 'model_sku' => '', 'model_quantity_purchased' => 2, 'model_discounted_price' => 14000]]]]],
                '/api/v2/payment/get_escrow_detail' => ['order_income' => ['escrow_amount' => 25500]], '/api/v2/shop/get_shop_info' => ['shop_name' => 'Toko Uji'], default => null,
            }]);
        });
        // Balasan tanpa tanda yang benar ditolak.
        $this->get("/sambungan/{$s->id}/kembali?tanda=palsu&code=x&shop_id=55")->assertSessionHas('galat');
        $this->get("/sambungan/{$s->id}/masuk");
        $b['tanda'] = session('tanda_toko')[1];
        $this->post("/sambungan/{$s->id}/kembali", ['alamat' => "http://127.0.0.1/sambungan/{$s->id}/kembali?tanda={$b['tanda']}&code=kode&shop_id=55"])->assertSessionHas('pesan', 'Shopee terhubung dan aktif.');
        $this->assertSame('1 pesanan baru, 0 berubah, 1 jadi faktur.', Pelaksana::sinkron($s->fresh()));
        // Token lama habis; penyegar sekali pakai diganti dan tersimpan.
        $this->travel(5)->hours();
        $status = 'COMPLETED';
        $this->assertSame('0 pesanan baru, 2 berubah, 1 pencairan dicatat.', Pelaksana::sinkron($s->fresh()));
        $this->assertSame(['akses2', 'segar2'], [$s->fresh()->isi['akses'], $s->fresh()->isi['segar']]);
        $this->assertSame([28000_00, 25500_00], [PesananToko::first()->dokumen->total, PesananToko::first()->pembayaran->jumlah]);
        $this->cek();
        // Badan pemberitahuan ditandatangani dengan alamat dan isinya.
        $this->call('POST', "/api/sambungan/{$s->kode}", [], [], [], ['HTTP_AUTHORIZATION' => 'x', 'CONTENT_TYPE' => 'application/json'], '{}')->assertForbidden();
    }

    public function test_pesanan_batal_sebelum_bayar_membatalkan_faktur(): void
    {
        $x = ['nomor' => 'LZ1234567', 'tanggal' => '2026-12-22', 'keadaan' => 'dikirim', 'total' => 15000_00, 'item' => [['sku' => 'KOPI-1', 'nama' => 'Kopi', 'qty' => 1_0000, 'jumlah' => 15000_00]]];
        MesinToko::simpanAtur('lazada', ['otomatis' => true, 'sejak' => 'dikirim', 'pajak_id' => null]);
        $this->assertSame(1, MesinToko::masukkan('lazada', [$x])['dicatat']);
        $this->assertSame(99_0000, $this->a->fresh()->stok);
        $this->assertSame(1, MesinToko::masukkan('lazada', [['keadaan' => 'batal'] + $x])['batal']);
        $this->assertSame([100_0000, 'batal'], [$this->a->fresh()->stok, Dokumen::where('jenis', 'faktur_jual')->value('status')]);
        $this->cek();
    }

    public function test_status_berkas_shopee_yang_panjang(): void
    {
        foreach (['Pesanan diterima, namun Pembeli masih dapat mengajukan pengembalian hingga 2026-12-30' => 'selesai', 'Batal' => 'batal', 'Dibatalkan oleh Pembeli' => 'batal', 'Pengembalian' => 'batal', 'Telah Dikirim' => 'dikirim', 'Perlu Dikirim sebelum 25-12-2026' => 'siap', 'Undelivered' => 'tunggu', 'Entah apa' => 'tunggu'] as $s => $k) {
            $this->assertSame($k, Berkas::keadaan($s), $s);
        }
    }

    private function pesanan(array $ubah = []): array
    {
        return $ubah + ['nomor' => 'SHP0001', 'tanggal' => '2026-12-20', 'keadaan' => 'dikirim', 'total' => 40000_00, 'item' => [['sku' => 'KOPI-1', 'nama' => 'Kopi', 'qty' => 2_0000, 'jumlah' => 40000_00]]];
    }

    private function aturShopee(): void
    {
        MesinToko::simpanAtur('shopee', ['otomatis' => true, 'sejak' => 'dikirim', 'akun_id' => MesinToko::akunSaldo('shopee')->id, 'pajak_id' => null]);
    }

    public function test_batal_lalu_dibayar_hidup_lagi_dari_sambungan(): void
    {
        $this->aturShopee();
        $s = Sambungan::create(['golongan' => 'toko', 'penyedia' => 'shopee', 'nama' => 'S', 'kode' => 'uji', 'isi' => []]);
        MesinToko::masukkan('shopee', [$this->pesanan(['keadaan' => 'batal'])], $s);
        $o = PesananToko::first();
        $this->assertSame('batal', $o->status);
        // Berkas lama tidak menghidupkan pesanan yang sudah batal; sambungan langsung ya.
        MesinToko::masukkan('shopee', [$this->pesanan()]);
        $this->assertSame('batal', $o->fresh()->status);
        $this->assertSame(1, MesinToko::masukkan('shopee', [$this->pesanan()], $s)['dicatat']);
        $this->assertSame(['dicatat', 'dikirim', 40000_00], [$o->fresh()->status, $o->fresh()->keadaan, $o->fresh()->dokumen->total]);
        $this->cek();
    }

    public function test_pencairan_susulan_dan_perubahan_setelah_dicatat(): void
    {
        $this->aturShopee();
        // Dua berkas pencairan sebelum pesanannya jadi faktur dijumlahkan, dan berkas yang sama tidak dihitung dua kali.
        MesinToko::masukkan('shopee', [$this->pesanan(['keadaan' => 'siap'])]);
        foreach ([['2026-12-21' => 37000_00], ['2026-12-21' => 37000_00], ['2026-12-22' => -1000_00]] as $b) {
            MesinToko::masukkan('shopee', [['nomor' => 'SHP0001', 'cair' => array_sum($b), 'cair_pada' => array_key_first($b), 'cair_baris' => $b]]);
        }
        $o = PesananToko::first();
        $this->assertSame(36000_00, $o->cair);
        MesinToko::masukkan('shopee', [$this->pesanan(['keadaan' => 'selesai'])]);
        $this->assertSame(36000_00, $o->fresh()->pembayaran->jumlah);
        $this->assertNull($o->fresh()->galat);
        // Potongan setelah uangnya dicatat tidak hilang diam-diam.
        MesinToko::masukkan('shopee', [['nomor' => 'SHP0001', 'cair' => -2000_00, 'cair_pada' => '2026-12-24', 'cair_baris' => ['2026-12-24' => -2000_00]]]);
        $this->assertStringContainsString('dari Rp36.000 menjadi Rp34.000', $o->fresh()->galat);
        $this->assertSame(1, Pemberitahuan::where('jenis', 'galat')->count());
        $this->get('/toko')->assertSee('Sudah dibetulkan');
        // Penerimaannya dibatalkan pengguna, lalu dicatat ulang dengan angka baru.
        MesinPembayaran::batal($o->fresh()->pembayaran);
        MesinToko::masukkan('shopee', [$this->pesanan(['keadaan' => 'selesai'])]);
        $this->assertSame('batal', $o->fresh()->pembayaran->status);
        $this->get('/toko')->assertSee('Catat ulang');
        $this->post("/toko/{$o->id}/ulang")->assertSessionHas('pesan');
        $this->assertSame([34000_00, 'posting', null], [$o->fresh()->pembayaran->jumlah, $o->fresh()->pembayaran->status, $o->fresh()->galat]);
        $this->post("/toko/{$o->id}/ulang")->assertSessionHas('galat');
        $this->cek();
    }

    public function test_retur_sebagian_menahan_pencairan_dan_faktur_batal_dicatat_ulang(): void
    {
        $this->aturShopee();
        MesinToko::masukkan('shopee', [$this->pesanan()]);
        $o = PesananToko::first();
        $kurang = $this->pesanan(['keadaan' => 'selesai', 'total' => 20000_00, 'item' => [['sku' => 'KOPI-1', 'nama' => 'Kopi', 'qty' => 1_0000, 'jumlah' => 20000_00]]]);
        MesinToko::masukkan('shopee', [$kurang]);
        MesinToko::masukkan('shopee', [['nomor' => 'SHP0001', 'cair' => 18000_00, 'cair_pada' => '2026-12-23', 'cair_baris' => ['2026-12-23' => 18000_00]]]);
        $o->refresh();
        // Barang yang kembali tidak dibukukan sebagai biaya marketplace.
        $this->assertNull($o->pembayaran_id);
        $this->assertStringContainsString('Sudah dibetulkan', $o->galat);
        $this->assertSame(1, Pemberitahuan::where('jenis', 'galat')->count());
        MesinDokumen::batal($o->dokumen, 'salah');
        $this->post("/toko/{$o->id}/ulang")->assertSessionHas('pesan');
        $o = PesananToko::find($o->id);
        $this->assertSame([20000_00, 20000_00, 18000_00, null, 99_0000], [$o->total, $o->dokumen->total, $o->pembayaran->jumlah, $o->galat, $this->a->fresh()->stok]);
        $this->assertSame(2000_00, MesinJurnal::saldo(MesinToko::akunBiaya()->id));
        $this->cek();
    }

    public function test_perubahan_di_toko_bisa_ditandai_sudah_dibetulkan(): void
    {
        $this->aturShopee();
        MesinToko::masukkan('shopee', [$this->pesanan(['keadaan' => 'selesai', 'cair' => 38000_00, 'cair_pada' => '2026-12-22'])]);
        $o = PesananToko::first();
        $this->assertNotNull($o->pembayaran_id);
        $baru = $this->pesanan(['keadaan' => 'selesai', 'total' => 20000_00]);
        MesinToko::masukkan('shopee', [$baru]);
        $this->assertNotNull($o->fresh()->galat);
        $this->post("/toko/{$o->id}/betulkan")->assertSessionHas('pesan', 'Pesanan ditandai sudah dibetulkan.');
        MesinToko::masukkan('shopee', [$baru]);
        $this->assertNull($o->fresh()->galat);
        $this->cek();
    }

    public function test_pengembalian_sebagian_woocommerce_mengurangi_total(): void
    {
        MesinToko::simpanAtur('woocommerce', ['otomatis' => true, 'sejak' => 'siap', 'akun_id' => Peta::id('bank'), 'pajak_id' => null, 'lunas' => true]);
        $s = Sambungan::create(['golongan' => 'toko', 'penyedia' => 'woocommerce', 'nama' => 'W', 'kode' => 'w', 'aktif' => true, 'isi' => ['server' => 'https://93.184.216.34', 'kunci' => 'a', 'rahasia' => 'b'], 'meta' => ['mulai' => '2026-12-20']]);
        Http::fake(['93.184.216.34/*' => Http::response([['id' => 5, 'number' => '5', 'status' => 'processing', 'currency' => 'IDR', 'date_created' => '2026-12-22T01:00:00', 'total' => '30000', 'line_items' => [['sku' => 'KOPI-1', 'name' => 'Kopi', 'quantity' => 3, 'total' => '30000']], 'refunds' => [['id' => 1, 'total' => '-10000']]]], 200, ['X-WP-TotalPages' => '1'])]);
        Pelaksana::sinkron($s);
        $o = PesananToko::first();
        $this->assertSame([20000_00, null, 20000_00], [$o->total, $o->galat, $o->pembayaran?->jumlah]);
        $this->cek();
    }

    public function test_tanda_tangan_tiktok_dan_lazada(): void
    {
        $this->assertSame(hash_hmac('sha256', 's/order/202309/orders/searchapp_keykpage_size10timestamp1{"a":1}s', 's'), Tiktok::tandaTangan('/order/202309/orders/search', ['timestamp' => '1', 'app_key' => 'k', 'page_size' => '10', 'sign' => 'x', 'access_token' => 'y'], '{"a":1}', 's'));
        // Contoh dari dokumentasi Lazada: kunci diurutkan, hasilnya huruf besar.
        $this->assertSame(strtoupper(hash_hmac('sha256', '/order/getaccess_tokentestapp_key123456order_id1234sign_methodsha256timestamp1517820392000', 'helloworld')), Lazada::tandaTangan('/order/get', ['order_id' => '1234', 'timestamp' => '1517820392000', 'app_key' => '123456', 'sign_method' => 'sha256', 'access_token' => 'test'], 'helloworld'));
        $this->assertSame('4190D32361CFB9581350222F345CB77F3B19F0E31D162316848A2C1FFD5FAB4A', Lazada::tandaTangan('/order/get', ['order_id' => '1234', 'timestamp' => '1517820392000', 'app_key' => '123456', 'sign_method' => 'sha256', 'access_token' => 'test'], 'helloworld'));
    }

    public function test_simulasi_toko_di_perusahaan_contoh(): void
    {
        $this->get('/sambungan')->assertDontSee('Simulasi toko');
        $u = User::create(['name' => 'P', 'email' => 'c@contoh.test', 'password' => 'rahasia-123']);
        Konteks::pakai(null);
        $p = DataContoh::buat($u);
        $this->actingAs($u->fresh());
        Konteks::pakai($p);
        $this->post('/toko/atur/simulasi', ['otomatis' => 1, 'sejak' => 'dikirim', 'akun_id' => 'baru'])->assertSessionHas('pesan');
        $this->post('/sambungan/baru/toko/simulasi', ['nama' => 'Coba', 'mulai' => '2026-12-10', 'aktif' => 1])->assertSessionHas('pesan');
        $this->artisan('akuntansi:sambungan')->assertSuccessful();
        Konteks::pakai($p);
        $this->assertGreaterThan(2, PesananToko::where('status', 'dicatat')->count());
        $this->assertGreaterThan(0, PesananToko::whereNotNull('pembayaran_id')->count());
        $this->get('/toko')->assertOk()->assertSee('Simulasi toko');
        $this->cek();
    }
}
