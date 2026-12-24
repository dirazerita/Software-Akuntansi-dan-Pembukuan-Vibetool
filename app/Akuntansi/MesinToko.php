<?php

namespace App\Akuntansi;

use App\Models\Akun;
use App\Models\Dokumen;
use App\Models\Kontak;
use App\Models\Pajak;
use App\Models\Pemberitahuan;
use App\Models\PesananToko;
use App\Models\Produk;
use App\Models\Sambungan;
use App\Models\SkuToko;
use Illuminate\Support\Facades\DB;

/**
 * Pesanan marketplace menjadi faktur, dan pencairannya menjadi pembayaran dengan biaya marketplace terpisah.
 * Dipakai bersama oleh impor berkas dan sambungan langsung.
 */
final class MesinToko
{
    public const KANAL = ['shopee' => 'Shopee', 'tiktok' => 'TikTok Shop', 'tokopedia' => 'Tokopedia', 'lazada' => 'Lazada', 'woocommerce' => 'WooCommerce', 'simulasi' => 'Simulasi toko'];

    private const URUT = ['tunggu' => 0, 'siap' => 1, 'dikirim' => 2, 'selesai' => 3];

    /** Pengaturan pencatatan satu kanal, dengan bawaan yang masuk akal. */
    public static function atur(string $kanal): array
    {
        $p = Konteks::perusahaan();
        $a = ($p->setelan("toko.{$kanal}") ?? []) + ['otomatis' => false, 'sejak' => 'dikirim', 'akun_id' => null, 'biaya_id' => null, 'gudang_id' => null, 'pajak_id' => 'bawaan', 'lunas' => false];
        if ($a['pajak_id'] === 'bawaan') {
            $a['pajak_id'] = $p->pkp ? Pajak::where('kode_transaksi', '04')->where('aktif', true)->where('pemotongan', false)->value('id') : null;
        }

        return $a;
    }

    public static function simpanAtur(string $kanal, array $isi): void
    {
        $p = Konteks::perusahaan();
        $p->simpanSetelan(["toko.{$kanal}" => $isi]);
    }

    /**
     * Masukkan atau perbarui pesanan. Aman diulang.
     *
     * @param  array<int,array>  $daftar  nomor, tanggal, pembeli, status_toko, keadaan, item[sku, nama, qty, jumlah], ongkir, lain, total, cair, cair_pada
     * @return array{baru:int,ubah:int,dicatat:int,cair:int,batal:int,tertahan:int,asing:int}
     */
    public static function masukkan(string $kanal, array $daftar, ?Sambungan $s = null): array
    {
        $n = ['baru' => 0, 'ubah' => 0, 'dicatat' => 0, 'cair' => 0, 'batal' => 0, 'tertahan' => 0, 'asing' => 0];
        $a = self::atur($kanal);
        foreach ($daftar as $x) {
            $o = DB::transaction(function () use ($kanal, $x, $s, &$n) {
                Konteks::kunci();
                $o = PesananToko::where('kanal', $kanal)->where('nomor', (string) $x['nomor'])->first();
                $hidup = ($x['keadaan'] ?? 'batal') !== 'batal';
                // Sambungan langsung selalu memberi keadaan terbaru, jadi pesanan yang batal lalu dibayar bisa hidup lagi.
                if ($s && $o && $hidup && $o->status === 'batal' && (! $o->dokumen_id || $o->dokumen?->status === 'batal')) {
                    $o->fill(['status' => 'baru', 'dokumen_id' => null, 'galat' => null]);
                }
                $rinci = $o?->isi ?? [];
                $isi = array_filter(['tanggal' => $x['tanggal'] ?? null, 'pembeli' => $x['pembeli'] ?? null, 'status_toko' => $x['status_toko'] ?? null, 'keadaan' => $x['keadaan'] ?? null, 'cair' => $x['cair'] ?? null, 'cair_pada' => $x['cair_pada'] ?? null], fn ($v) => $v !== null);
                if ($s) {
                    $isi['sambungan_id'] = $s->id;
                }
                // Isi yang sudah jadi faktur tidak diubah diam-diam.
                if (! $o || $o->status === 'baru') {
                    $isi += array_filter(['total' => $x['total'] ?? null], fn ($v) => $v !== null);
                    if (isset($x['item'])) {
                        $rinci = self::rinci($x) + array_intersect_key($rinci, ['cair_baris' => 1]);
                    }
                } elseif ($o->status === 'dicatat' && $hidup && isset($x['item'], $x['total']) && ($s !== null) === ($o->sambungan_id !== null)) {
                    // Retur sebagian atau perubahan pesanan: ditandai supaya dibetulkan pengguna, dan uangnya tidak dianggap biaya.
                    if ((int) $x['total'] === (int) ($rinci['diakui'] ?? $o->total)) {
                        if (isset($rinci['berubah'])) {
                            unset($rinci['berubah']);
                            $isi['galat'] = null;
                        }
                    } else {
                        $rinci['berubah'] = ['total' => (int) $x['total'], 'isi' => self::rinci($x)];
                    }
                }
                if (isset($x['cair_baris'])) {
                    // Pencairan susulan di tanggal lain ditambahkan; berkas yang sama diunggah lagi tidak.
                    $rinci['cair_baris'] = $x['cair_baris'] + ($rinci['cair_baris'] ?? []);
                    $isi['cair'] = array_sum($rinci['cair_baris']);
                }
                if ($rinci !== ($o?->isi ?? [])) {
                    $isi['isi'] = $rinci;
                }
                if (! $o) {
                    if (! isset($x['item'])) {
                        $n['asing']++;

                        return null;
                    }
                    $n['baru']++;

                    return PesananToko::create(['kanal' => $kanal, 'nomor' => (string) $x['nomor']] + $isi);
                }
                // Berkas lama tidak memundurkan keadaan yang sudah lebih baru.
                if (($isi['keadaan'] ?? 'batal') !== 'batal' && (self::URUT[$isi['keadaan']] ?? 0) < (self::URUT[$o->keadaan] ?? ($s ? -1 : 9))) {
                    unset($isi['keadaan'], $isi['status_toko']);
                }
                $o->fill($isi);
                if ($o->isDirty()) {
                    $o->save();
                    $n['ubah']++;
                }

                return $o;
            });
            if (! $o) {
                continue;
            }
            $h = self::proses($o, $a, (bool) $a['otomatis']);
            $h && $n[$h]++;
            if ($h === 'dicatat' && self::proses($o->refresh(), $a) === 'cair') {
                $n['cair']++;
            }
        }

        return $n;
    }

    private static function rinci(array $x): array
    {
        return ['item' => $x['item'], 'ongkir' => $x['ongkir'] ?? 0, 'lain' => $x['lain'] ?? 0, 'mata_uang' => $x['mata_uang'] ?? 'IDR'];
    }

    /** Catat lagi pesanan yang faktur atau penerimaannya sudah dibatalkan pengguna. */
    public static function ulang(PesananToko $o): ?string
    {
        DB::transaction(function () use ($o) {
            Konteks::kunci($o);
            $o->refresh();
            if (! $o->bisaUlang()) {
                throw new GalatAkuntansi('Faktur pesanan ini masih berlaku. Batalkan dulu bila mau dicatat lagi.');
            }
            $isi = $o->isi ?? [];
            $ubah = ['pembayaran_id' => null, 'galat' => null];
            if (! $o->dokumen || $o->dokumen->status === 'batal') {
                // Isi terbaru dari toko dipakai, bila sempat berubah.
                $ubah += ['status' => 'baru', 'dokumen_id' => null, 'total' => $isi['berubah']['total'] ?? $o->total];
                $isi = ($isi['berubah']['isi'] ?? []) + $isi;
                unset($isi['berubah'], $isi['diakui']);
            }
            unset($isi['cair_diakui']);
            $o->update($ubah + ['isi' => $isi]);
        });
        $a = ['sejak' => 'tunggu'] + self::atur($o->kanal);
        $h = self::proses($o->refresh(), $a);

        return $h === 'dicatat' ? (self::proses($o->refresh(), $a) ?? $h) : $h;
    }

    /** Pengguna sudah membetulkan sendiri akibat perubahan di toko. */
    public static function betulkan(PesananToko $o): void
    {
        DB::transaction(function () use ($o) {
            Konteks::kunci($o);
            $o->refresh();
            $isi = $o->isi ?? [];
            if (isset($isi['berubah'])) {
                $isi['diakui'] = $isi['berubah']['total'];
                unset($isi['berubah']);
            } elseif ($o->pembayaran_id && $o->cair !== null) {
                $isi['cair_diakui'] = $o->cair;
            }
            $o->update(['isi' => $isi, 'galat' => null]);
        });
        self::proses($o->refresh());
    }

    private static function tahan(PesananToko $o, string $judul, string $pesan): never
    {
        if ($o->galat !== $pesan) {
            Pemberitahuan::create(['jenis' => 'galat', 'judul' => $judul, 'isi' => mb_substr($pesan, 0, 250), 'tautan' => '/toko?status=perlu']);
        }
        throw new GalatAkuntansi($pesan);
    }

    /** Lanjutkan satu pesanan sesuai keadaannya. Kegagalan dicatat di pesanan itu, bukan menghentikan yang lain. */
    public static function proses(PesananToko $o, ?array $a = null, bool $catat = true): ?string
    {
        $a ??= self::atur($o->kanal);
        try {
            if ($o->keadaan === 'batal') {
                return self::batal($o) ? 'batal' : null;
            }
            if ($o->status === 'dicatat') {
                return self::cairkan($o, $a) ? 'cair' : null;
            }
            if ($o->status !== 'baru' || ! $catat || (self::URUT[$o->keadaan] ?? 0) < (self::URUT[$a['sejak']] ?? 2)) {
                return null;
            }
            self::catat($o, $a);

            return 'dicatat';
        } catch (GalatAkuntansi $e) {
            $dulu = [$o->getRawOriginal('status'), $o->getRawOriginal('pembayaran_id')];
            $o->refresh();
            // Proses lain, misalnya webhook, sudah menyelesaikannya lebih dulu.
            if ($dulu !== [$o->getRawOriginal('status'), $o->getRawOriginal('pembayaran_id')]) {
                return null;
            }
            $o->update(['galat' => mb_substr($e->getMessage(), 0, 500)]);

            return 'tertahan';
        }
    }

    public static function produk(string $kanal, string $sku): ?Produk
    {
        $m = SkuToko::where('kanal', $kanal)->where('sku', $sku)->first();
        if ($m?->produk_id) {
            return $m->produk;
        }

        return Produk::where('aktif', true)->where(fn ($q) => $q->where('kode', $sku)->orWhere('barcode', $sku))->first();
    }

    /** SKU di marketplace boleh kosong; namanya jadi pengganti. */
    public static function kunciSku(array $i): string
    {
        return mb_substr(trim((string) ($i['sku'] ?? '')) ?: trim((string) ($i['nama'] ?? '')), 0, 120);
    }

    public static function kontak(string $kanal): Kontak
    {
        $kode = 'TOKO-'.strtoupper($kanal);

        return Kontak::where('kode', $kode)->first() ?? Kontak::create(['kode' => $kode, 'nama' => 'Pelanggan '.self::KANAL[$kanal], 'pelanggan' => true, 'kategori' => 'Toko daring']);
    }

    private static function catat(PesananToko $o, array $a): void
    {
        $isi = $o->isi ?? [];
        if (($isi['mata_uang'] ?? 'IDR') !== Konteks::perusahaan()->mata_uang) {
            throw new GalatAkuntansi("Pesanan ini memakai {$isi['mata_uang']}. Catat sendiri lewat faktur dengan kurs.");
        }
        $baris = $kurang = [];
        foreach ($isi['item'] ?? [] as $i) {
            $sku = self::kunciSku($i);
            $p = self::produk($o->kanal, $sku);
            if (! $p) {
                SkuToko::firstOrCreate(['kanal' => $o->kanal, 'sku' => $sku], ['nama' => mb_substr((string) ($i['nama'] ?? ''), 0, 255)]);
                $kurang[] = $sku;

                continue;
            }
            $harga = intdiv($i['jumlah'] * 10000 + $i['qty'] - 1, $i['qty']);
            $baris[] = ['produk_id' => $p->id, 'deskripsi' => $p->namaLengkap(), 'qty' => $i['qty'], 'satuan' => $p->satuan, 'harga' => $harga, 'diskon' => Uang::kaliQty($harga, $i['qty']) - $i['jumlah'], 'pajak_id' => $a['pajak_id']];
        }
        if ($kurang) {
            throw new GalatAkuntansi('SKU belum dipasangkan ke produk: '.implode(', ', array_unique($kurang)).'.');
        }
        if ($lain = (int) ($isi['lain'] ?? 0)) {
            $baris[] = ['akun_id' => Peta::id('pendapatan_lain'), 'deskripsi' => 'Penyesuaian dari toko', 'qty' => 10000, 'harga' => $lain];
        }
        DB::transaction(function () use ($o, $a, $baris, $isi) {
            Konteks::kunci($o);
            $d = MesinDokumen::simpan(['jenis' => 'faktur_jual', 'tanggal' => $o->tanggal->toDateString(), 'jatuh_tempo' => $o->tanggal->copy()->addDays(14)->toDateString(), 'kontak_id' => self::kontak($o->kanal)->id, 'termasuk_pajak' => true, 'gudang_id' => $a['gudang_id'],
                'ongkir' => (int) ($isi['ongkir'] ?? 0), 'referensi' => $o->nomor, 'catatan' => 'Pesanan '.self::KANAL[$o->kanal].($o->pembeli ? ", {$o->pembeli}" : ''), 'baris' => $baris, 'meta' => ['toko' => $o->kanal]]);
            if ($d->status === 'menunggu') {
                throw new GalatAkuntansi('Aturan persetujuan menahan faktur dari toko daring. Kecualikan nilainya, atau catat pesanan ini lewat faktur biasa.');
            }
            $o->update(['status' => 'dicatat', 'dokumen_id' => $d->id, 'galat' => null]);
        });
    }

    /** Uang yang dilepas marketplace melunasi faktur; selisihnya jadi biaya marketplace. */
    private static function cairkan(PesananToko $o, array $a): bool
    {
        if ($u = $o->isi['berubah'] ?? null) {
            self::tahan($o, "Pesanan {$o->nomor} berubah di toko", 'Isinya berubah setelah jadi faktur, dari '.Uang::rp($o->isi['diakui'] ?? $o->total).' menjadi '.Uang::rp($u['total']).'. Buat retur atau betulkan fakturnya, lalu tekan Sudah dibetulkan.');
        }
        if ($b = $o->pembayaran) {
            if ($o->cairBerubah()) {
                self::tahan($o, "Uang pesanan {$o->nomor} berubah di toko", 'Uang yang cair berubah setelah dicatat, dari '.Uang::rp($o->isi['cair_diakui'] ?? $b->jumlah).' menjadi '.Uang::rp($o->cair).'. Catat selisihnya, lalu tekan Sudah dibetulkan.');
            }
            // Penerimaan yang dibatalkan pengguna tidak dicatat lagi sendiri; ada tombolnya.
            $o->galat && $o->update(['galat' => null]);

            return false;
        }
        if (! $o->dokumen_id || ($o->cair === null && ! ($a['lunas'] && $o->keadaan !== 'tunggu'))) {
            return false;
        }
        $d = Dokumen::find($o->dokumen_id);
        if (! $d || ! in_array($d->status, Dokumen::TERBUKA, true)) {
            return false;
        }
        if (! $a['akun_id']) {
            throw new GalatAkuntansi('Pilih akun penerima uang '.self::KANAL[$o->kanal].' di pengaturan toko.');
        }

        return DB::transaction(function () use ($o, $a, $d) {
            Konteks::kunci($o);
            $d->refresh();
            $sisa = $d->sisa();
            if (PesananToko::whereKey($o->id)->value('pembayaran_id') || $sisa <= 0) {
                return false;
            }
            $cair = $o->cair ?? $sisa;
            $b = MesinPembayaran::simpan(['arah' => 'terima', 'tanggal' => ($o->cair_pada ?? $o->tanggal)->toDateString(), 'kontak_id' => $d->kontak_id, 'akun_kas_id' => $a['akun_id'], 'metode' => 'transfer', 'referensi' => $o->nomor,
                'biaya_admin' => $sisa - $cair, 'akun_biaya_id' => $a['biaya_id'] ?: self::akunBiaya()->id, 'alokasi' => [['dokumen_id' => $d->id, 'jumlah' => $sisa]]]);
            $o->update(['pembayaran_id' => $b->id, 'galat' => null]);

            return true;
        });
    }

    private static function batal(PesananToko $o): bool
    {
        if ($o->status === 'baru') {
            DB::transaction(function () use ($o) {
                Konteks::kunci($o);
                $o->update(['status' => 'batal', 'galat' => null]);
            });

            return true;
        }
        $d = $o->status === 'dicatat' ? Dokumen::find($o->dokumen_id) : null;
        if (! $d || $d->status === 'batal') {
            $o->status === 'dicatat' && $o->update(['status' => 'batal']);

            return false;
        }
        if ($d->terbayar > 0) {
            // Uangnya sudah dicatat masuk; pengguna yang memutuskan retur atau pembatalannya.
            if ($o->galat === null) {
                Pemberitahuan::create(['jenis' => 'galat', 'judul' => "Pesanan {$o->nomor} dibatalkan setelah dibayar", 'isi' => 'Buat retur penjualan dari fakturnya bila uangnya dikembalikan.', 'tautan' => "/dokumen/{$d->id}"]);
            }
            throw new GalatAkuntansi('Dibatalkan di toko setelah uangnya dicatat. Buat retur dari fakturnya.');
        }
        MesinDokumen::batal($d, 'Pesanan dibatalkan di '.self::KANAL[$o->kanal]);
        $o->update(['status' => 'batal', 'galat' => null]);

        return true;
    }

    public static function akunBiaya(): Akun
    {
        return Akun::whereIn('peran_sistem', ['beban_lokapasar', 'beban_aplikasi'])->orderBy('id')->first() ?? Akun::create(['kode' => self::kodeBebas(6410), 'nama' => 'Komisi dan biaya marketplace', 'tipe' => 'beban', 'peran_sistem' => 'beban_lokapasar']);
    }

    /** Saldo toko di marketplace diperlakukan seperti rekening sendiri. */
    public static function akunSaldo(string $kanal): Akun
    {
        $nama = 'Saldo '.self::KANAL[$kanal];
        $induk = Peta::akun('kas')->induk_id;

        return Akun::kas()->where('nama', $nama)->first() ?? Akun::create(['kode' => self::kodeBebas(1030), 'nama' => $nama, 'tipe' => 'kas_bank', 'induk_id' => $induk]);
    }

    private static function kodeBebas(int $mulai): string
    {
        $ada = Akun::pluck('kode')->flip();
        while (isset($ada[(string) $mulai])) {
            $mulai++;
        }

        return (string) $mulai;
    }
}
