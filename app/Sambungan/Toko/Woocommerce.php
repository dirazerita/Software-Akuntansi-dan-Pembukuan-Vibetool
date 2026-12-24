<?php

namespace App\Sambungan\Toko;

use App\Akuntansi\GalatAkuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** WooCommerce REST API v3 dengan kunci dari toko pengguna sendiri. */
class Woocommerce extends PenyediaToko
{
    public const LABEL = 'WooCommerce';

    public const KANAL = 'woocommerce';

    public const KET = 'Toko di WordPress milik Anda. Bisa langsung dipakai tanpa persetujuan siapa pun.';

    public const SYARAT = 'Di WordPress buka WooCommerce, Settings, Advanced, REST API, lalu buat kunci dengan izin Read. Salin Consumer key dan Consumer secret ke sini. Alamat toko harus memakai https.';

    private const KEADAAN = ['pending' => 'tunggu', 'on-hold' => 'tunggu', 'processing' => 'siap', 'completed' => 'selesai', 'cancelled' => 'batal', 'refunded' => 'batal', 'failed' => 'tunggu', 'checkout-draft' => 'tunggu', 'trash' => 'batal'];

    public static function isian(): array
    {
        return [['server', 'Alamat toko', 'teks', 'Contoh: https://toko-anda.com'], ['kunci', 'Consumer key', 'rahasia'], ['rahasia', 'Consumer secret', 'rahasia'], ['rahasia_kabar', 'Secret webhook', 'rahasia', 'Isi bila Anda memasang webhook order di WooCommerce, supaya pesanan baru langsung diambil.', true]];
    }

    private function api(string $jalur, array $q = [])
    {
        return $this->panggil(fn () => $this->http()->withBasicAuth($this->isi('kunci'), $this->isi('rahasia'))->get($this->alamat('server').'/wp-json/wc/v3'.$jalur, $q));
    }

    public function uji(): string
    {
        $r = $this->api('/orders', ['per_page' => 1]);
        if (! is_array($r->json()) || ! array_is_list($r->json())) {
            throw new GalatAkuntansi('Alamat itu menjawab, tetapi bukan toko WooCommerce.');
        }

        return 'Tersambung. Ada '.($r->header('X-WP-Total') ?: count($r->json())).' pesanan di toko.';
    }

    public function pesanan(Carbon $sejak): array
    {
        $h = [];
        $hal = 1;
        do {
            $r = $this->api('/orders', ['modified_after' => $sejak->copy()->utc()->format('Y-m-d\TH:i:s'), 'dates_are_gmt' => 'true', 'per_page' => 50, 'page' => $hal, 'orderby' => 'date', 'order' => 'asc']);
            foreach ((array) $r->json() as $o) {
                $item = array_map(fn ($i) => ['sku' => (string) ($i['sku'] ?? ''), 'nama' => (string) ($i['name'] ?? ''), 'qty' => (int) round(($i['quantity'] ?? 0) * 10000), 'jumlah' => self::uang($i['total'] ?? 0) + self::uang($i['total_tax'] ?? 0)], $o['line_items'] ?? []);
                $item = array_values(array_filter($item, fn ($i) => $i['qty'] > 0));
                $ongkir = self::uang($o['shipping_total'] ?? 0) + self::uang($o['shipping_tax'] ?? 0);
                // Pengembalian sebagian ditulis WooCommerce sebagai angka minus, terpisah dari totalnya.
                $total = self::uang($o['total'] ?? 0) - array_sum(array_map(fn ($x) => abs(self::uang($x['total'] ?? 0)), $o['refunds'] ?? []));
                $h[] = ['nomor' => (string) ($o['number'] ?? $o['id']), 'tanggal' => Carbon::parse(($o['date_created_gmt'] ?? null) ? $o['date_created_gmt'].'Z' : $o['date_created'])->setTimezone(config('app.timezone'))->toDateString(),
                    'pembeli' => trim(($o['billing']['first_name'] ?? '').' '.($o['billing']['last_name'] ?? '')) ?: null, 'status_toko' => $o['status'], 'keadaan' => self::KEADAAN[$o['status']] ?? 'tunggu', 'item' => $item, 'ongkir' => $ongkir,
                    'lain' => $total - $ongkir - array_sum(array_column($item, 'jumlah')), 'total' => $total, 'mata_uang' => $o['currency'] ?? 'IDR'];
            }
            $akhir = (int) ($r->header('X-WP-TotalPages') ?: 1);
        } while ($hal++ < min($akhir, 100));

        return $h;
    }

    public function kabarSah(Request $r): bool
    {
        $k = (string) $this->isi('rahasia_kabar');

        return $k !== '' && hash_equals(base64_encode(hash_hmac('sha256', $r->getContent(), $k, true)), (string) $r->header('X-WC-Webhook-Signature'));
    }
}
