<?php

use App\Http\Controllers\AkuntansiController as Akuntansi;
use App\Http\Controllers\AsetController as Aset;
use App\Http\Controllers\AuthController as Auth;
use App\Http\Controllers\BerandaController as Beranda;
use App\Http\Controllers\CariController as Cari;
use App\Http\Controllers\DokumenController as Dokumen;
use App\Http\Controllers\GajiController as Gaji;
use App\Http\Controllers\KlaimController as Klaim;
use App\Http\Controllers\ImporController as Impor;
use App\Http\Controllers\KasController as Kas;
use App\Http\Controllers\KasirController as Kasir;
use App\Http\Controllers\LaporanController as Laporan;
use App\Http\Controllers\MasterController as Master;
use App\Http\Controllers\PajakController as Pajak;
use App\Http\Controllers\PengaturanController as Pengaturan;
use App\Http\Controllers\PerusahaanController as Perusahaan;
use App\Http\Controllers\PublikController as Publik;
use App\Http\Controllers\RelasiController as Relasi;
use App\Http\Controllers\SambunganController as Sambungan;
use App\Http\Controllers\StokController as Stok;
use App\Http\Controllers\TokoController as Toko;
use App\Http\Controllers\UmumController as Umum;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]+');

// Halaman yang dibuka pelanggan
Route::middleware('throttle:90,1')->group(function () {
    Route::get('/f/{token}', [Publik::class, 'faktur']);
    Route::get('/f/{token}/pdf', [Publik::class, 'pdf']);
    Route::get('/f/{token}/gambar/{jenis}', [Publik::class, 'gambar'])->whereIn('jenis', ['logo', 'qris']);
    Route::post('/f/{token}/bayar', [Publik::class, 'bayar'])->middleware('throttle:20,1');
    Route::post('/f/{token}/jawab', [Publik::class, 'jawab'])->middleware('throttle:20,1');
    Route::post('/f/{token}/pemasok', [Publik::class, 'jawabPemasok'])->middleware('throttle:20,1');
    Route::get('/p/{token}', [Publik::class, 'portal']);
    Route::post('/p/{token}/tagihan', [Publik::class, 'kirimTagihan'])->middleware('throttle:20,1');
});

// Dibaca aplikasi HP untuk memastikan alamat yang diketik memang server aplikasi ini.
Route::get('/aplikasi.json', fn () => ['aplikasi' => 'akuntansi-vibetool', 'versi' => config('app.versi')])->middleware('throttle:60,1');
Route::post('/bahasa', [Auth::class, 'bahasa'])->middleware('throttle:60,1');

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [Auth::class, 'formMasuk'])->name('login');
    Route::post('/masuk', [Auth::class, 'masuk']);
    Route::get('/masuk/kode', [Auth::class, 'formKode']);
    Route::post('/masuk/kode', [Auth::class, 'periksaKode']);
    Route::get('/daftar', [Auth::class, 'formDaftar']);
    Route::post('/daftar', [Auth::class, 'daftar']);
    Route::get('/lupa-sandi', [Auth::class, 'formLupa']);
    Route::post('/lupa-sandi', [Auth::class, 'lupa']);
    Route::get('/atur-sandi/{token}', [Auth::class, 'formAtur'])->name('password.reset');
    Route::post('/atur-sandi', [Auth::class, 'atur']);
});

Route::middleware('auth')->group(function () {
    Route::post('/keluar', [Auth::class, 'keluar']);
    Route::get('/perusahaan/baru', [Perusahaan::class, 'form']);
    Route::post('/perusahaan', [Perusahaan::class, 'simpan']);
    Route::post('/perusahaan/contoh', [Perusahaan::class, 'contoh']);
    Route::post('/perusahaan/{id}/buka', [Perusahaan::class, 'ganti']);
    Route::post('/cadangan/pulihkan', [Pengaturan::class, 'pulihkan']);
});

Route::middleware(['auth', 'usaha'])->group(function () {
    Route::get('/', [Beranda::class, 'index']);
    Route::get('/pemberitahuan', [Beranda::class, 'pemberitahuan']);
    Route::get('/pemberitahuan/baru', [Beranda::class, 'pemberitahuanBaru']);
    Route::get('/akun-saya', [Auth::class, 'akunSaya']);
    Route::post('/akun-saya', [Auth::class, 'simpanSaya']);
    Route::post('/akun-saya/dua-langkah', [Auth::class, 'duaLangkah']);
    Route::get('/panduan', [Umum::class, 'panduan']);
    Route::get('/tentang', [Pengaturan::class, 'tentang']);
    Route::get('/gambar/{jenis}', [Pengaturan::class, 'gambar'])->whereIn('jenis', ['logo', 'qris']);

    Route::get('/cari', [Cari::class, 'semua']);
    Route::get('/cari/produk', [Cari::class, 'produk']);
    Route::get('/cari/harga/{id}', [Cari::class, 'harga']);
    Route::get('/cari/kontak', [Cari::class, 'kontak']);

    // Izin data induk diperiksa di pengendali menurut jenisnya.
    Route::get('/data/{k}', [Master::class, 'index']);
    Route::get('/data/{k}/baru', [Master::class, 'form']);
    Route::post('/data/{k}', [Master::class, 'simpan']);
    Route::get('/data/{k}/{id}', [Master::class, 'form']);
    Route::post('/data/{k}/{id}', [Master::class, 'simpan']);
    Route::delete('/data/{k}/{id}', [Master::class, 'hapus']);

    // Izin dokumen diperiksa di pengendali menurut jenisnya.
    Route::get('/dokumen/daftar/{jenis}', [Dokumen::class, 'index']);
    Route::get('/dokumen/baru/{jenis}', [Dokumen::class, 'form']);
    Route::post('/dokumen/baru/{jenis}', [Dokumen::class, 'simpan']);
    Route::post('/dokumen/massal', [Dokumen::class, 'massal']);
    Route::get('/dokumen/{id}', [Dokumen::class, 'lihat']);
    Route::get('/dokumen/{id}/ubah', [Dokumen::class, 'ubah']);
    Route::put('/dokumen/{id}', [Dokumen::class, 'perbarui']);
    Route::get('/dokumen/{id}/cetak', [Dokumen::class, 'cetak']);
    Route::post('/dokumen/{id}/{aksi}', [Dokumen::class, 'aksi']);

    Route::get('/toko', [Toko::class, 'index'])->middleware('izin:penjualan.lihat');
    Route::middleware('izin:penjualan.buat')->group(function () {
        Route::post('/toko/berkas', [Toko::class, 'berkas']);
        Route::post('/toko/catat', [Toko::class, 'catat']);
        Route::post('/toko/{id}/{aksi}', [Toko::class, 'aksi']);
        Route::get('/toko/sku', [Toko::class, 'sku']);
        Route::post('/toko/sku', [Toko::class, 'simpanSku']);
        Route::get('/toko/atur/{kanal}', [Toko::class, 'atur']);
        Route::post('/toko/atur/{kanal}', [Toko::class, 'simpanAtur']);
    });
    Route::middleware('izin:penjualan.buat')->group(function () {
        Route::get('/kasir', [Kasir::class, 'index']);
        Route::post('/kasir', [Kasir::class, 'bayar']);
    });

    Route::post('/lampiran/{jenis}/{id}', [Umum::class, 'lampirkan']);
    Route::get('/lampiran/{id}', [Umum::class, 'lampiran']);
    Route::delete('/lampiran/{id}', [Umum::class, 'hapusLampiran']);

    Route::middleware('izin:kas.lihat')->group(function () {
        Route::get('/kas', [Kas::class, 'index']);
        Route::get('/pembayaran', [Kas::class, 'pembayaran']);
        Route::get('/pembayaran/{id}', [Kas::class, 'lihatBayar']);
        Route::get('/pembayaran/{id}/kuitansi', [Kas::class, 'kuitansi']);
        Route::get('/giro', [Kas::class, 'giro']);
        Route::get('/kas/{akun}/mutasi', [Kas::class, 'mutasi'])->whereNumber('akun');
        Route::get('/kas/{akun}/rekonsiliasi', [Kas::class, 'rekonsiliasi'])->whereNumber('akun');
        Route::get('/catat', [Kas::class, 'cepat']);
    });
    Route::middleware('izin:kas.buat')->group(function () {
        Route::post('/kas/transfer', [Kas::class, 'transfer']);
        Route::get('/bayar/massal', [Kas::class, 'massal']);
        Route::post('/bayar/massal', [Kas::class, 'massal']);
        Route::get('/bayar/{arah}', [Kas::class, 'formBayar']);
        Route::post('/bayar/{arah}', [Kas::class, 'simpanBayar']);
        Route::post('/giro/{id}/{aksi}', [Kas::class, 'aksiGiro']);
        Route::post('/kas/{akun}/mutasi', [Kas::class, 'imporMutasi'])->whereNumber('akun');
        Route::post('/mutasi/{id}/{aksi}', [Kas::class, 'aksiMutasi']);
        Route::post('/kas/{akun}/rekonsiliasi', [Kas::class, 'rekonsiliasi'])->whereNumber('akun');
        Route::post('/catat', [Kas::class, 'simpanCepat']);
        Route::post('/catat/utang', [Kas::class, 'catatUtang']);
    });
    Route::middleware('izin:kas.hapus')->group(function () {
        Route::delete('/kas/transfer/{id}', [Kas::class, 'hapusTransfer']);
        Route::post('/pembayaran/{id}/batal', [Kas::class, 'batalBayar']);
        Route::delete('/rekonsiliasi/{id}', [Kas::class, 'batalRekonsiliasi']);
    });

    Route::middleware('izin:persediaan.lihat')->group(function () {
        Route::get('/produk', [Stok::class, 'produk']);
        Route::get('/produk/{id}', [Stok::class, 'lihat']);
        Route::get('/produk/label', [Stok::class, 'label']);
        Route::get('/gerak-stok', [Stok::class, 'gerak']);
        Route::get('/gerak-stok/{id}', [Stok::class, 'lihatGerak']);
    });
    Route::middleware('izin:persediaan.buat')->group(function () {
        Route::get('/produk/baru', [Stok::class, 'form']);
        Route::post('/produk', [Stok::class, 'simpan']);
        Route::get('/produk/{id}/ubah', [Stok::class, 'form']);
        Route::post('/produk/{id}', [Stok::class, 'simpan']);
        Route::get('/gerak-stok/baru/{jenis}', [Stok::class, 'formGerak']);
        Route::post('/gerak-stok/baru/{jenis}', [Stok::class, 'simpanGerak']);
        Route::view('/stok/hitung-ulang', 'stok.hitung-ulang');
        Route::post('/stok/hitung-ulang', [Stok::class, 'hitungUlang']);
    });
    Route::get('/stok/pesan-ulang', fn () => redirect('/laporan/stok_minimum'));
    Route::post('/stok/pesan-ulang', [Stok::class, 'pesanUlang'])->middleware('izin:pembelian.buat');
    Route::delete('/produk/{id}', [Stok::class, 'hapus'])->middleware('izin:persediaan.hapus');
    Route::post('/gerak-stok/{id}/batal', [Stok::class, 'batalGerak'])->middleware('izin:persediaan.hapus');

    Route::middleware('izin:akuntansi.lihat')->group(function () {
        Route::get('/akun', [Akuntansi::class, 'bagan']);
        Route::get('/jurnal', [Akuntansi::class, 'jurnal']);
        Route::get('/jurnal/{id}', [Akuntansi::class, 'lihatJurnal']);
        Route::get('/anggaran', [Akuntansi::class, 'anggaran']);
        Route::get('/anggaran/{id}', [Akuntansi::class, 'formAnggaran']);
        Route::get('/berulang', [Akuntansi::class, 'berulang']);
        Route::get('/amortisasi', [Akuntansi::class, 'amortisasi']);
        Route::get('/tutup-buku', [Akuntansi::class, 'tutupBuku']);
        Route::get('/saldo-awal', [Akuntansi::class, 'saldoAwal']);
        Route::get('/periksa', [Pengaturan::class, 'periksa']);
    });
    Route::middleware('izin:akuntansi.buat')->group(function () {
        Route::get('/jurnal/baru', [Akuntansi::class, 'formJurnal']);
        Route::post('/jurnal', [Akuntansi::class, 'simpanJurnal']);
        Route::get('/jurnal/{id}/ubah', [Akuntansi::class, 'formJurnal']);
        Route::put('/jurnal/{id}', [Akuntansi::class, 'simpanJurnal']);
        Route::post('/jurnal/{id}/{aksi}', [Akuntansi::class, 'aksiJurnal']);
        Route::post('/saldo-awal', [Akuntansi::class, 'saldoAwal']);
        Route::post('/saldo-awal/faktur', [Akuntansi::class, 'fakturAwal']);
        Route::post('/anggaran', [Akuntansi::class, 'simpanAnggaran']);
        Route::post('/anggaran/{id}', [Akuntansi::class, 'simpanAnggaran']);
        Route::post('/berulang', [Akuntansi::class, 'simpanBerulang']);
        Route::post('/berulang/jalankan', [Akuntansi::class, 'jalankanBerulang']);
        Route::post('/berulang/{id}/{aksi}', [Akuntansi::class, 'aksiBerulang']);
        Route::post('/amortisasi', [Akuntansi::class, 'simpanAmortisasi']);
    });
    Route::delete('/anggaran/{id}', [Akuntansi::class, 'hapusAnggaran'])->middleware('izin:akuntansi.hapus');
    Route::post('/tutup-buku/{aksi}', [Akuntansi::class, 'aksiTutup'])->middleware('izin:akuntansi.setujui');

    Route::middleware('izin:aset.lihat')->group(function () {
        Route::get('/aset', [Aset::class, 'index']);
        Route::get('/aset/{id}', [Aset::class, 'lihat']);
        Route::get('/pinjaman', [Aset::class, 'pinjaman']);
        Route::get('/pinjaman/{id}', [Aset::class, 'lihatPinjaman']);
    });
    Route::middleware('izin:aset.buat')->group(function () {
        Route::get('/aset/baru', [Aset::class, 'form']);
        Route::post('/aset', [Aset::class, 'simpan']);
        Route::post('/aset/{id}/{aksi}', [Aset::class, 'aksi']);
        Route::post('/pinjaman', [Aset::class, 'simpanPinjaman']);
        Route::post('/pinjaman/{id}/bayar/{angsuran}', [Aset::class, 'bayarAngsuran'])->whereNumber('angsuran');
    });
    Route::delete('/aset/{id}', [Aset::class, 'hapus'])->middleware('izin:aset.hapus');

    Route::middleware('izin:klaim.buat')->group(function () {
        Route::get('/klaim', [Klaim::class, 'index']);
        Route::post('/klaim', [Klaim::class, 'simpan'])->middleware('throttle:30,1');
        Route::get('/klaim/{id}/nota', [Klaim::class, 'nota']);
    });

    Route::middleware('izin:gaji.lihat')->group(function () {
        Route::get('/gaji', [Gaji::class, 'index']);
        Route::get('/gaji/{id}', [Gaji::class, 'lihat']);
        Route::get('/gaji/{id}/slip', [Gaji::class, 'semuaSlip']);
        Route::get('/gaji/{id}/bank', [Gaji::class, 'berkasBank']);
        Route::get('/slip/{id}', [Gaji::class, 'slip']);
        Route::get('/karyawan/{id}', [Gaji::class, 'karyawan']);
        Route::get('/absensi', [Gaji::class, 'absensi']);
        Route::get('/kasbon', [Gaji::class, 'kasbon']);
    });
    Route::middleware('izin:gaji.buat')->group(function () {
        Route::post('/gaji', [Gaji::class, 'buat']);
        Route::post('/gaji/{id}/{aksi}', [Gaji::class, 'aksi']);
        Route::post('/karyawan/{id}/komponen', [Gaji::class, 'simpanKomponen']);
        Route::post('/absensi', [Gaji::class, 'simpanAbsensi']);
        Route::post('/kasbon', [Gaji::class, 'simpanKasbon']);
    });

    Route::middleware('izin:pajak.lihat')->group(function () {
        Route::get('/pajak', [Pajak::class, 'index']);
        Route::get('/pajak/hitung', [Pajak::class, 'hitung']);
        Route::get('/pajak/ekspor/{jenis}', [Pajak::class, 'ekspor']);
        Route::get('/pajak/kirim', [Pajak::class, 'kirim']);
    });
    Route::middleware(['izin:pajak.buat', 'throttle:30,1'])->group(function () {
        Route::post('/pajak/kirim', [Pajak::class, 'kirimkan']);
        Route::post('/pajak/kiriman/{id}/{aksi}', [Pajak::class, 'aksiKiriman']);
    });
    Route::post('/pajak/setor', [Pajak::class, 'setor'])->middleware('izin:pajak.buat');

    Route::middleware('izin:kontak.lihat')->group(function () {
        Route::get('/kontak/{id}', [Relasi::class, 'kontak']);
        Route::get('/peluang', [Relasi::class, 'peluang']);
    });
    Route::middleware('izin:kontak.buat')->group(function () {
        Route::post('/kontak/{id}/portal', [Relasi::class, 'portal']);
        Route::post('/aktivitas', [Relasi::class, 'aktivitas']);
        Route::post('/aktivitas/{id}/selesai', [Relasi::class, 'selesaiAktivitas']);
        Route::post('/peluang', [Relasi::class, 'simpanPeluang']);
        Route::post('/peluang/{id}', [Relasi::class, 'simpanPeluang']);
        Route::post('/peluang/{id}/tahap', [Relasi::class, 'tahap']);
    });
    Route::get('/proyek/{id}', [Relasi::class, 'proyek'])->middleware('izin:proyek.lihat');
    Route::post('/proyek/{id}/waktu', [Relasi::class, 'waktu'])->middleware('izin:proyek.buat');
    Route::delete('/waktu/{id}', [Relasi::class, 'hapusWaktu'])->middleware('izin:proyek.buat');

    // Izin laporan diperiksa di pengendali menurut jenisnya.
    Route::get('/laporan', [Laporan::class, 'index']);
    Route::get('/laporan/{k}', [Laporan::class, 'tampil']);
    Route::post('/laporan/{k}/simpan', [Laporan::class, 'simpan']);
    Route::delete('/laporan/tersimpan/{id}', [Laporan::class, 'hapus'])->middleware('izin:laporan.buat');

    Route::get('/impor', [Impor::class, 'form']);
    Route::get('/impor/templat/{jenis}', [Impor::class, 'templat']);
    Route::post('/impor', [Impor::class, 'jalankan']);

    Route::get('/asisten', [Umum::class, 'asisten']);
    Route::post('/asisten', [Umum::class, 'tanya'])->middleware('throttle:20,1');
    Route::post('/asisten/struk', [Umum::class, 'bacaStruk'])->middleware('throttle:20,1');

    Route::middleware('izin:pengaturan.lihat')->group(function () {
        Route::get('/sambungan', [Sambungan::class, 'index']);
        Route::get('/sambungan/{id}', fn (int $id) => app(Sambungan::class)->form(request(), id: $id));
    });
    Route::middleware('izin:pengaturan.buat')->group(function () {
        Route::get('/sambungan/baru/{golongan}/{penyedia}', [Sambungan::class, 'form']);
        Route::post('/sambungan/baru/{golongan}/{penyedia}', [Sambungan::class, 'simpan']);
        Route::get('/sambungan/{id}/masuk', [Sambungan::class, 'masuk']);
        Route::match(['get', 'post'], '/sambungan/{id}/kembali', [Sambungan::class, 'kembali'])->middleware('throttle:20,1');
        Route::post('/sambungan/{id}', fn (int $id) => app(Sambungan::class)->simpan(request(), id: $id));
        Route::post('/sambungan/{id}/{aksi}', [Sambungan::class, 'aksi'])->whereIn('aksi', ['uji', 'daftar', 'kunci', 'hapus'])->middleware('throttle:30,1');
    });
    Route::post('/sambungan/{id}/tarik', [Sambungan::class, 'tarik'])->middleware('throttle:20,1');

    Route::middleware('izin:pengaturan.lihat')->prefix('pengaturan')->group(function () {
        Route::get('/', [Pengaturan::class, 'index']);
        Route::get('/perusahaan', [Pengaturan::class, 'perusahaan']);
        Route::get('/pengguna', [Pengaturan::class, 'pengguna']);
        Route::get('/akun-bawaan', [Pengaturan::class, 'akunBawaan']);
        Route::get('/nomor', [Pengaturan::class, 'nomor']);
        Route::get('/tarif', [Pengaturan::class, 'tarif']);
        Route::get('/integrasi', [Pengaturan::class, 'integrasi']);
        Route::get('/jejak', [Pengaturan::class, 'jejak']);
        Route::get('/cadangan', [Pengaturan::class, 'cadangan']);
    });
    Route::middleware('izin:pengaturan.buat')->prefix('pengaturan')->group(function () {
        Route::post('/perusahaan', [Pengaturan::class, 'simpanPerusahaan']);
        Route::post('/pengguna', [Pengaturan::class, 'tambahPengguna']);
        Route::post('/pengguna/{id}', [Pengaturan::class, 'ubahPengguna']);
        Route::get('/peran/baru', [Pengaturan::class, 'peran']);
        Route::get('/peran/{id}', [Pengaturan::class, 'peran']);
        Route::post('/peran', [Pengaturan::class, 'simpanPeran']);
        Route::post('/peran/{id}', [Pengaturan::class, 'simpanPeran']);
        Route::post('/akun-bawaan', [Pengaturan::class, 'simpanAkunBawaan']);
        Route::post('/nomor', [Pengaturan::class, 'simpanNomor']);
        Route::post('/tarif', [Pengaturan::class, 'simpanTarif']);
        Route::get('/integrasi/model', [Pengaturan::class, 'daftarModel']);
        Route::post('/integrasi/{jenis}', [Pengaturan::class, 'simpanIntegrasi']);
        Route::post('/kunci-api', [Pengaturan::class, 'kunciApi']);
        Route::post('/webhook', [Pengaturan::class, 'webhook']);
        Route::get('/cadangan/unduh', [Pengaturan::class, 'unduhCadangan']);
        Route::post('/hapus-perusahaan', [Perusahaan::class, 'hapus']);
    });
});
