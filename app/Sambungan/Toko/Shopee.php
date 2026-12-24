<?php

namespace App\Sambungan\Toko;

use App\Akuntansi\GalatAkuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Shopee Open Platform v2. */
class Shopee extends PenyediaToko
{
    public const LABEL = 'Shopee';

    public const KANAL = 'shopee';

    public const MASUK = true;

    public const KET = 'Pesanan dan pencairan langsung dari Shopee Open Platform.';

    public const SYARAT = 'Daftar sebagai developer di open.shopee.com, buat aplikasi, lalu tunggu Shopee menyetujuinya. Isi Partner ID dan Partner Key di sini, daftarkan alamat kembali yang tampil di bawah, lalu masuk ke toko Anda. Belum punya akses? Unggah berkas pesanan dari Seller Center di halaman Pesanan toko.';

    private const KEADAAN = ['UNPAID' => 'tunggu', 'INVOICE_PENDING' => 'tunggu', 'READY_TO_SHIP' => 'siap', 'PROCESSED' => 'siap', 'RETRY_SHIP' => 'siap', 'SHIPPED' => 'dikirim', 'TO_CONFIRM_RECEIVE' => 'dikirim', 'IN_CANCEL' => 'siap', 'CANCELLED' => 'batal', 'TO_RETURN' => 'dikirim', 'COMPLETED' => 'selesai'];

    public static function isian(): array
    {
        return [['partner_id', 'Partner ID', 'teks'], ['partner_key', 'Partner key', 'rahasia'], ['server', 'Alamat server', 'teks', 'Kosongkan untuk server resmi. Isi alamat uji coba dari konsol Shopee bila aplikasi masih percobaan.', true]];
    }

    private function server(): string
    {
        return $this->isi('server') ? $this->alamat('server') : 'https://partner.shopeemobile.com';
    }

    private function umum(string $jalur, string $tambahan = ''): array
    {
        $t = now()->timestamp;

        return ['partner_id' => (int) $this->isi('partner_id'), 'timestamp' => $t, 'sign' => hash_hmac('sha256', $this->isi('partner_id').$jalur.$t.$tambahan, (string) $this->isi('partner_key'))];
    }

    private function cek($r): array
    {
        $j = (array) $r->json();
        if (($j['error'] ?? '') !== '') {
            throw new GalatAkuntansi('Shopee menolak: '.mb_substr(strip_tags((string) ($j['message'] ?? $j['error'])), 0, 200));
        }

        return $j;
    }

    private function api(string $jalur, array $q): array
    {
        $akses = $this->akses();
        $toko = (int) ($this->s->isi['toko'] ?? 0);

        return $this->cek($this->panggil(fn () => $this->http()->get($this->server().$jalur, $this->umum($jalur, $akses.$toko) + ['access_token' => $akses, 'shop_id' => $toko] + $q)))['response'] ?? [];
    }

    public function alamatMasuk(string $kembali, string $tanda): string
    {
        $j = '/api/v2/shop/auth_partner';

        return $this->server().$j.'?'.http_build_query($this->umum($j) + ['redirect' => $kembali.'?tanda='.$tanda]);
    }

    public function terimaMasuk(array $q): void
    {
        if (! ($q['code'] ?? '') || ! ($q['shop_id'] ?? '')) {
            throw new GalatAkuntansi('Shopee tidak mengirim kode toko. Pilih satu toko saat memberi izin.');
        }
        $this->token('/api/v2/auth/token/get', ['code' => (string) $q['code'], 'shop_id' => (int) $q['shop_id']], (int) $q['shop_id']);
    }

    protected function perbaruiToken(): void
    {
        $i = $this->s->isi;
        // Token penyegar Shopee hanya berlaku sekali, jadi penggantinya langsung disimpan.
        $this->token('/api/v2/auth/access_token/get', ['refresh_token' => $i['segar'], 'shop_id' => (int) $i['toko']], (int) $i['toko']);
    }

    private function token(string $jalur, array $isi, int $toko): void
    {
        $j = $this->cek($this->panggil(fn () => $this->http()->post($this->server().$jalur.'?'.http_build_query($this->umum($jalur)), $isi + ['partner_id' => (int) $this->isi('partner_id')])));
        $this->simpanToken($j['access_token'] ?? throw new GalatAkuntansi('Shopee tidak memberi token.'), $j['refresh_token'], now()->timestamp + (int) ($j['expire_in'] ?? 14400), ['toko' => $toko]);
    }

    public function uji(): string
    {
        $r = $this->api('/api/v2/shop/get_shop_info', []);

        return 'Tersambung ke toko Shopee '.($r['shop_name'] ?? $this->s->isi['toko']).'.';
    }

    public function pesanan(Carbon $sejak): array
    {
        $nomor = [];
        // Satu permintaan paling lama 15 hari.
        for ($a = $sejak->copy(); $a->lt(now()); $a->addDays(15)) {
            $kursor = '';
            do {
                $r = $this->api('/api/v2/order/get_order_list', ['time_range_field' => 'update_time', 'time_from' => $a->timestamp, 'time_to' => min($a->copy()->addDays(15)->timestamp, now()->timestamp), 'page_size' => 100, 'cursor' => $kursor]);
                array_push($nomor, ...array_column($r['order_list'] ?? [], 'order_sn'));
                $kursor = (string) ($r['next_cursor'] ?? '');
            } while (($r['more'] ?? false) && $kursor !== '' && count($nomor) < 10000);
        }
        $h = [];
        foreach (array_chunk(array_values(array_unique($nomor)), 50) as $c) {
            foreach ($this->api('/api/v2/order/get_order_detail', ['order_sn_list' => implode(',', $c), 'response_optional_fields' => 'buyer_username,item_list,pay_time,total_amount'])['order_list'] ?? [] as $o) {
                $item = array_map(function ($i) {
                    $n = (int) ($i['model_quantity_purchased'] ?? 0);

                    return ['sku' => (string) (($i['model_sku'] ?? '') ?: ($i['item_sku'] ?? '')), 'nama' => trim(($i['item_name'] ?? '').' '.($i['model_name'] ?? '')), 'qty' => $n * 10000, 'jumlah' => self::uang(($i['model_discounted_price'] ?? 0) ?: ($i['model_original_price'] ?? 0)) * $n];
                }, $o['item_list'] ?? []);
                $item = array_values(array_filter($item, fn ($i) => $i['qty'] > 0));
                $h[] = ['nomor' => $o['order_sn'], 'tanggal' => Carbon::createFromTimestamp($o['create_time'], config('app.timezone'))->toDateString(), 'pembeli' => $o['buyer_username'] ?? null, 'status_toko' => $o['order_status'], 'keadaan' => self::KEADAAN[$o['order_status']] ?? 'tunggu',
                    'item' => $item, 'total' => array_sum(array_column($item, 'jumlah')), 'mata_uang' => $o['currency'] ?? 'IDR'];
            }
        }

        return $h;
    }

    public function cair(array $nomor): array
    {
        $h = [];
        foreach (array_slice($nomor, 0, 100) as $n) {
            $r = $this->api('/api/v2/payment/get_escrow_detail', ['order_sn' => $n]);
            if (isset($r['order_income']['escrow_amount'])) {
                $h[] = ['nomor' => $n, 'cair' => self::uang($r['order_income']['escrow_amount']), 'cair_pada' => today()->toDateString()];
            }
        }

        return $h;
    }

    public function kabarSah(Request $r): bool
    {
        $k = (string) $this->isi('partner_key');

        return $k !== '' && hash_equals(hash_hmac('sha256', $this->s->alamatKabar().'|'.$r->getContent(), $k), (string) $r->header('Authorization'));
    }
}
