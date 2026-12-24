# Akuntansi Vibetool

Software akuntansi dan pembukuan untuk usaha di Indonesia. Bisa dipakai lewat peramban di hosting sendiri, atau sebagai aplikasi Windows yang jalan tanpa internet.

**Dibuat Oleh : Harindra Darmawan. Powered By [Vibetool.Id](https://vibetool.id)**

![Beranda](docs/gambar/beranda.png)

## Isinya

- **Penjualan:** penawaran, pesanan, surat jalan, faktur, retur, uang muka, faktur berulang, kasir, komisi, dan target
- **Pembelian:** permintaan, pesanan, penerimaan, faktur, biaya, klaim karyawan, dan biaya impor
- **Kas dan bank:** pembayaran, giro, impor mutasi, dan rekonsiliasi
- **Stok:** banyak gudang, rata-rata atau FIFO, batch, nomor seri, paket, produksi, dan opname
- **Akuntansi:** jurnal, tutup buku, anggaran, aset, pinjaman, mata uang asing, dan konsolidasi
- **Pajak dan gaji:** PPN, PPh, PPh 21 TER, BPJS, slip gaji, dan berkas XML untuk Coretax
- **Laporan:** 53 laporan, bisa diunduh sebagai Excel, CSV, dan PDF
- **Lainnya:** peran pengguna, persetujuan, jejak perubahan, API, webhook, impor, dan cadangan

Daftar lengkap, termasuk fitur pesaing yang belum dibuat, ada di [perbandingan fitur](docs/perbandingan-fitur.md).

## Mencoba di komputer

Butuh PHP 8.3 atau lebih baru dengan ekstensi `gd`, `intl`, `mbstring`, `pdo_sqlite`, `sodium`, dan `zip`, serta Composer. Node.js tidak diperlukan karena tampilannya sudah dibangun.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

Buka http://localhost:8000, buat akun pertama, lalu tekan **Buka contoh** untuk melihat aplikasi yang sudah terisi.

## Aplikasi Windows

Unduh versi terbaru dari halaman [Releases](https://github.com/dirazerita/Software-Akuntansi-dan-Pembukuan-Vibetool/releases/latest):

- `Akuntansi-Vibetool-Setup-….exe`: pasang seperti biasa.
- `Akuntansi-Vibetool-….zip`: ekstrak, lalu jalankan `Akuntansi Vibetool.exe`.

Aplikasinya belum ditandatangani dengan sertifikat, jadi Windows bisa menampilkan peringatan SmartScreen saat pertama dibuka.

Data tersimpan di `%APPDATA%\Akuntansi Vibetool`. Salinannya dibuat sekali sehari saat aplikasi dibuka, dan 14 yang terakhir disimpan. Menu **Berkas** menyediakan salinan manual dan pemulihan. Menu **Bantuan** bisa membuat kata sandi baru.

Fitur yang butuh alamat publik tidak bekerja di versi Windows: tautan faktur untuk pelanggan, bayar daring, dan webhook masuk.

## Memasang di hosting

Contoh untuk hosting dengan SSH, misalnya Hostinger:

1. Buat basis data MySQL di panel, dan pilih PHP 8.3 atau lebih baru.
2. Taruh kode **di luar** `public_html`, misalnya `~/akuntansi`, lalu jalankan:

   ```bash
   cd ~/akuntansi
   composer install --no-dev --optimize-autoloader
   cp .env.example .env
   php artisan key:generate
   ```

3. Isi `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://alamat-anda`, `SESSION_SECURE_COOKIE=true`, dan data MySQL. Bila hanya untuk usaha sendiri, isi juga `IZINKAN_DAFTAR=false`.
4. Arahkan domain ke folder `public`. Bila panel tidak bisa mengubah folder domain, ganti `public_html` dengan tautan. Pindahkan dulu isi lamanya:

   ```bash
   mv ~/public_html ~/public_html_lama
   ln -s ~/akuntansi/public ~/public_html
   ```

5. Buat tabel dan siapkan tembolok:

   ```bash
   php artisan migrate --force
   php artisan config:cache
   php artisan view:cache
   ```

6. Tambahkan cron tiap menit. Tanpa ini, transaksi berulang, pengingat, laporan terjadwal, dan webhook tidak jalan.

   ```
   * * * * * cd ~/akuntansi && php artisan schedule:run >> /dev/null 2>&1
   ```

Memperbarui: `git pull`, `composer install --no-dev`, `php artisan migrate --force`, lalu ulangi langkah tembolok. Cadangkan basis data sebelumnya.

Kunci `APP_KEY` dipakai menyandikan kunci integrasi dan verifikasi dua langkah. Simpan di tempat aman dan jangan diganti setelah dipakai.

## Yang perlu akun Anda sendiri

Semuanya mati sampai kuncinya diisi di **Pengaturan, Integrasi dan API**:

| Fitur | Yang diperlukan |
| --- | --- |
| Bayar daring di faktur | Midtrans atau Xendit |
| WhatsApp otomatis | Fonnte atau WhatsApp Cloud API |
| Asisten dan baca struk | Kunci API Anthropic, biayanya ditagih ke akun Anda |
| Email | Server SMTP, diisi di `.env` |

Tombol kirim WhatsApp biasa langsung bisa dipakai tanpa akun tambahan.

## Pajak

Tarif dan aturannya dibaca pada 24 Desember 2026. Sumber tiap angka dan mana yang belum terbaca dari dokumen resmi ada di [catatan pajak dan standar](docs/riset/pajak-dan-sak.md). Tarif yang berubah bisa disesuaikan di **Pengaturan, Tarif** tanpa mengubah kode.

Berkas XML disusun menurut contoh DJP, tetapi belum pernah dicoba unggah ke Coretax. Coba dulu dengan satu berkas, dan minta konsultan pajak memeriksa hasil hitungan sebelum melapor.

## Perintah

| Perintah | Guna |
| --- | --- |
| `php artisan test` | Menjalankan semua uji |
| `php artisan akuntansi:sandi email` | Membuat kata sandi baru |
| `php artisan akuntansi:pengguna` | Daftar akun |
| `php artisan akuntansi:harian` | Pekerjaan harian, aman diulang |
| `php artisan akuntansi:salin berkas.sqlite` | Menyalin basis data SQLite |
| `npm install && npm run build` | Membangun ulang tampilan setelah mengubah CSS atau JS |

## Menerbitkan versi baru

Naikkan nomor di `config/app.php` dan `desktop/package.json`, lalu tulis catatannya di `docs/rilis/<versi>.md`. Setelah itu buka **Actions**, **Uji dan bangun**, **Run workflow**, dan isi nomor versinya. Rilis hanya terbit bila semua uji lulus.

Struktur kode dan aturan pengembangannya ada di [CLAUDE.md](CLAUDE.md).
