<?php

namespace App\Sambungan\Toko;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Uang;
use App\Support\Lembar;
use InvalidArgumentException;

/** Membaca berkas pesanan dan berkas pencairan yang diunduh dari Seller Center. Tidak butuh izin API. */
final class Berkas
{
    /** Judul kolom per kanal; tiap isian boleh punya beberapa nama karena marketplace sesekali mengubahnya. */
    private const PESANAN = [
        'shopee' => ['nomor' => ['no. pesanan'], 'status' => ['status pesanan'], 'tanggal' => ['waktu pesanan dibuat'], 'pembeli' => ['username (pembeli)'], 'sku' => ['nomor referensi sku'], 'sku_induk' => ['sku induk'], 'nama' => ['nama produk'], 'variasi' => ['nama variasi'],
            'qty' => ['jumlah'], 'kembali' => ['returned quantity', 'jumlah dikembalikan'], 'harga' => ['harga setelah diskon'], 'potong_pesanan' => ['voucher ditanggung penjual'], 'wajib' => ['nomor', 'status', 'qty', 'harga']],
        'tiktok' => ['nomor' => ['order id'], 'status' => ['order status'], 'tanggal' => ['created time'], 'pembeli' => ['buyer username'], 'sku' => ['seller sku'], 'nama' => ['product name'], 'variasi' => ['variation'], 'qty' => ['quantity'], 'kembali' => ['sku quantity of return'],
            'bruto' => ['sku subtotal before discount'], 'potong' => ['sku seller discount'], 'neto' => ['sku subtotal after discount'], 'kanal' => ['purchase channel'], 'wajib' => ['nomor', 'status', 'qty', 'nama']],
        'lazada' => ['nomor' => ['ordernumber'], 'status' => ['status'], 'tanggal' => ['createtime'], 'pembeli' => ['customername'], 'sku' => ['sellersku'], 'nama' => ['itemname'], 'variasi' => ['variation'], 'harga' => ['unitprice'], 'wajib' => ['nomor', 'status', 'harga', 'nama']],
    ];

    private const CAIR = ['nomor' => ['no. pesanan', 'order/adjustment id', 'order id', 'order no.', 'order number', 'ordernumber'], 'cair' => ['total penghasilan', 'jumlah dana dilepaskan', 'total settlement amount', 'settlement amount', 'amount(include tax)'], 'tanggal' => ['tanggal dana dilepaskan', 'order settled time', 'settlement time', 'transaction date'], 'jenis' => ['type']];

    private const KEADAAN = [
        'batal' => ['batal', 'dibatalkan', 'cancel', 'canceled', 'cancelled', 'returned', 'failed', 'package returned', 'pengembalian'],
        'tunggu' => ['belum bayar', 'unpaid', 'on hold', 'pending'],
        'siap' => ['perlu dikirim', 'belum dikirim', 'to ship', 'awaiting shipment', 'awaiting collection', 'ready_to_ship', 'ready to ship', 'packed', 'topack', 'toship', 'sedang diproses'],
        'dikirim' => ['sedang dikirim', 'dikirim', 'shipped', 'in transit', 'telah dikirim', 'shipping'],
        'selesai' => ['selesai', 'completed', 'delivered', 'confirmed', 'pesanan diterima', 'diterima'],
    ];

    /** Dipakai bila statusnya tidak persis sama; urutannya menentukan. */
    private const SEPOTONG = [
        'batal' => ['batal', 'dibatalkan', 'cancel'], 'tunggu' => ['belum bayar', 'belum dibayar', 'unpaid', 'on hold', 'pending'], 'siap' => ['perlu dikirim', 'belum dikirim', 'to ship', 'awaiting', 'ready to ship', 'packed', 'sedang diproses'],
        'selesai' => ['selesai', 'completed', 'delivered', 'confirmed', 'diterima'], 'dikirim' => ['dikirim', 'shipped', 'shipping', 'in transit', 'dalam pengiriman'],
    ];

    /** @return array{0:string,1:string,2:array} jenis berkas (pesanan atau cair), kanal, isinya */
    public static function baca(string $jalur, string $akhiran, ?string $kanal = null): array
    {
        foreach (Lembar::semua($jalur, $akhiran, 50000) as $lembar) {
            foreach (array_slice($lembar, 0, 15, true) as $i => $b) {
                $kepala = array_map(fn ($x) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $x))), $b);
                foreach (self::PESANAN as $k => $d) {
                    $l = self::letak($d, $kepala);
                    if (! array_diff($d['wajib'], array_keys($l))) {
                        return ['pesanan', $k, self::pesanan($k, $l, array_slice($lembar, $i + 1))];
                    }
                }
            }
        }
        foreach (Lembar::semua($jalur, $akhiran, 50000) as $lembar) {
            foreach (array_slice($lembar, 0, 15, true) as $i => $b) {
                $l = self::letak(self::CAIR, array_map(fn ($x) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $x))), $b));
                if (isset($l['nomor'], $l['cair'])) {
                    if (! $kanal) {
                        throw new GalatAkuntansi('Ini berkas pencairan. Pilih dulu tokonya, lalu unggah lagi.');
                    }

                    return ['cair', $kanal, self::cair($l, array_slice($lembar, $i + 1))];
                }
            }
        }
        throw new GalatAkuntansi('Kolomnya tidak dikenali. Unduh "Pesanan" atau "Penghasilan" dari Seller Center Shopee, TikTok Shop, Tokopedia, atau Lazada, lalu unggah tanpa diubah.');
    }

    private static function letak(array $d, array $kepala): array
    {
        $l = [];
        foreach ($d as $k => $nama) {
            if ($k === 'wajib') {
                continue;
            }
            foreach ($nama as $x) {
                if (($i = array_search($x, $kepala, true)) !== false) {
                    $l[$k] = $i;
                    break;
                }
            }
        }

        return $l;
    }

    /** "45.000", "45,000", "IDR 45,000.00", dan 45000 sama-sama empat puluh lima ribu. */
    public static function uang(mixed $v): int
    {
        if (is_int($v) || is_float($v)) {
            return Uang::urai((float) $v);
        }
        $s = trim(str_ireplace(['IDR', 'Rp', ' ', "\u{00A0}", "'"], '', (string) $v));
        if (preg_match('/^-?\d{1,3}(,\d{3})+$/', $s)) {
            $s = str_replace(',', '', $s);
        }
        try {
            return Uang::urai($s === '-' ? '' : $s);
        } catch (InvalidArgumentException) {
            throw new GalatAkuntansi("Angka \"{$v}\" di berkas tidak terbaca.");
        }
    }

    public static function keadaan(string $status): string
    {
        $s = mb_strtolower(trim($status));
        foreach (self::KEADAAN as $k => $kata) {
            if (in_array($s, $kata, true)) {
                return $k;
            }
        }
        // Kalimat panjang: "Pesanan diterima, namun Pembeli masih dapat mengajukan pengembalian" sudah selesai, bukan batal.
        foreach (self::SEPOTONG as $k => $kata) {
            if (preg_match('/\b('.implode('|', $kata).')/', $s)) {
                return $k;
            }
        }

        return 'tunggu';
    }

    private static function pesanan(string $kanal, array $l, array $baris): array
    {
        $h = [];
        foreach ($baris as $b) {
            $v = fn (string $k) => isset($l[$k]) ? ($b[$l[$k]] ?? null) : null;
            $nomor = ltrim(trim((string) $v('nomor')), "'");
            $tanggal = Lembar::tanggal($v('tanggal'));
            // Baris kedua berkas TikTok berisi penjelasan kolom, bukan pesanan.
            if ($nomor === '' || (! $tanggal && ! isset($h[$nomor])) || ! preg_match('/\d/', $nomor)) {
                continue;
            }
            $k = $kanal === 'tiktok' && str_contains(mb_strtolower((string) $v('kanal')), 'tokopedia') ? 'tokopedia' : $kanal;
            $qty = isset($l['qty']) ? max(0, (int) Uang::urai((string) $v('qty'), 1) - (int) Uang::urai((string) ($v('kembali') ?? 0), 1)) : 1;
            $penuh = isset($l['qty']) ? max(1, (int) Uang::urai((string) $v('qty'), 1)) : 1;
            $jumlah = match (true) {
                isset($l['bruto']) => self::uang($v('bruto')) - abs(self::uang($v('potong'))), isset($l['neto']) => self::uang($v('neto')), default => self::uang($v('harga')) * $penuh,
            };
            $keadaan = self::keadaan((string) $v('status'));
            $h[$nomor] ??= ['kanal' => $k, 'nomor' => $nomor, 'tanggal' => $tanggal, 'pembeli' => mb_substr((string) $v('pembeli'), 0, 160) ?: null, 'status_toko' => mb_substr((string) $v('status'), 0, 60), 'keadaan' => $keadaan, 'item' => [], 'lain' => 0];
            // Lazada memberi status per barang: pesanan batal hanya bila semua barangnya batal.
            if ($kanal === 'lazada') {
                if ($keadaan === 'batal') {
                    continue;
                }
                $h[$nomor]['keadaan'] = $keadaan;
                $h[$nomor]['status_toko'] = mb_substr((string) $v('status'), 0, 60);
            }
            if (isset($l['potong_pesanan'])) {
                // Shopee mengulang voucher pesanan di tiap baris barang.
                $h[$nomor]['voucher'] = abs(self::uang($v('potong_pesanan')));
            }
            if ($qty === 0) {
                continue;
            }
            $sku = trim((string) $v('sku')) ?: trim((string) $v('sku_induk'));
            $nama = trim((string) $v('nama').' '.(string) $v('variasi'));
            $i = $sku !== '' ? $sku : $nama;
            $h[$nomor]['item'][$i] ??= ['sku' => $sku, 'nama' => mb_substr($nama, 0, 255), 'qty' => 0, 'jumlah' => 0];
            $h[$nomor]['item'][$i]['qty'] += $qty * 10000;
            $h[$nomor]['item'][$i]['jumlah'] += Uang::kaliBagi($jumlah, $qty, $penuh);
        }
        $hasil = [];
        foreach ($h as $x) {
            $item = array_values($x['item']);
            if (! $item && $x['keadaan'] !== 'batal') {
                $x['keadaan'] = 'batal';
            }
            if ($v = min($x['voucher'] ?? 0, array_sum(array_column($item, 'jumlah')))) {
                foreach (Uang::alokasi($v, array_column($item, 'jumlah')) as $i => $n) {
                    $item[$i]['jumlah'] -= $n;
                }
            }
            unset($x['voucher']);
            $x['item'] = $item;
            $x['total'] = array_sum(array_column($item, 'jumlah'));
            $hasil[] = $x;
        }
        if (! $hasil) {
            throw new GalatAkuntansi('Tidak ada pesanan di berkas itu.');
        }

        return $hasil;
    }

    private static function cair(array $l, array $baris): array
    {
        $h = [];
        foreach ($baris as $b) {
            $nomor = ltrim(trim((string) ($b[$l['nomor']] ?? '')), "'");
            if (! preg_match('/^[A-Z0-9]{6,}$/i', $nomor) || ! preg_match('/\d/', $nomor)) {
                continue;
            }
            // Satu pesanan bisa punya beberapa baris: pendapatan, biaya, lalu penyesuaian.
            $h[$nomor] ??= ['nomor' => $nomor, 'cair' => 0, 'cair_pada' => null, 'cair_baris' => []];
            $n = self::uang($b[$l['cair']] ?? 0);
            $t = isset($l['tanggal']) ? Lembar::tanggal($b[$l['tanggal']] ?? null) : null;
            $h[$nomor]['cair'] += $n;
            $h[$nomor]['cair_pada'] = max($h[$nomor]['cair_pada'], $t);
            $h[$nomor]['cair_baris'][$t ?? '-'] = ($h[$nomor]['cair_baris'][$t ?? '-'] ?? 0) + $n;
        }

        return array_values($h) ?: throw new GalatAkuntansi('Tidak ada pencairan di berkas itu.');
    }
}
