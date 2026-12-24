<?php

namespace App\Sambungan\Toko;

use App\Akuntansi\GalatAkuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** TikTok Shop Partner API. Sejak API lama Tokopedia ditutup, pesanan Tokopedia juga lewat sini. */
class Tiktok extends PenyediaToko
{
    public const LABEL = 'TikTok Shop dan Tokopedia';

    public const KANAL = 'tiktok';

    public const MASUK = true;

    public const KET = 'Pesanan TikTok Shop dan Tokopedia lewat satu sambungan resmi.';

    public const SYARAT = 'Daftar di partner.tiktokshop.com, buat aplikasi untuk toko sendiri, dan aktifkan izin Order serta Finance. Isi App key, App secret, dan Service ID di sini, daftarkan alamat kembali yang tampil di bawah, lalu masuk ke toko Anda. Belum punya akses? Unggah berkas pesanan dari Seller Center di halaman Pesanan toko.';

    private const API = 'https://open-api.tiktokglobalshop.com';

    private const KEADAAN = ['UNPAID' => 'tunggu', 'ON_HOLD' => 'tunggu', 'AWAITING_SHIPMENT' => 'siap', 'AWAITING_COLLECTION' => 'siap', 'PARTIALLY_SHIPPING' => 'siap', 'IN_TRANSIT' => 'dikirim', 'DELIVERED' => 'selesai', 'COMPLETED' => 'selesai', 'CANCELLED' => 'batal'];

    public static function isian(): array
    {
        return [['app_key', 'App key', 'teks'], ['app_secret', 'App secret', 'rahasia'], ['service_id', 'Service ID', 'teks']];
    }

    public static function tandaTangan(string $jalur, array $q, string $isi, string $rahasia): string
    {
        unset($q['sign'], $q['access_token']);
        ksort($q);
        $s = $jalur;
        foreach ($q as $k => $v) {
            $s .= $k.$v;
        }

        return hash_hmac('sha256', $rahasia.$s.$isi.$rahasia, $rahasia);
    }

    private function api(string $metode, string $jalur, array $q = [], ?array $isi = null): array
    {
        $akses = $this->akses();
        $q += ['app_key' => (string) $this->isi('app_key'), 'timestamp' => (string) now()->timestamp];
        if (! str_starts_with($jalur, '/authorization/')) {
            $q += ['shop_cipher' => (string) ($this->s->isi['toko'] ?? '')];
        }
        $badan = $isi === null ? '' : json_encode((object) $isi, JSON_UNESCAPED_SLASHES);
        $q['sign'] = self::tandaTangan($jalur, $q, $badan, (string) $this->isi('app_secret'));
        $j = (array) $this->panggil(function () use ($metode, $jalur, $q, $badan, $akses) {
            $h = $this->http()->withHeaders(['x-tts-access-token' => $akses, 'Content-Type' => 'application/json']);

            return $metode === 'GET' ? $h->get(self::API.$jalur, $q) : $h->withBody($badan, 'application/json')->post(self::API.$jalur.'?'.http_build_query($q));
        })->json();
        if (($j['code'] ?? 0) !== 0) {
            throw new GalatAkuntansi('TikTok Shop menolak: '.mb_substr(strip_tags((string) ($j['message'] ?? $j['code'])), 0, 200));
        }

        return $j['data'] ?? [];
    }

    public function alamatMasuk(string $kembali, string $tanda): string
    {
        return 'https://services.tiktokshop.com/open/authorize?'.http_build_query(['service_id' => $this->isi('service_id'), 'state' => $tanda]);
    }

    public function terimaMasuk(array $q): void
    {
        $this->token('get', ['auth_code' => (string) (($q['code'] ?? '') ?: ($q['auth_code'] ?? '')), 'grant_type' => 'authorized_code']);
        $toko = $this->api('GET', '/authorization/202309/shops')['shops'] ?? [];
        if (! $toko) {
            throw new GalatAkuntansi('Akun itu tidak punya toko yang bisa dihubungkan.');
        }
        $this->s->simpanIsi(['toko' => $toko[0]['cipher']]);
        $this->s->simpanMeta(['toko' => $toko[0]['name'] ?? null]);
    }

    protected function perbaruiToken(): void
    {
        $this->token('refresh', ['refresh_token' => $this->s->isi['segar'], 'grant_type' => 'refresh_token']);
    }

    private function token(string $aksi, array $q): void
    {
        $j = (array) $this->panggil(fn () => $this->http()->get("https://auth.tiktok-shops.com/api/v2/token/{$aksi}", ['app_key' => $this->isi('app_key'), 'app_secret' => $this->isi('app_secret')] + $q))->json();
        $d = $j['data'] ?? [];
        if (($j['code'] ?? -1) !== 0 || ! ($d['access_token'] ?? '')) {
            throw new GalatAkuntansi('TikTok Shop tidak memberi token: '.mb_substr(strip_tags((string) ($j['message'] ?? '')), 0, 200));
        }
        $this->simpanToken($d['access_token'], $d['refresh_token'], (int) $d['access_token_expire_in']);
    }

    public function uji(): string
    {
        $t = $this->api('GET', '/authorization/202309/shops')['shops'] ?? [];

        return 'Tersambung ke toko '.collect($t)->pluck('name')->join(', ').'.';
    }

    public function pesanan(Carbon $sejak): array
    {
        $h = [];
        $lanjut = '';
        do {
            $r = $this->api('POST', '/order/202309/orders/search', ['page_size' => '50', 'sort_field' => 'update_time', 'sort_order' => 'ASC'] + ($lanjut ? ['page_token' => $lanjut] : []), ['update_time_ge' => $sejak->timestamp]);
            foreach ($r['orders'] ?? [] as $o) {
                $item = [];
                // Satu baris untuk tiap barang, jadi digabung per SKU.
                foreach ($o['line_items'] ?? [] as $i) {
                    if (($i['display_status'] ?? '') === 'CANCELLED') {
                        continue;
                    }
                    $k = ($i['seller_sku'] ?? '') ?: ($i['sku_id'] ?? '');
                    $item[$k] ??= ['sku' => (string) ($i['seller_sku'] ?? ''), 'nama' => trim(($i['product_name'] ?? '').' '.($i['sku_name'] ?? '')), 'qty' => 0, 'jumlah' => 0];
                    $item[$k]['qty'] += 10000;
                    // Diskon dari TikTok diganti ke penjual, diskon penjual tidak.
                    $item[$k]['jumlah'] += self::uang($i['original_price'] ?? $i['sale_price'] ?? 0) - self::uang($i['seller_discount'] ?? 0);
                }
                $item = array_values($item);
                $h[] = ['kanal' => ($o['commerce_platform'] ?? '') === 'TOKOPEDIA' ? 'tokopedia' : 'tiktok', 'nomor' => (string) $o['id'], 'tanggal' => Carbon::createFromTimestamp($o['create_time'], config('app.timezone'))->toDateString(), 'pembeli' => $o['buyer_nickname'] ?? $o['user_id'] ?? null,
                    'status_toko' => $o['status'], 'keadaan' => self::KEADAAN[$o['status']] ?? 'tunggu', 'item' => $item, 'total' => array_sum(array_column($item, 'jumlah')), 'mata_uang' => $o['payment']['currency'] ?? 'IDR'];
            }
            $lanjut = (string) ($r['next_page_token'] ?? '');
        } while ($lanjut !== '' && count($h) < 10000);

        return $h;
    }

    public function cair(array $nomor): array
    {
        $h = [];
        foreach (array_slice($nomor, 0, 100) as $n) {
            $r = $this->api('GET', "/finance/202501/orders/{$n}/statement_transactions");
            $t = $r['statement_transactions'] ?? [];
            if ($t || isset($r['settlement_amount'])) {
                $waktu = max([0, ...array_map(fn ($x) => (int) ($x['statement_time'] ?? 0), $t)]);
                $h[] = ['nomor' => $n, 'cair' => isset($r['settlement_amount']) ? self::uang($r['settlement_amount']) : array_sum(array_map(fn ($x) => self::uang($x['settlement_amount'] ?? 0), $t)), 'cair_pada' => $waktu ? Carbon::createFromTimestamp($waktu, config('app.timezone'))->toDateString() : today()->toDateString()];
            }
        }

        return $h;
    }

    public function kabarSah(Request $r): bool
    {
        $k = (string) $this->isi('app_secret');

        return $k !== '' && hash_equals(hash_hmac('sha256', $this->isi('app_key').$r->getContent(), $k), (string) $r->header('Authorization'));
    }
}
