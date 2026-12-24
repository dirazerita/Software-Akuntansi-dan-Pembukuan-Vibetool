<?php

namespace App\Sambungan\Toko;

use App\Akuntansi\GalatAkuntansi;
use Illuminate\Support\Carbon;

/** Lazada Open Platform untuk Indonesia. */
class Lazada extends PenyediaToko
{
    public const LABEL = 'Lazada';

    public const KANAL = 'lazada';

    public const MASUK = true;

    public const KET = 'Pesanan dan pencairan dari Lazada Open Platform.';

    public const SYARAT = 'Daftar di open.lazada.com, buat aplikasi, dan minta izin Order serta Finance. Toko yang memakai aplikasi buatan sendiri harus didaftarkan dulu di sana. Isi App key dan App secret, daftarkan alamat kembali yang tampil di bawah, lalu masuk ke toko Anda. Belum punya akses? Unggah berkas pesanan dari Seller Center di halaman Pesanan toko.';

    private const API = 'https://api.lazada.co.id/rest';

    private const KEADAAN = ['unpaid' => 'tunggu', 'pending' => 'siap', 'packed' => 'siap', 'repacked' => 'siap', 'topack' => 'siap', 'toship' => 'siap', 'ready_to_ship_pending' => 'siap', 'ready_to_ship' => 'siap', 'shipped' => 'dikirim', 'delivered' => 'selesai', 'confirmed' => 'selesai', 'canceled' => 'batal', 'failed' => 'batal', 'failed_delivery' => 'batal', 'returned' => 'batal', 'shipped_back' => 'batal', 'shipped_back_success' => 'batal', 'lost_by_3pl' => 'batal', 'damaged_by_3pl' => 'batal'];

    public static function isian(): array
    {
        return [['app_key', 'App key', 'teks'], ['app_secret', 'App secret', 'rahasia']];
    }

    public static function tandaTangan(string $jalur, array $q, string $rahasia): string
    {
        ksort($q);
        $s = $jalur;
        foreach ($q as $k => $v) {
            $s .= $k.$v;
        }

        return strtoupper(hash_hmac('sha256', $s, $rahasia));
    }

    private function api(string $jalur, array $q = [], bool $masuk = false): array
    {
        $q += ['app_key' => (string) $this->isi('app_key'), 'timestamp' => (string) (now()->timestamp * 1000), 'sign_method' => 'sha256'];
        if (! $masuk) {
            $q['access_token'] = $this->akses();
        }
        $q['sign'] = self::tandaTangan($jalur, $q, (string) $this->isi('app_secret'));
        $j = (array) $this->panggil(fn () => $this->http()->get(($masuk ? 'https://auth.lazada.com/rest' : self::API).$jalur, $q))->json();
        if ((string) ($j['code'] ?? '0') !== '0') {
            throw new GalatAkuntansi('Lazada menolak: '.mb_substr(strip_tags((string) ($j['message'] ?? $j['code'])), 0, 200));
        }

        return $j;
    }

    public function alamatMasuk(string $kembali, string $tanda): string
    {
        return 'https://auth.lazada.com/oauth/authorize?'.http_build_query(['response_type' => 'code', 'force_auth' => 'true', 'redirect_uri' => $kembali, 'client_id' => $this->isi('app_key'), 'state' => $tanda]);
    }

    public function terimaMasuk(array $q): void
    {
        $this->token('/auth/token/create', ['code' => (string) ($q['code'] ?? '')]);
    }

    protected function perbaruiToken(): void
    {
        $this->token('/auth/token/refresh', ['refresh_token' => $this->s->isi['segar']]);
    }

    private function token(string $jalur, array $q): void
    {
        $j = $this->api($jalur, $q, true);
        $this->simpanToken($j['access_token'] ?? throw new GalatAkuntansi('Lazada tidak memberi token.'), $j['refresh_token'], now()->timestamp + (int) ($j['expires_in'] ?? 604800));
    }

    public function uji(): string
    {
        return 'Tersambung ke toko '.($this->api('/seller/get')['data']['name'] ?? 'Lazada').'.';
    }

    public function pesanan(Carbon $sejak): array
    {
        $h = [];
        $mulai = 0;
        do {
            $r = $this->api('/orders/get', ['update_after' => $sejak->format('Y-m-d\TH:i:sP'), 'sort_by' => 'updated_at', 'sort_direction' => 'ASC', 'limit' => '100', 'offset' => (string) $mulai])['data'] ?? [];
            $daftar = $r['orders'] ?? [];
            foreach ($daftar as $o) {
                $barang = $this->api('/order/items/get', ['order_id' => (string) $o['order_id']])['data'] ?? [];
                $item = [];
                $keadaan = 'batal';
                foreach ($barang as $i) {
                    $k = self::KEADAAN[$i['status'] ?? ''] ?? 'tunggu';
                    if ($k === 'batal') {
                        continue;
                    }
                    $keadaan = $k;
                    $s = (string) ($i['sku'] ?? '');
                    $kunci = $s ?: (string) ($i['name'] ?? '');
                    $item[$kunci] ??= ['sku' => $s, 'nama' => trim(($i['name'] ?? '').' '.($i['variation'] ?? '')), 'qty' => 0, 'jumlah' => 0];
                    $item[$kunci]['qty'] += 10000;
                    $item[$kunci]['jumlah'] += self::uang($i['item_price'] ?? 0) - abs(self::uang($i['voucher_seller'] ?? 0));
                }
                $item = array_values($item);
                $h[] = ['nomor' => (string) ($o['order_number'] ?? $o['order_id']), 'tanggal' => Carbon::parse($o['created_at'])->setTimezone(config('app.timezone'))->toDateString(), 'pembeli' => trim(($o['customer_first_name'] ?? '').' '.($o['customer_last_name'] ?? '')) ?: null,
                    'status_toko' => implode(', ', (array) ($o['statuses'] ?? [])), 'keadaan' => $keadaan, 'item' => $item, 'total' => array_sum(array_column($item, 'jumlah'))];
            }
            $mulai += 100;
        } while (count($daftar) === 100 && $mulai < 5000);

        return $h;
    }

    public function cair(array $nomor): array
    {
        $cari = array_flip(array_map('strval', $nomor));
        $h = [];
        $mulai = 0;
        do {
            $d = $this->api('/finance/transaction/details/get', ['start_time' => today()->subDays(60)->toDateString(), 'end_time' => today()->toDateString(), 'trans_type' => '-1', 'limit' => '500', 'offset' => (string) $mulai])['data'] ?? [];
            foreach ($d as $x) {
                $n = (string) ($x['order_no'] ?? '');
                if (! isset($cari[$n]) || strtolower((string) ($x['paid_status'] ?? '')) !== 'paid') {
                    continue;
                }
                $h[$n] ??= ['nomor' => $n, 'cair' => 0, 'cair_pada' => today()->toDateString()];
                $h[$n]['cair'] += self::uang(str_replace(',', '', (string) ($x['amount'] ?? 0)));
            }
            $mulai += 500;
        } while (count($d) === 500 && $mulai < 20000);

        return array_values($h);
    }
}
