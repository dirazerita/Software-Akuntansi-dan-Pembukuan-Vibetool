<?php

namespace App\Laporan;

use App\Akuntansi\GalatAkuntansi;

/** Daftar semua laporan. Isi: judul, penjelasan singkat, saringan yang dipakai, izin, pembuatnya. */
final class Laporan
{
    public static function daftar(): array
    {
        $k = fn (string $m, ...$a) => fn (Saringan $s) => (new Keuangan($s))->$m(...$a);
        $d = fn (string $m, ...$a) => fn (Saringan $s) => (new Dagang($s))->$m(...$a);
        $p = fn (string $m, ...$a) => fn (Saringan $s) => (new Pajakan($s))->$m(...$a);

        return [
            'Buatan sendiri' => [
                'rakitan' => ['Susun laporan sendiri', 'Pilih kolom, kelompok, saringan, dan hitungan', ['rakitan'], fn (Saringan $s) => Rakitan::buat(Rakitan::rapikan($s->get('rakit')), $s)],
            ],
            'Keuangan' => [
                'neraca' => ['Neraca', 'Aset, kewajiban, dan ekuitas pada satu tanggal', ['banding', 'dimensi'], $k('neraca')],
                'laba_rugi' => ['Laba rugi', 'Pendapatan dan beban dalam satu periode', ['banding', 'dimensi', 'basis'], $k('labaRugi')],
                'laba_rugi_118' => ['Laba rugi PSAK 118', 'Lima kategori yang berlaku mulai 2027', ['banding', 'dimensi'], $k('labaRugi118')],
                'laba_rugi_bulanan' => ['Laba rugi per bulan', 'Perkembangan laba tiap bulan', ['dimensi'], $k('labaRugiBulanan')],
                'laba_rugi_dimensi' => ['Laba rugi per bagian', 'Per departemen, proyek, atau cabang', ['pilih_dimensi'], $k('perDimensi')],
                'arus_kas' => ['Arus kas', 'Metode tidak langsung', ['banding', 'dimensi'], $k('arusKas')],
                'arus_kas_langsung' => ['Arus kas langsung', 'Dari mana kas masuk dan ke mana keluar', ['dimensi'], $k('arusKasLangsung')],
                'perubahan_ekuitas' => ['Perubahan ekuitas', 'Gerak modal dan laba', [], $k('perubahanEkuitas')],
                'calk' => ['Catatan atas laporan keuangan', 'Kerangka catatan dan rincian pos', [], $k('calk')],
                'rasio' => ['Rasio keuangan', 'Likuiditas, laba, perputaran, titik impas', ['banding'], $k('rasio')],
                'anggaran' => ['Anggaran dan realisasi', 'Rencana dibanding kenyataan', ['anggaran'], $k('anggaran')],
                'proyeksi_kas' => ['Proyeksi kas', 'Perkiraan saldo 12 minggu', [], $k('proyeksiKas')],
                'neraca_konsolidasi' => ['Neraca konsolidasi', 'Gabungan perusahaan dalam satu grup', [], $k('konsolidasi', 'neraca')],
                'laba_rugi_konsolidasi' => ['Laba rugi konsolidasi', 'Gabungan perusahaan dalam satu grup', [], $k('konsolidasi', 'laba_rugi')],
            ],
            'Buku' => [
                'buku_besar' => ['Buku besar', 'Semua mutasi per akun', ['akun', 'kontak', 'dimensi'], $k('bukuBesar')],
                'neraca_saldo' => ['Neraca saldo', 'Saldo awal, gerak, dan saldo akhir', ['dimensi'], $k('neracaSaldo')],
                'jurnal' => ['Daftar jurnal', 'Semua jurnal menurut tanggal', ['jenis_jurnal'], $k('jurnal')],
            ],
            'Penjualan' => [
                'faktur_jual' => ['Daftar faktur penjualan', 'Semua faktur dan retur', ['kontak', 'sales', 'dimensi'], $d('daftarFaktur', 'jual')],
                'jual_kontak' => ['Penjualan per pelanggan', 'Siapa pembeli terbesar dan labanya', ['sales', 'dimensi'], $d('per', 'jual', 'kontak')],
                'jual_produk' => ['Penjualan per produk', 'Jumlah, nilai, dan laba tiap produk', ['kontak', 'sales', 'dimensi'], $d('per', 'jual', 'produk')],
                'jual_kategori' => ['Penjualan per kategori', 'Menurut kategori produk', ['dimensi'], $d('per', 'jual', 'kategori')],
                'jual_bulan' => ['Penjualan per bulan', 'Perkembangan penjualan', ['kontak', 'sales', 'dimensi'], $d('per', 'jual', 'bulan')],
                'jual_sales' => ['Penjualan per tenaga penjual', 'Hasil tiap tenaga penjual', ['dimensi'], $d('per', 'jual', 'sales')],
                'laba_faktur' => ['Laba per faktur', 'Laba kotor tiap faktur', ['kontak', 'sales', 'dimensi'], $d('labaFaktur')],
                'komisi' => ['Komisi dan target', 'Komisi tenaga penjual', [], $d('komisi')],
                'pesanan_jual' => ['Pesanan belum selesai', 'Yang belum dikirim atau ditagih', [], $d('pesananTerbuka', 'jual')],
            ],
            'Piutang dan utang' => [
                'umur_piutang' => ['Umur piutang', 'Tagihan menurut lama keterlambatan', ['dimensi'], $d('umur', 'jual')],
                'umur_utang' => ['Umur utang', 'Utang menurut lama keterlambatan', ['dimensi'], $d('umur', 'beli')],
                'kartu_kontak' => ['Kartu piutang dan utang', 'Riwayat tagihan satu kontak', ['kontak', 'sisi'], $d('kartuKontak')],
                'pembayaran' => ['Daftar pembayaran', 'Uang masuk dan keluar dari tagihan', ['kontak'], $d('pembayaran')],
            ],
            'Pembelian' => [
                'faktur_beli' => ['Daftar faktur pembelian', 'Faktur, biaya, dan retur', ['kontak', 'dimensi'], $d('daftarFaktur', 'beli')],
                'beli_kontak' => ['Pembelian per pemasok', 'Belanja ke tiap pemasok', ['dimensi'], $d('per', 'beli', 'kontak')],
                'beli_produk' => ['Pembelian per produk', 'Jumlah dan nilai pembelian', ['kontak', 'dimensi'], $d('per', 'beli', 'produk')],
                'biaya' => ['Biaya per akun', 'Biaya menurut akun dan pemasok', [], $d('biaya')],
                'pesanan_beli' => ['Pesanan belum selesai', 'Yang belum diterima atau ditagih', [], $d('pesananTerbuka', 'beli')],
            ],
            'Persediaan' => [
                'nilai_stok' => ['Nilai persediaan', 'Stok per gudang dan nilainya', ['kategori'], $d('nilaiStok')],
                'kartu_stok' => ['Kartu stok', 'Riwayat satu barang', ['produk', 'gudang'], $d('kartuStok')],
                'mutasi_stok' => ['Ringkasan mutasi stok', 'Awal, masuk, keluar, akhir', ['gudang'], $d('mutasiStok')],
                'stok_minimum' => ['Barang perlu dipesan', 'Di bawah batas minimum', [], $d('stokMinimum')],
                'kedaluwarsa' => ['Batch dan kedaluwarsa', 'Yang segera habis masa', [], $d('kedaluwarsa')],
                'analisis_stok' => ['Analisis ABC dan perputaran', 'Barang laku dan yang mengendap', [], $d('analisisStok')],
                'konsinyasi' => ['Barang titipan', 'Stok konsinyasi di tempat lain', [], $d('konsinyasi')],
            ],
            'Pajak' => [
                'ppn' => ['PPN keluaran dan masukan', 'Bahan SPT Masa PPN', [], $p('ppn')],
                'pph' => ['Pemotongan PPh', 'PPh 23, 4(2), dan 22', [], $p('pph')],
                'pph21' => ['PPh 21 karyawan', 'Bahan SPT Masa PPh 21', [], $p('pph21')],
                'umkm' => ['PPh final UMKM', 'Tarif 0,5% per bulan', [], $p('umkm')],
                'fiskal' => ['Rekonsiliasi fiskal', 'Koreksi dan perkiraan PPh badan', [], $p('fiskal')],
                'susut_fiskal' => ['Penyusutan fiskal', 'Menurut kelompok harta', [], $p('penyusutanFiskal')],
            ],
            'Aset, gaji, dan proyek' => [
                'aset' => ['Daftar aset tetap', 'Harga, akumulasi, dan nilai buku', [], $p('aset')],
                'gaji' => ['Rekap gaji', 'Pendapatan dan potongan karyawan', [], $p('gaji')],
                'bpjs' => ['Iuran BPJS', 'Bagian perusahaan dan karyawan', [], $p('bpjs')],
                'proyek' => ['Laba per proyek', 'Kontrak, tagihan, biaya, dan laba', [], $p('proyek')],
                'waktu' => ['Catatan waktu kerja', 'Jam kerja per proyek', ['proyek'], $p('waktu')],
            ],
        ];
    }

    private const IZIN = ['Buatan sendiri' => 'laporan', 'Keuangan' => 'laporan', 'Buku' => 'akuntansi', 'Penjualan' => 'penjualan', 'Piutang dan utang' => 'laporan', 'Pembelian' => 'pembelian', 'Persediaan' => 'persediaan', 'Pajak' => 'pajak', 'Aset, gaji, dan proyek' => 'laporan'];

    public static function info(string $kunci): array
    {
        foreach (self::daftar() as $grup => $isi) {
            if (isset($isi[$kunci])) {
                [$judul, $ket, $saringan, $buat] = $isi[$kunci];
                $izin = in_array($kunci, ['gaji', 'bpjs', 'pph21'], true) ? 'gaji' : (in_array($kunci, ['aset'], true) ? 'aset' : (in_array($kunci, ['proyek', 'waktu'], true) ? 'proyek' : self::IZIN[$grup]));

                return compact('grup', 'judul', 'ket', 'saringan', 'buat', 'izin');
            }
        }
        throw new GalatAkuntansi('Laporan tidak ditemukan.');
    }

    public static function buat(string $kunci, array $saringan = []): Tabel
    {
        return self::info($kunci)['buat'](new Saringan($saringan));
    }
}
