# Sambungan ke bank, marketplace, dan DJP

Dibaca 24 Desember 2026.

**Arti status**
- **resmi dibaca**: dari dokumentasi penyedianya sendiri.
- **sekunder**: dari SDK, panduan lama, atau pihak lain.
- **belum terverifikasi**: pengetahuan umum; cek dengan berkas atau akun asli.

Belum ada satu pun sambungan di bawah yang dicoba dengan akun sungguhan. Semuanya diuji dengan server tiruan yang menjawab menurut dokumentasi ini (`tests/Feature/Sambungan*Test.php`).

## Mutasi bank

| Jalur | Syarat | Yang dipakai aplikasi | Status |
|---|---|---|---|
| Moota | Daftar sendiri, isi saldo minimal Rp50.000. Moota masuk ke internet banking memakai sandi yang Anda berikan | API v2 `https://app.moota.co/api/v2`, token dari menu Apps & API | resmi dibaca |
| Mutasibank | Daftar sendiri. Juga memakai sandi internet banking | `https://mutasibank.co.id/api/v1`, webhook bertanda tangan | resmi dibaca |
| BCA langsung (SNAP BI) | Nasabah bisnis, formulir bertanda tangan, ada biaya tiap permintaan | Token bertanda tangan RSA, transaksi HMAC-SHA512, paling lama 31 hari sekali ambil | resmi dibaca |
| BRI langsung (SNAP BI) | Rekening giro dan dokumen perusahaan | Bentuk yang sama, server percobaan `sandbox.partner.api.bri.co.id` | resmi dibaca |
| Bank Raya | Sama dengan BRI | Tanggal ditulis `YYYY-MM-DD` | resmi dibaca |
| Mandiri, BNI | Kontrak dengan bank | Mengikuti bentuk umum SNAP; dokumentasinya tidak bisa dibaca | belum terverifikasi |

Moota dan Mutasibank menyimpan sandi internet banking Anda. Baca aturan bank soal membagikan sandi, dan pakai pengguna yang hanya bisa melihat bila bank menyediakannya.

## Marketplace

| Toko | Syarat | Status |
|---|---|---|
| WooCommerce | Kunci baca dari toko sendiri, tanpa persetujuan siapa pun | resmi dibaca |
| TikTok Shop dan Tokopedia | Satu pintu lewat TikTok Shop Partner Center. API Tokopedia yang lama ditutup 30 September 2025. Aplikasi untuk toko sendiri umumnya tanpa pemeriksaan | resmi dibaca |
| Shopee | Daftar di Open Platform dan tunggu persetujuan. Syaratnya tidak bisa dibaca tanpa masuk; bentuk permintaannya dari SDK dan panduan lama | sekunder |
| Lazada | Aplikasi buatan sendiri hanya untuk toko yang didaftarkan. Contoh tanda tangan di dokumentasinya cocok dengan kode ini | resmi dibaca |
| Berkas Seller Center | Tidak perlu akun developer | nama kolom berkas pencairan Shopee dan TikTok Shop belum terverifikasi |

Bila berkas ditolak karena nama kolomnya berbeda, tambahkan namanya di `app/Sambungan/Toko/Berkas.php`.

## Kirim pajak

- DJP tidak menyediakan jalur kirim langsung untuk aplikasi pembukuan. Kiriman hanya lewat penyedia jasa aplikasi perpajakan (PJAP) yang ditunjuk DJP (PER-5/PJ/2025). resmi dibaca
- Sipajak dipilih karena dokumentasinya terbuka: faktur pajak, bukti potong, kode billing, dan SPT Masa PPN. Akses diminta ke Sipajak; server percobaannya `staging-gateway-integration.sipajak.com`. resmi dibaca
- Klikpajak dan pajak.io tidak disambungkan. Isi permintaan Klikpajak tidak terbaca, dan dokumentasi pajak.io saling bertentangan.
- Penanda tangan tetap Anda, memakai Kode Otorisasi DJP. Passphrase-nya diminta tiap kali mengirim dan tidak disimpan.
- SPT Masa PPh 21 dan unifikasi tidak ada di jalur ini. XML-nya tetap diunggah ke Coretax.
