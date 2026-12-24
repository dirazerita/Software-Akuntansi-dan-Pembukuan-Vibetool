# Akuntansi Vibetool

Software akuntansi dan pembukuan untuk usaha di Indonesia. Bisa dipakai lewat peramban di hosting sendiri, dari HP, atau sebagai aplikasi Windows yang jalan tanpa internet. Tampilannya berbahasa Indonesia atau Inggris.

**Dibuat Oleh : Harindra Darmawan. Powered By [Vibetool.Id](https://vibetool.id)**

![Beranda](docs/gambar/beranda.png)

## Isinya

- **Penjualan:** penawaran, pesanan, surat jalan, faktur, retur, uang muka, faktur berulang, kasir, komisi, dan target
- **Toko daring:** pesanan Shopee, TikTok Shop, Tokopedia, Lazada, dan WooCommerce, lewat sambungan atau berkas Seller Center
- **Pembelian:** permintaan, pesanan, penerimaan, faktur, biaya, klaim karyawan, biaya impor, dan portal pemasok
- **Kas dan bank:** pembayaran, giro, mutasi otomatis atau impor, dan rekonsiliasi
- **Stok:** banyak gudang, rata-rata atau FIFO, batch, nomor seri, paket, produksi, dan opname
- **Akuntansi:** jurnal, tutup buku, anggaran, aset, pinjaman, mata uang asing, dan konsolidasi
- **Pajak dan gaji:** PPN, PPh, PPh 21 TER, BPJS, slip gaji, berkas XML untuk Coretax, dan kirim lewat PJAP
- **Laporan:** 53 laporan dan penyusun laporan sendiri, bisa diunduh sebagai Excel, CSV, dan PDF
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

## Aplikasi HP

Folder `android` dan `ios` berisi aplikasi untuk Android 8 ke atas dan iPhone dengan iOS 17 ke atas. Keduanya membuka versi web di hosting Anda, ditambah pemindai barcode, foto nota, unduhan, cetak, dan kunci layar. Android juga memberi tahu saat ada kabar baru. Aplikasi HP tidak bisa membuka data dari aplikasi Windows.

- **Android, untuk dicoba:** ambil `Akuntansi-Vibetool-Android` dari halaman Actions. APK uji coba ditandatangani kunci sekali pakai, jadi hapus dulu yang lama sebelum memasang yang baru.
- **Android, untuk dibagikan:** buat kunci dengan `keytool -genkeypair -v -keystore rilis.jks -alias akuntansi -keyalg RSA -keysize 2048 -validity 10000`. Simpan isinya di **Settings, Secrets** repo sebagai `ANDROID_KUNCI_BASE64` (hasil `base64 -w0 rilis.jks`), `ANDROID_KUNCI_SANDI`, dan `ANDROID_KUNCI_ALIAS`. Actions lalu membuat APK dan AAB untuk Play Store. Jangan sampai kunci ini hilang.
- **iPhone:** buka `ios/AkuntansiVibetool.xcodeproj` di Xcode 16 atau lebih baru, pilih tim Apple Developer Anda, lalu Archive.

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

Semuanya mati sampai kuncinya diisi di **Pengaturan, Integrasi dan API** atau **Pengaturan, Sambungan**:

| Fitur | Yang diperlukan |
| --- | --- |
| Bayar daring di faktur | Midtrans atau Xendit |
| WhatsApp otomatis | Fonnte atau WhatsApp Cloud API |
| Asisten dan baca struk | Kunci API Anthropic, biayanya ditagih ke akun Anda |
| Email | Server SMTP, diisi di `.env` |
| Mutasi bank otomatis | Moota, Mutasibank, atau kontrak API dengan bank |
| Pesanan marketplace otomatis | Akun developer Shopee, TikTok Shop, atau Lazada. WooCommerce cukup kunci dari toko sendiri |
| Kirim pajak | Akun API Sipajak dan Kode Otorisasi DJP |
| Aplikasi HP di toko aplikasi | Akun Google Play Console dan Apple Developer |

Tombol kirim WhatsApp biasa dan unggah berkas pesanan dari Seller Center langsung bisa dipakai tanpa akun tambahan. Syarat tiap layanan dan mana yang belum dicoba dengan akun asli ada di [catatan sambungan](docs/riset/sambungan.md).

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
| `php artisan akuntansi:sambungan` | Mengambil mutasi dan pesanan, jalan sendiri lewat cron |
| `php artisan akuntansi:salin berkas.sqlite` | Menyalin basis data SQLite |
| `npm install && npm run build` | Membangun ulang tampilan setelah mengubah CSS atau JS |

## Menerbitkan versi baru

Naikkan nomor di `config/app.php`, `desktop/package.json`, dan `MARKETING_VERSION` di proyek iOS, lalu tulis catatannya di `docs/rilis/<versi>.md`. Setelah itu buka **Actions**, **Uji dan bangun**, **Run workflow**, dan isi nomor versinya. Rilis hanya terbit bila semua uji lulus.

Struktur kode dan aturan pengembangannya ada di [CLAUDE.md](CLAUDE.md).
