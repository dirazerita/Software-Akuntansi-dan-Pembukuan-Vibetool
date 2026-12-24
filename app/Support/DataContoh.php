<?php

namespace App\Support;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinAset;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinGaji;
use App\Akuntansi\MesinGerak;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\MesinPembayaran;
use App\Akuntansi\PembuatPerusahaan;
use App\Akuntansi\Peta;
use App\Models\Anggaran;
use App\Models\Dokumen;
use App\Models\KategoriProduk;
use App\Models\Karyawan;
use App\Models\Kontak;
use App\Models\Pajak;
use App\Models\Peluang;
use App\Models\Perusahaan;
use App\Models\Produk;
use App\Models\Proyek;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Perusahaan contoh berisi enam bulan transaksi karangan, untuk mencoba aplikasi. */
final class DataContoh
{
    private static int $acak;

    /** Acak yang selalu sama hasilnya, supaya data contoh bisa diuji. */
    private static function r(int $a, int $b): int
    {
        self::$acak = (self::$acak * 1103515245 + 12345) & 0x7FFFFFFF;

        return $a + intdiv(self::$acak, 65536) % ($b - $a + 1);
    }

    public static function buat(User $u): Perusahaan
    {
        self::$acak = 20261224;
        $p = PembuatPerusahaan::buat(['nama' => 'Toko Kopi Contoh', 'bentuk_usaha' => 'pt', 'bidang' => 'dagang', 'pkp' => true, 'alamat' => 'Jl. Contoh No. 1', 'kota' => 'Surabaya', 'telepon' => '031-5550000', 'npwp' => '0000000000000009', 'contoh' => true, 'tanggal_terdaftar' => '2024-01-02'], $u);
        Konteks::untuk($p, fn () => self::isi($p));

        return $p;
    }

    private static function isi(Perusahaan $p): void
    {
        $mulai = today()->startOfMonth()->subMonths(5);
        $awal = $mulai->copy()->subDay()->toDateString();
        $jt = fn (float $x) => (int) round($x * 1000000) * 100;
        $kas = Peta::id('kas');
        $bank = Peta::id('bank');
        Peta::akun('bank')->update(['nama' => 'Bank contoh', 'nomor_rekening' => '000-000-0000 a.n. Toko Kopi Contoh']);
        MesinJurnal::tulis(['tanggal' => $awal, 'jenis' => 'saldo_awal', 'keterangan' => 'Saldo awal'], [
            ['akun_id' => $kas, 'debit' => $jt(8)], ['akun_id' => $bank, 'debit' => $jt(185)], ['akun_id' => Peta::id('saldo_awal'), 'debit' => $jt(36.3)], ['akun_id' => Peta::id('modal'), 'kredit' => $jt(229.3)],
        ]);
        $ppn = Pajak::where('kode_transaksi', '04')->value('id');
        $kat = [];
        foreach (['Biji kopi', 'Kopi bubuk', 'Perlengkapan'] as $n) {
            $kat[] = KategoriProduk::create(['nama' => $n])->id;
        }
        $barang = [];
        foreach ([['BRG-001', 'Biji kopi arabika Gayo 1 kg', 0, 145000, 205000, 60], ['BRG-002', 'Biji kopi robusta Dampit 1 kg', 0, 82000, 118000, 90], ['BRG-003', 'Kopi bubuk house blend 200 g', 1, 26000, 42000, 160], ['BRG-004', 'Kopi bubuk robusta 500 g', 1, 44000, 66000, 120], ['BRG-005', 'Kertas saring V60 isi 100', 2, 38000, 62000, 80], ['BRG-006', 'Teko leher angsa 600 ml', 2, 165000, 249000, 24], ['BRG-007', 'Penggiling kopi manual', 2, 210000, 335000, 18]] as [$k, $n, $g, $beli, $jual, $stok]) {
            $barang[] = $b = Produk::create(['kode' => $k, 'nama' => $n, 'kategori_id' => $kat[$g], 'satuan' => 'pcs', 'harga_beli' => $beli * 100, 'harga_jual' => $jual * 100, 'pajak_jual_id' => $ppn, 'pajak_beli_id' => $ppn, 'stok_minimum' => 15 * 10000, 'jumlah_pesan' => 40 * 10000, 'barcode' => '899'.str_pad((string) (1000000 + count($barang)), 10, '0', STR_PAD_LEFT)]);
            $isiAwal[] = ['produk_id' => $b->id, 'qty' => $stok * 10000, 'nilai' => $stok * $beli * 100];
        }
        $jasa = Produk::create(['kode' => 'JSA-001', 'nama' => 'Pelatihan barista setengah hari', 'jenis' => 'jasa', 'satuan' => 'sesi', 'harga_jual' => $jt(1.75), 'pajak_jual_id' => $ppn, 'dibeli' => false]);
        MesinGerak::simpan(['jenis' => 'saldo_awal', 'tanggal' => $awal, 'keterangan' => 'Stok awal', 'baris' => $isiAwal]);
        // Selisih pembulatan modal dan stok dipindahkan ke modal supaya penyeimbang nol.
        if ($s = MesinJurnal::saldo(Peta::id('saldo_awal'))) {
            MesinJurnal::tulis(['tanggal' => $awal, 'jenis' => 'saldo_awal', 'keterangan' => 'Penyeimbang ke modal'], [['akun_id' => Peta::id('saldo_awal'), 'debit' => -$s], ['akun_id' => Peta::id('modal'), 'kredit' => -$s]]);
        }
        $sales = Kontak::create(['kode' => 'S-001', 'nama' => 'Rani Contoh', 'sales' => true, 'komisi_persen' => 20000]);
        $pelanggan = $pemasok = [];
        foreach (['Kedai Senja', 'Kafe Titik Temu', 'Hotel Melati Contoh', 'Warung Pagi', 'Roastery Lereng', 'Kantin Kampus Timur'] as $i => $n) {
            $pelanggan[] = Kontak::create(['kode' => 'K-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'nama' => $n, 'pelanggan' => true, 'termin_hari' => [14, 30, 30, 7, 14, 30][$i], 'telepon' => '08120000000'.$i, 'kota' => 'Surabaya', 'alamat' => 'Jl. Contoh '.(10 + $i), 'npwp' => $i < 3 ? '000000000000001'.$i : null, 'sales_id' => $i % 2 ? $sales->id : null]);
        }
        foreach (['Koperasi Tani Gayo Contoh', 'CV Sumber Biji', 'PT Alat Seduh Contoh'] as $i => $n) {
            $pemasok[] = Kontak::create(['kode' => 'P-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'nama' => $n, 'pemasok' => true, 'termin_hari' => 30, 'telepon' => '08130000000'.$i]);
        }
        MesinAset::simpan(['nama' => 'Mobil antar', 'kategori' => 'Kendaraan', 'tanggal_beli' => $mulai->toDateString(), 'harga' => $jt(96), 'umur_bulan' => 96, 'kelompok_fiskal' => '2', 'akun_aset_id' => Peta::id('aset_kendaraan'), 'akun_lawan_id' => $bank]);
        Karyawan::create(['nip' => 'P001', 'nama' => 'Budi Contoh', 'jabatan' => 'Staf gudang', 'masuk' => '2024-02-01', 'ptkp' => 'K/1', 'gaji_pokok' => $jt(5.2)]);
        Karyawan::create(['nip' => 'P002', 'nama' => 'Sari Contoh', 'jabatan' => 'Kasir', 'masuk' => '2025-01-06', 'ptkp' => 'TK/0', 'gaji_pokok' => $jt(5)]);

        for ($m = 0; $m < 6; $m++) {
            $b = $mulai->copy()->addMonths($m);
            $akhir = min($b->copy()->endOfMonth(), today());
            $tgl = fn (int $h) => Carbon::parse($b)->day(min($h, $b->daysInMonth));
            foreach ([4, 16] as $i => $h) {
                if ($tgl($h)->gt($akhir)) {
                    continue;
                }
                $pilih = $i ? array_slice($barang, 4, 3) : array_slice($barang, 0, 4);
                $qty = $i ? [34, 14, 14] : [80, 84, 88, 72];
                self::faktur('faktur_beli', $tgl($h), $pemasok[$i ? 2 : self::r(0, 1)], array_map(fn ($x, $q) => ['produk_id' => $x->id, 'qty' => ($q + self::r(-4, 4)) * 10000, 'harga' => $x->harga_beli, 'pajak_id' => $ppn], $pilih, $qty));
            }
            for ($n = 0; $n < 14; $n++) {
                $t = $tgl(1 + $n * 2 + self::r(0, 3));
                if ($t->gt($akhir)) {
                    continue;
                }
                $baris = [];
                foreach (array_unique([self::r(0, 6), self::r(0, 6), self::r(0, 3)]) as $x) {
                    $baris[] = ['produk_id' => $barang[$x]->id, 'qty' => ($x > 4 ? self::r(1, 3) : self::r(5, 15)) * 10000, 'harga' => $barang[$x]->harga_jual, 'pajak_id' => $ppn];
                }
                if ($n % 3 === 0) {
                    $baris[] = ['produk_id' => $jasa->id, 'qty' => 10000, 'harga' => $jasa->harga_jual, 'pajak_id' => $ppn];
                }
                self::faktur('faktur_jual', $t, $pelanggan[self::r(0, 5)], $baris);
            }
            foreach ([[3, 'beban_sewa', 3.5, 'Sewa toko'], [8, 'beban_utilitas', 1.15, 'Listrik dan internet'], [12, 'beban_pemasaran', 0.9, 'Iklan media sosial'], [20, 'beban_transportasi', 0.65, 'Bensin antar barang']] as [$h, $a, $n, $ket]) {
                if ($tgl($h)->lte($akhir)) {
                    MesinDokumen::simpan(['jenis' => 'biaya', 'tanggal' => $tgl($h)->toDateString(), 'nama_kontak' => $ket, 'akun_kas_id' => $bank, 'baris' => [['akun_id' => Peta::id($a), 'deskripsi' => $ket, 'qty' => 10000, 'harga' => $jt($n) + self::r(0, 9) * 1000000]]]);
                }
            }
            if ($b->copy()->endOfMonth()->lte(today())) {
                MesinAset::susutkan($b->format('Y-m'));
                $g = MesinGaji::buat($b->year, $b->month);
                MesinGaji::posting($g);
                MesinGaji::bayar($g->fresh(), $bank, $b->copy()->endOfMonth()->toDateString());
            }
        }
        MesinDokumen::simpan(['jenis' => 'penawaran', 'tanggal' => today()->toDateString(), 'kontak_id' => $pelanggan[2]->id, 'baris' => [['produk_id' => $barang[5]->id, 'qty' => 60000, 'harga' => $barang[5]->harga_jual, 'pajak_id' => $ppn], ['produk_id' => $jasa->id, 'qty' => 20000, 'harga' => $jasa->harga_jual, 'pajak_id' => $ppn]]]);
        MesinDokumen::simpan(['jenis' => 'pesanan_jual', 'tanggal' => today()->toDateString(), 'kontak_id' => $pelanggan[1]->id, 'baris' => [['produk_id' => $barang[2]->id, 'qty' => 250000, 'harga' => $barang[2]->harga_jual, 'pajak_id' => $ppn]]]);
        Proyek::create(['kode' => 'PRJ-01', 'nama' => 'Buka kedai Hotel Melati', 'kontak_id' => $pelanggan[2]->id, 'mulai' => $mulai->toDateString(), 'nilai_kontrak' => $jt(45), 'anggaran_biaya' => $jt(30), 'status' => 'berjalan']);
        Peluang::create(['nama' => 'Langganan bulanan Kantin Kampus', 'kontak_id' => $pelanggan[5]->id, 'tahap' => 'negosiasi', 'nilai' => $jt(12), 'perkiraan_tutup' => today()->addDays(20)->toDateString()]);
        $a = Anggaran::create(['nama' => 'Rencana '.today()->year, 'tahun' => today()->year]);
        foreach (['pendapatan' => 24, 'hpp' => 15, 'beban_gaji' => 10.2, 'beban_sewa' => 3.5, 'beban_utilitas' => 1.2] as $k => $n) {
            foreach (range(1, 12) as $bl) {
                $a->baris()->create(['akun_id' => Peta::id($k), 'bulan' => $bl, 'jumlah' => $jt($n)]);
            }
        }
    }

    private static function faktur(string $jenis, Carbon $t, Kontak $k, array $baris): void
    {
        $d = MesinDokumen::simpan(['jenis' => $jenis, 'tanggal' => $t->toDateString(), 'kontak_id' => $k->id, 'baris' => $baris]);
        $bayar = $d->jatuh_tempo->copy()->addDays(self::r(-6, 9));
        // Sebagian pelanggan terlambat; faktur yang belum waktunya dibayar tetap terbuka.
        if ($bayar->lte(today()) && ($jenis === 'faktur_beli' || self::r(1, 10) <= 8)) {
            MesinPembayaran::simpan(['arah' => $jenis === 'faktur_jual' ? 'terima' : 'bayar', 'tanggal' => $bayar->toDateString(), 'kontak_id' => $k->id, 'akun_kas_id' => Peta::id('bank'), 'metode' => 'transfer', 'alokasi' => [['dokumen_id' => $d->id, 'jumlah' => $d->total]]]);
        }
    }
}
