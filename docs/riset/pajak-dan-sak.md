# Pajak dan standar akuntansi Indonesia untuk aplikasi pembukuan

Dibaca 24 Desember 2026. Data untuk mesin: `pajak.json`.

**Arti status**
- **resmi dibaca**: isi dibaca dari dokumen di situs resmi (pajak.go.id, jdih.kemenkeu.go.id, peraturan.go.id, bpjsketenagakerjaan.go.id, iaiglobal.or.id). Pembacaan lewat alat pengambil halaman yang meringkas; beberapa PDF adalah hasil pindai.
- **sekunder**: dari media pajak, firma, atau kode sumber terbuka.
- **belum terverifikasi**: pengetahuan umum atau turunan logis; cek sebelum dipakai.

## 0. Yang berubah 2025-2026 dan yang menggantung untuk 2027

| Hal | Keadaan per 24-12-2026 | Status |
|---|---|---|
| PPh final UMKM 0,5% | **Berubah.** PP 20/2026 berlaku 22 April 2026. Tanpa batas waktu untuk orang pribadi dan perseroan perorangan; koperasi 4 tahun; CV, firma, PT biasa, BUMDes yang baru terdaftar tidak boleh lagi | resmi dibaca |
| PTKP | **Belum berubah** (Rp54 juta). Pemerintah berencana menaikkan di 2027, angka dan tanggal belum ditetapkan; Menko menyebut tidak berlaku di Januari 2027 | sekunder ([DDTC](https://news.ddtc.co.id/berita/nasional/1823568/bebas-pajak-karyawan-hingga-kenaikan-ptkp-masuk-paket-insentif-2027), [Pajakku](https://pajakku.com/artikel/pemerintah-siapkan-ptkp-baru-kapan-mulai-berlaku)) |
| PPh 21 ditanggung pemerintah | 2026: PMK 105/2025, lima sektor, bruto s.d. Rp10 juta/bulan. 2027: rencana semua sektor; PMK dijanjikan sebelum 1 Januari 2027, **belum ditemukan terbit** | sekunder ([Kawan Pajak, 13-12-2026](https://www.kawanpajak.com/artikel/pph-21-dtp-2027-gaji-10-juta-semua-sektor-status-syarat)) |
| PPh 22 marketplace 0,5% | Berjalan sejak 1 Oktober 2026 untuk Tokopedia, Shopee, Blibli, Lazada (PMK 37/2025) | sekunder ([Ortax](https://ortax.org/pajak-marketplace-berlaku-sejak-oktober-pph-pasal-22-terkumpul-rp254-66-miliar)) |
| Batas upah Jaminan Pensiun | Naik jadi Rp11.086.300 mulai Maret 2026; naik lagi Maret 2027 (angka belum ada) | sekunder, lihat bagian 6 |
| Diskon JKK padat karya | Berakhir dengan iuran Januari 2026; tidak ditemukan perpanjangan | resmi dibaca |
| Diskon JKK/JKM peserta bukan penerima upah | Transportasi sampai Maret 2027; sektor lain berakhir Desember 2026 | resmi dibaca |
| PPN | Tidak berubah: 12% x 11/12. JDIH mencatat PMK 131/2024 berlaku tanpa riwayat perubahan | resmi dibaca |
| PER-11/PJ/2025 | Diubah PER-12/PJ/2026, berlaku 1 Oktober 2026 (pembetulan SPT, penanda tangan bukti potong, nama BP21) | sebagian resmi dibaca, sebagian [sekunder](https://news.ddtc.co.id/berita/nasional/1822887/djp-rilis-per-12pj2026-ini-poin-penting-perubahan-aturan-e-bupot) |
| PSAK 118 | Berlaku 1 Januari 2027, menggantikan PSAK 201 | resmi dibaca |

**Akibat untuk aplikasi:** semua tarif, PTKP, dan batas upah harus disimpan dengan `berlaku_mulai` dan `berlaku_sampai`, bisa diperbarui tanpa rilis aplikasi baru.

## 1. PPN

| Aturan | Nilai | Dasar | Sumber | Status |
|---|---|---|---|---|
| Tarif | 12% | PMK 131/2024 Pasal 2, 3 | [JDIH](https://jdih.kemenkeu.go.id/api/download/ad276b82-94bd-4197-b409-af33e2842cd6/2024pmkeuangan131.pdf) | resmi dibaca |
| Barang mewah (objek PPnBM) | DPP harga jual penuh, efektif 12% (konsumen akhir sejak 1-2-2025) | Pasal 2 ayat (2)-(3), Pasal 5 | sama | resmi dibaca |
| Selain barang mewah, termasuk semua JKP | DPP = 11/12 x harga jual/penggantian/nilai impor, efektif 11% | Pasal 3 ayat (2)-(3) | sama | resmi dibaca |
| Pajak masukan | tetap dapat dikreditkan sesuai ketentuan | Pasal 3 ayat (4) | sama | resmi dibaca |
| Status PMK 131/2024 | berlaku sejak 1-1-2025, belum ada riwayat perubahan | | [JDIH](https://jdih.kemenkeu.go.id/dok/pmk-131-tahun-2024) | resmi dibaca |
| Nilai lain dan besaran tertentu khusus | disesuaikan dengan faktor 11/12 | PMK 11/2025, berlaku 4-2-2025 | [SP-4/2025 DJP](https://www.pajak.go.id/sites/default/files/2025-02/SP-4%20PEMERINTAH%20TERBITKAN%20ATURAN%20DPP%20NILAI%20LAIN%20DAN%20BESARAN%20TERTENTU%20PPN.pdf) | resmi dibaca |
| Contoh besaran tertentu | membangun sendiri 20% x 11/12 x tarif; komisi agen asuransi 10% x 11/12 x tarif; komisi pialang 20% x 11/12 x tarif. Kripto dihapus sejak 1-8-2025 | PMK 53/2025 | [Ortax](https://ortax.org/pmk-53-2025-rilis-apa-saja-ketentuan-yang-diubah) | sekunder |
| Ambang wajib PKP | peredaran bruto > Rp4,8 miliar setahun; lapor paling lambat akhir tahun buku; mulai memungut masa pertama tahun buku berikutnya | PMK 81/2024 Pasal 62 stdd PMK 1/2026 | [DDTC](https://news.ddtc.co.id/berita/nasional/1823581/ingat-ini-batas-waktu-pengusaha-wajib-dikukuhkan-jadi-jadi-pkp) | sekunder |

**Rumus per baris:** `DPP = harga x qty - diskon`; `DPP_lain = DPP x 11/12`; `PPN = DPP_lain x 12%`.

**Kode dan NSFP 17 digit**: 2 digit kode transaksi + 2 digit kode status + 13 digit nomor seri dari DJP (PER-11/PJ/2025 Pasal 37, [resmi dibaca](https://www.pajak.go.id/sites/default/files/lampiran/PER-11_PJ_2025_0.pdf)). Nomor diberikan otomatis saat diunggah (Pasal 43), jadi aplikasi tidak boleh membuat nomor sendiri.

| Kode | Dipakai untuk |
|---|---|
| 01 | Penyerahan umum, PPN dipungut penjual, DPP harga jual penuh. Setelah PMK 131/2024: barang mewah |
| 02 | Pemungut PPN instansi pemerintah |
| 03 | Pemungut PPN lain, atau pihak lain (Pasal 32A UU KUP) |
| 04 | DPP nilai lain, termasuk 11/12. **Kode bawaan untuk sebagian besar usaha** |
| 05 | Besaran tertentu (Pasal 9A ayat (1) UU PPN) |
| 06 | Turis asing dalam skema pengembalian PPN |
| 07 | PPN tidak dipungut atau ditanggung pemerintah |
| 08 | PPN dibebaskan |
| 09 | Aktiva yang tidak untuk diperjualbelikan (Pasal 16D) |
| 10 | Penyerahan lain dengan tarif selain Pasal 7 ayat (1) |

Sumber: kode 01-05 dan 07-10 di [lampiran PER-1/PJ/2025](https://pajak.go.id/sites/default/files/lampiranper01pj2025.pdf) (resmi dibaca); 06 dan urutan prioritas di [DDTC tentang PER-11/PJ/2025](https://news.ddtc.co.id/berita/nasional/1812590/bingung-tentukan-kode-faktur-coba-pakai-hierarki-ini) (sekunder). Lampiran D PER-11/PJ/2025 sendiri tidak terbaca.

**Bila cocok lebih dari satu kode:** 07/08, lalu 02/03, lalu 06/10, lalu 09, lalu 04/05, terakhir 01.

## 2. PPh Pasal 21

### Tarif Pasal 17 dan PTKP

| Penghasilan kena pajak setahun | Tarif |
|---|---|
| s.d. Rp60 juta | 5% |
| > Rp60 juta s.d. Rp250 juta | 15% |
| > Rp250 juta s.d. Rp500 juta | 25% |
| > Rp500 juta s.d. Rp5 miliar | 30% |
| > Rp5 miliar | 35% |

Dasar: UU PPh Pasal 17 ayat (1) huruf a stdtd UU 7/2021. Sumber: [naskah UU HPP, pajak.go.id](https://pajak.go.id/berkas/peraturan/BG15zk0dVk/naskah). Resmi dibaca.

| Status | PTKP setahun (Rp) | Kategori TER |
|---|---|---|
| TK/0 | 54.000.000 | A |
| TK/1 | 58.500.000 | A |
| K/0 | 58.500.000 | A |
| TK/2 | 63.000.000 | B |
| K/1 | 63.000.000 | B |
| TK/3 | 67.500.000 | B |
| K/2 | 67.500.000 | B |
| K/3 | 72.000.000 | C |

Diri sendiri 54 juta; kawin +4,5 juta; tanggungan +4,5 juta, paling banyak 3. Dasar: UU PPh Pasal 7; kategori di PP 58/2023 Pasal 2. Sumber: [siaran pers DJP](https://pajak.go.id/id/siaran-pers/perhitungan-pph-21-lebih-mudah-berikut-ketentuannya). Resmi dibaca. Status K/I (penghasilan istri digabung, +54 juta) belum terverifikasi. Status PTKP dikunci pada awal tahun kalender (PMK 168/2023 Pasal 9).

### TER bulanan (PP 58/2023 Lampiran A, B, C)

Tarif dikali **seluruh** bruto sebulan, bukan berlapis. Batas atas inklusif.

| No | A s.d. (Rp) | A % | B s.d. (Rp) | B % | C s.d. (Rp) | C % |
|---|---|---|---|---|---|---|
| 1 | 5.400.000 | 0 | 6.200.000 | 0 | 6.600.000 | 0 |
| 2 | 5.650.000 | 0,25 | 6.500.000 | 0,25 | 6.950.000 | 0,25 |
| 3 | 5.950.000 | 0,5 | 6.850.000 | 0,5 | 7.350.000 | 0,5 |
| 4 | 6.300.000 | 0,75 | 7.300.000 | 0,75 | 7.800.000 | 0,75 |
| 5 | 6.750.000 | 1 | 9.200.000 | 1 | 8.850.000 | 1 |
| 6 | 7.500.000 | 1,25 | 10.750.000 | 1,5 | 9.800.000 | 1,25 |
| 7 | 8.550.000 | 1,5 | 11.250.000 | 2 | 10.950.000 | 1,5 |
| 8 | 9.650.000 | 1,75 | 11.600.000 | 2,5 | 11.200.000 | 1,75 |
| 9 | 10.050.000 | 2 | 12.600.000 | 3 | 12.050.000 | 2 |
| 10 | 10.350.000 | 2,25 | 13.600.000 | 4 | 12.950.000 | 3 |
| 11 | 10.700.000 | 2,5 | 14.950.000 | 5 | 14.150.000 | 4 |
| 12 | 11.050.000 | 3 | 16.400.000 | 6 | 15.550.000 | 5 |
| 13 | 11.600.000 | 3,5 | 18.450.000 | 7 | 17.050.000 | 6 |
| 14 | 12.500.000 | 4 | 21.850.000 | 8 | 19.500.000 | 7 |
| 15 | 13.750.000 | 5 | 26.000.000 | 9 | 22.700.000 | 8 |
| 16 | 15.100.000 | 6 | 27.700.000 | 10 | 26.600.000 | 9 |
| 17 | 16.950.000 | 7 | 29.350.000 | 11 | 28.100.000 | 10 |
| 18 | 19.750.000 | 8 | 31.450.000 | 12 | 30.100.000 | 11 |
| 19 | 24.150.000 | 9 | 33.950.000 | 13 | 32.600.000 | 12 |
| 20 | 26.450.000 | 10 | 37.100.000 | 14 | 35.400.000 | 13 |
| 21 | 28.000.000 | 11 | 41.100.000 | 15 | 38.900.000 | 14 |
| 22 | 30.050.000 | 12 | 45.800.000 | 16 | 43.000.000 | 15 |
| 23 | 32.400.000 | 13 | 49.500.000 | 17 | 47.400.000 | 16 |
| 24 | 35.400.000 | 14 | 53.800.000 | 18 | 51.200.000 | 17 |
| 25 | 39.100.000 | 15 | 58.500.000 | 19 | 55.800.000 | 18 |
| 26 | 43.850.000 | 16 | 64.000.000 | 20 | 60.400.000 | 19 |
| 27 | 47.800.000 | 17 | 71.000.000 | 21 | 66.700.000 | 20 |
| 28 | 51.400.000 | 18 | 80.000.000 | 22 | 74.500.000 | 21 |
| 29 | 56.300.000 | 19 | 93.000.000 | 23 | 83.200.000 | 22 |
| 30 | 62.200.000 | 20 | 109.000.000 | 24 | 95.600.000 | 23 |
| 31 | 68.600.000 | 21 | 129.000.000 | 25 | 110.000.000 | 24 |
| 32 | 77.500.000 | 22 | 163.000.000 | 26 | 134.000.000 | 25 |
| 33 | 89.000.000 | 23 | 211.000.000 | 27 | 169.000.000 | 26 |
| 34 | 103.000.000 | 24 | 374.000.000 | 28 | 221.000.000 | 27 |
| 35 | 125.000.000 | 25 | 459.000.000 | 29 | 390.000.000 | 28 |
| 36 | 157.000.000 | 26 | 555.000.000 | 30 | 463.000.000 | 29 |
| 37 | 206.000.000 | 27 | 704.000.000 | 31 | 561.000.000 | 30 |
| 38 | 337.000.000 | 28 | 957.000.000 | 32 | 709.000.000 | 31 |
| 39 | 454.000.000 | 29 | 1.405.000.000 | 33 | 965.000.000 | 32 |
| 40 | 550.000.000 | 30 | di atasnya | 34 | 1.419.000.000 | 33 |
| 41 | 695.000.000 | 31 |  |  | di atasnya | 34 |
| 42 | 910.000.000 | 32 |  |  |  |  |
| 43 | 1.400.000.000 | 33 |  |  |  |  |
| 44 | di atasnya | 34 |  |  |  |  |

Jumlah baris: **A 44, B 40, C 41**, sesuai perkiraan. Sumber: [Lampiran PP 58/2023, pajak.go.id](https://www.pajak.go.id/sites/default/files/lampiran/Lampiran%20PP58TAHUN2023.pdf) (resmi dibaca, PDF hasil pindai). Pembanding: [Klikpajak](https://klikpajak.id/blog/tips-pajak/pajak-penghasilan-pasal-21) (sekunder). Semua baris di kedua sumber sama. Klikpajak salah menulis kategori C sebagai TK/3; yang benar K/3.

### TER harian (pegawai tidak tetap, tidak dibayar bulanan)

| Bruto sehari / rata-rata sehari | Hitungan |
|---|---|
| s.d. Rp450.000 | 0% |
| > Rp450.000 s.d. Rp2.500.000 | 0,5% x bruto sehari |
| > Rp2.500.000 | tarif Pasal 17 x 50% x bruto sehari |

Dasar: PP 58/2023 Lampiran D; PMK 168/2023 Pasal 12 dan 16. Pegawai tidak tetap yang dibayar bulanan memakai TER bulanan. Bukan pegawai: tarif Pasal 17 x 50% x bruto. Resmi dibaca: [PMK 168/2023](https://peraturan.go.id/files/permenkeu-no-168-tahun-2023.pdf).

### Pegawai tetap: bulan biasa dan masa pajak terakhir

- **Januari-November:** `PPh 21 = TER(kategori, bruto sebulan) x bruto sebulan` (Pasal 15 ayat (1) huruf a).
- **Desember atau bulan berhenti:**
  1. Bruto setahun
  2. Kurangi biaya jabatan 5%, maksimal **Rp500.000/bulan atau Rp6.000.000/tahun** (Pasal 10)
  3. Kurangi iuran pensiun dan JHT yang dibayar pegawai, serta zakat wajib lewat pemberi kerja
  4. Kurangi PTKP, bulatkan PKP ke bawah ke ribuan penuh (Pasal 8)
  5. Terapkan tarif Pasal 17
  6. Kurangi PPh 21 yang sudah dipotong masa sebelumnya
- **Hasil negatif:** kelebihan dikembalikan ke pegawai bersama bukti potong, paling lambat akhir bulan setelah masa pajak terakhir (Pasal 21).
- **Bagian tahun dengan penghasilan disetahunkan:** PPh dihitung proporsional (Pasal 15 ayat (3)).
- **Pensiunan:** biaya pensiun 5%, maksimal Rp200.000/bulan atau Rp2.400.000/tahun (Pasal 11).
- **Bruto** mencakup premi JKK, JKM, dan BPJS Kesehatan yang dibayar pemberi kerja; iuran JHT dan JP bagian pemberi kerja tidak termasuk (belum terverifikasi pasalnya).

**Uji cepat (leaflet DJP, resmi dibaca):** bruto Rp15 juta/bulan, kategori A, TER 6% = Rp900.000 x 11 = Rp9.900.000. PKP setahun Rp113.700.000, PPh Rp11.055.000. Desember = **Rp1.155.000**. [Leaflet](https://pajak.go.id/sites/default/files/2024-02/Leaflet%20PPh%2021%20TER.pdf)

### Tanpa NPWP

- Tarif 20% lebih tinggi: UU PPh Pasal 21 ayat (5a), [UU 36/2008](https://peraturan.go.id/files/uu36-2008bt.pdf). Resmi dibaca.
- **Tidak dikenakan** bila NIK penerima sudah terintegrasi dengan sistem DJP: PENG-6/PJ.09/2024 butir 7, juga berlaku untuk PPh 22 dan 23. Sekunder: [Pajakku](https://pajakku.com/artikel/perlakuan-pph-bagi-wp-tanpa-npwp-pasca-nik-berlaku).
- Saran: bawaan tanpa tambahan; sediakan saklar "NIK belum valid di DJP".

### PPh 21 DTP 2026

PMK 105/2025: alas kaki, tekstil/pakaian jadi, furnitur, kulit, pariwisata; pegawai tetap bruto s.d. Rp10 juta (dilihat pada Januari atau bulan pertama bekerja), tidak tetap s.d. Rp500.000/hari. Pajak tetap dihitung, lalu dibayarkan tunai ke pegawai. Sekunder.

## 3. PPh 23, 4(2), final UMKM, dan 22

### PPh 23 (dari bruto, tidak termasuk PPN)

| Objek | Tarif | Status |
|---|---|---|
| Dividen, bunga, royalti, hadiah/bonus selain objek PPh 21 | 15% | resmi dibaca |
| Sewa harta selain tanah/bangunan | 2% | resmi dibaca |
| Jasa teknik, manajemen, konsultan, dan jasa lain (PMK 141/PMK.03/2015) | 2% | resmi dibaca (UU); daftar jasa sekunder |
| Penerima tanpa NPWP | dua kali tarif | resmi dibaca, Pasal 23 ayat (1a) |

Dasar: UU PPh Pasal 23. Sumber: [UU 36/2008](https://peraturan.go.id/files/uu36-2008bt.pdf). Dividen ke orang pribadi dalam negeri: final paling tinggi 10% (Pasal 17 ayat (2c)). Pengecualian dividen untuk badan dalam negeri belum diperiksa.

### PPh final Pasal 4 ayat (2)

| Objek | Tarif | Dasar | Status |
|---|---|---|---|
| Sewa tanah/bangunan | 10% bruto, termasuk biaya perawatan, keamanan, layanan | PP 34/2017 Pasal 4 | [resmi dibaca](https://peraturan.go.id/files/pp34-2017bt.pdf) |
| Pekerjaan konstruksi, SBU kecil atau SKK perseorangan | 1,75% | PP 9/2022 | [resmi dibaca](https://pajak.go.id/id/siaran-pers/tarif-pph-final-jasa-konstruksi-turun) |
| Pekerjaan konstruksi tanpa SBU/SKK | 4% | sama | resmi dibaca |
| Pekerjaan konstruksi, SBU selain kecil | 2,65% | sama | resmi dibaca |
| Konstruksi terintegrasi, dengan SBU | 2,65% | sama | resmi dibaca |
| Konstruksi terintegrasi, tanpa SBU | 4% | sama | resmi dibaca |
| Konsultansi konstruksi, dengan SBU/SKK | 3,5% | sama | resmi dibaca |
| Konsultansi konstruksi, tanpa SBU/SKK | 6% | sama | resmi dibaca |
| Pengalihan hak tanah/bangunan | 2,5% | PP 34/2016 | sekunder |

Bila penyewa bukan pemotong, pemilik menyetor sendiri (PP 34/2017 Pasal 3 ayat (3)).

### PPh final UMKM: PP 55/2022 stdd PP 20/2026

Resmi dibaca: [PP 20/2026](https://jdih.kemenkeu.go.id/api/download/d057ff82-50e7-4127-b66b-f704a36f071d/2026pp020.pdf), [PP 55/2022](https://jdih.kemenkeu.go.id/download/cab6ec99-3dbc-47c6-adbf-ea5f0f7117d6/55TAHUN2022PP.pdf), [FAQ DJP](https://pajak.go.id/sites/default/files/2026-10/FAQ%20PP%20NOMOR%2020%20TAHUN%202026%20Penyesuaian%20Pengaturan%20di%20Bidang%20Pajak%20Penghasilan.pdf).

- **Tarif 0,5%** dari bruto per bulan (Pasal 56); omzet setahun paling banyak **Rp4,8 miliar** (Pasal 57).
- **Bebas Rp500 juta pertama** per tahun, **hanya orang pribadi**, dihitung kumulatif sejak masa pertama tahun pajak (PP 55/2022 Pasal 60 ayat (2); tidak ada di daftar pasal yang diubah PP 20/2026).
- **Omzet untuk uji Rp4,8 miliar digabung:** usaha + pekerjaan bebas; suami-istri; orang pribadi + perseroan perorangan yang didirikannya (Pasal 57 ayat (2) huruf e, Pasal 58).
- **Jasa pekerjaan bebas** tidak boleh memakai 0,5%, termasuk pembuat konten daring (Pasal 56 ayat (4)).
- Memilih tarif umum: wajib memberi tahu DJP.

| Siapa | Batas waktu sekarang |
|---|---|
| Orang pribadi | Tidak ada (Pasal 59 dihapus). Yang masanya habis 2024: boleh untuk 2025 dan 2026; habis 2025: boleh untuk 2026 |
| Perseroan perorangan | Tidak ada. Yang masanya habis 2025: boleh untuk 2026 |
| Koperasi | 4 tahun pajak sejak terdaftar. Koperasi lama yang masanya habis 2024-2029: boleh untuk 2025-2029 |
| CV, firma, BUMDes terdaftar sebelum 22-4-2026 | Lanjut sampai masa lama habis (4 tahun, PP 55/2022 Pasal 59) |
| PT biasa terdaftar sebelum 22-4-2026 | Lanjut sampai masa lama habis (3 tahun) |
| CV, firma, PT biasa, BUMDes terdaftar sejak 22-4-2026 | **Tidak boleh**; tarif umum dengan Pasal 31E |
| Orang pribadi + perseroan perorangan yang gabungan omzetnya > Rp4,8 miliar, atau perseroan perorangan jasa keahlian | Hanya sampai akhir 2026 |

**Untuk aplikasi:** butuh isian bentuk usaha, tanggal terdaftar, dan omzet kumulatif. Beri peringatan menjelang akhir masa. Contoh turunan (belum terverifikasi): PT terdaftar 2024 selesai setelah tahun pajak 2026.

### PPh 22 pokok

Impor dengan API 2,5%; tanpa API 7,5%; pembelian oleh bendahara pemerintah/BUMN 1,5% dari harga tanpa PPN; bahan hasil pertanian/kehutanan belum diolah 0,25%; semen 0,25%; kertas 0,1%; baja 0,3%; otomotif 0,45%; farmasi 0,3%. Sekunder: [OnlinePajak](https://www.online-pajak.com/pajak/tarif-terbaru-pph-pasal-22/). Dasar PMK 51/2025, berlaku 1-8-2025 ([abstrak resmi dibaca](https://jdih.kemenkeu.go.id/api/download/f40b0da8-a70e-4328-ad47-d11514c29f0c/51%20Tahun%202025.pdf)); tabel tarif resminya tidak terbaca. Tanpa NPWP dua kali (UU PPh Pasal 22 ayat (3), resmi dibaca).

**Marketplace:** 0,5% dari bruto tagihan tanpa PPN/PPnBM. Orang pribadi beromzet s.d. Rp500 juta tidak dipungut bila menyerahkan surat pernyataan. Impor data marketplace perlu kolom "PPh 22 dipungut" sebagai kredit atau bagian pelunasan PPh final (perlakuan kredit/final belum terverifikasi).

## 4. PPh badan

| Aturan | Nilai | Dasar | Status |
|---|---|---|---|
| Tarif | 22% | UU PPh Pasal 17 ayat (1) huruf b | resmi dibaca |
| Perseroan terbuka memenuhi syarat | 3 poin lebih rendah (19%) | Pasal 17 ayat (2b) | resmi dibaca |
| Fasilitas UMKM badan | tarif dipotong 50% (jadi 11%) untuk PKP dari omzet s.d. Rp4,8 miliar, bila omzet s.d. Rp50 miliar | Pasal 31E | [resmi dibaca](https://peraturan.go.id/files/uu36-2008bt.pdf) dan [DDTC](https://news.ddtc.co.id/berita/nasional/1810053/wp-badan-umkm-bisa-pakai-insentif-pasal-31e-tarif-pph-jadi-11-persen) |
| Angsuran PPh 25 | (PPh terutang SPT tahun lalu - PPh 21/22/23 yang dipotong - kredit PPh 24) / 12 | Pasal 25 ayat (1) | resmi dibaca |
| Badan baru | tidak ada angsuran PPh 25 di tahun terdaftar | FAQ PP 20/2026 butir 6 | resmi dibaca |

**Rumus Pasal 31E** (pembagian di atas Rp4,8 miliar: SE-02/PJ/2015, belum dibaca langsung):
- Omzet s.d. Rp4,8 miliar: `PPh = 11% x PKP`
- Omzet > Rp4,8 miliar s.d. Rp50 miliar: `PKP_fasilitas = 4,8 miliar / omzet x PKP`; `PPh = 11% x PKP_fasilitas + 22% x (PKP - PKP_fasilitas)`
- Omzet > Rp50 miliar: `PPh = 22% x PKP`

Suap dan gratifikasi tidak boleh jadi biaya fiskal (PP 20/2026 Pasal 20A): tambahkan sebagai koreksi positif.

## 5. Penyusutan fiskal (PMK 72/2023)

| Kelompok | Masa | Garis lurus | Saldo menurun |
|---|---|---|---|
| 1 | 4 tahun | 25% | 50% |
| 2 | 8 tahun | 12,5% | 25% |
| 3 | 16 tahun | 6,25% | 12,5% |
| 4 | 20 tahun | 5% | 10% |
| Bangunan permanen | 20 tahun | 5% | tidak boleh |
| Bangunan tidak permanen | 10 tahun | 10% | tidak boleh |

- Mulai **bulan pengeluaran**; aset dalam pengerjaan mulai bulan selesai (Pasal 5).
- Bangunan permanen dengan masa lebih dari 20 tahun boleh memakai masa sebenarnya, taat asas (Pasal 6).
- Harta yang tidak ada di daftar masuk kelompok 3 (Pasal 4).
- Harta tak berwujud memakai kelompok 1-4 (Pasal 9). Software aplikasi khusus: kelompok 1 (Pasal 10). Software aplikasi umum: langsung biaya (Pasal 11).
- Pada saldo menurun, sisa nilai buku di akhir masa manfaat disusutkan sekaligus (UU PPh Pasal 11, belum terverifikasi).

Sumber: [PMK 72/2023](https://peraturan.go.id/files/permenkeu-no-72-tahun-2023.pdf). Resmi dibaca.

## 6. BPJS

### Ketenagakerjaan (penerima upah)

| Program | Pemberi kerja | Pekerja | Batas upah |
|---|---|---|---|
| JHT | 3,7% | 2% | tidak ada |
| JKK | 0,24 / 0,54 / 0,89 / 1,27 / 1,74% (sangat rendah sampai sangat tinggi) | - | tidak ada |
| JKM | 0,3% | - | tidak ada |
| JP | 2% | 1% | **Rp11.086.300 sejak Maret 2026** (sebelumnya Rp10.547.400) |
| JKP | tidak ada tagihan tambahan: 0,22% pemerintah + 0,14% diambil dari JKK = 0,36% | - | Rp5.000.000 (sekunder) |

- Tarif: [artikel BPJS Ketenagakerjaan](https://www.bpjsketenagakerjaan.go.id/artikel/18913/artikel-berapa-besaran-iuran-jht-jkk-jkm-jp-dan-jkp), terbit 17-12-2025. Resmi dibaca.
- JKP 0,36% sejak 7-2-2025 (PP 6/2025), tidak lagi diambil dari JKM: [berita BPJS Ketenagakerjaan](https://www.bpjsketenagakerjaan.go.id/berita/29344/Pemerintah-Optimalkan-Perlindungan-Pekerja-Lewat-PP-JKP-&-JKK). Resmi dibaca.
- Batas JP 2026: [Antara 17-3-2026](https://jateng.antaranews.com/berita/625410/bpjs-ketenagakerjaan-sosialisasikan-batasan-upah-jaminan-pensiun) mengutip pejabat BPJS; angka sama di [kumparan](https://kumparan.com/berita-bisnis/aturan-baru-bpjs-ketenagakerjaan-2026-cek-batas-maksimal-upah-28IQNPoLgbR). **Surat resminya tidak ditemukan.**
- Beberapa situs menulis JKK 0,10-1,60%. Itu bagian JKK setelah dikurangi 0,14% untuk JKP; yang ditagih tetap 0,24-1,74%.

**Diskon**

| Program | Penerima | Masa | Dasar | Status |
|---|---|---|---|---|
| JKK 50% | industri padat karya | Februari 2025 - Januari 2026, **sudah berakhir** | PP 7/2025 jo. [PP 36/2025](https://www.peraturan.go.id/files/pp-no-36-tahun-2025.pdf) Pasal 10A | resmi dibaca |
| JKK dan JKM 50% | bukan penerima upah, transportasi (ojol, sopir, kurir) | Januari 2026 - Maret 2027 | [PP 50/2025](https://www.peraturan.go.id/files/pp-no-50-tahun-2025.pdf) Pasal 7 | resmi dibaca |
| JKK dan JKM 50% | bukan penerima upah, sektor lain | April - Desember 2026 | sama | resmi dibaca |

### Kesehatan (pekerja penerima upah)

- Pemberi kerja 4%, pekerja 1% (Perpres 64/2020 Pasal 30).
- Batas atas **Rp12.000.000**; batas bawah UMK, atau UMP bila tidak ada UMK (Pasal 32).
- Anggota keluarga tambahan 1% per orang, dibayar pekerja (sekunder).
- Sumber: [Perpres 64/2020](https://peraturan.go.id/files/ps64-2020.pdf). Resmi dibaca. Per 13-12-2026 belum ada rencana kenaikan 2027 ([CNBC](https://www.cnbcindonesia.com/lifestyle/20261213101136-33-793689/segini-iuran-bpjs-kesehatan-per-13-desember-2026-bakal-naik-di-2027), sekunder).

## 7. Impor XML Coretax

### Bagaimana struktur ini didapat

Halaman resmi [Template XML dan Converter](https://pajak.go.id/id/kenali-coretax/spt-tahunan/template-xml) dibaca dan memuat tautan berkas di bawah. Berkasnya sendiri berupa ZIP/Excel yang **tidak bisa dibuka dari sini**. Struktur diambil dari salinan contoh DJP di repositori GitHub publik, jadi statusnya **sekunder**:

| Berkas | Seberapa kuat |
|---|---|
| Faktur PK v1.4 | tiga repositori berbeda menyimpan berkas yang identik byte demi byte; urutan sama dengan modul resmi Odoo |
| BPPU | dua repositori, isi sama (beda spasi saja) |
| BPMP | contoh satu repositori, cocok dengan XSD di repositori lain |
| BPA1 | contoh satu repositori, cocok dengan XSD di repositori lain |
| BP21 | dua contoh berbeda, urutan elemen sama |

**Sebelum rilis:** unduh berkas asli dan bandingkan, lalu uji impor di akun Coretax.

| Jenis | Converter | Template XML |
|---|---|---|
| Faktur Keluaran | https://pajak.go.id/media/converterefakturcoretax-v1-6-9484abb8 | https://pajak.go.id/media/sample-faktur-pk-template-v-1-4-xml-9f784a6c |
| Retur Faktur Masukan | sama | https://pajak.go.id/media/sample-retur-faktur-pm-template-v-1-1-xml-3e14d403 |
| BPPU | https://pajak.go.id/media/bppu-excel-to-xml-v-3-51841003 | https://pajak.go.id/media/bppu-4a993562 |
| BP21 | https://pajak.go.id/media/bp21-excel-to-xml-v-4-7c6bca5f | https://pajak.go.id/media/bp21-685e38ad |
| BPMP | https://pajak.go.id/media/bpmp-excel-to-xml-v-3-0d913cdb | https://pajak.go.id/media/bpmp-043e3dc2 |
| BPA1 | https://pajak.go.id/media/bpa1-excel-to-xml-182c0d0f | https://pajak.go.id/media/bpa1-9e30156d |

Aturan umum: urutan elemen tetap; desimal pakai titik, paling banyak 2 angka; tanggal `YYYY-MM-DD`; jangan membulatkan manual (panduan DJP: [step by step XML](https://pajak.go.id/id/coretaxpedia/step-by-step-xml), resmi dibaca). Satu berkas paling banyak 1.000 faktur (sekunder).

### 7a. Faktur Keluaran (`TaxInvoiceBulk`)

Nilai di semua contoh berikut adalah nilai rekaan.

```xml
<?xml version="1.0" encoding="utf-8"?>
<TaxInvoiceBulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="TaxInvoice.xsd">
  <TIN>0000000000000001</TIN>
  <ListOfTaxInvoice>
    <TaxInvoice>
      <TaxInvoiceDate>2026-12-01</TaxInvoiceDate>
      <TaxInvoiceOpt>Normal</TaxInvoiceOpt>
      <TrxCode>04</TrxCode>
      <AddInfo/>
      <CustomDoc/>
      <CustomDocMonthYear/>
      <RefDesc>INV-0001</RefDesc>
      <FacilityStamp/>
      <SellerIDTKU>0000000000000001000000</SellerIDTKU>
      <BuyerTin>0000000000000002</BuyerTin>
      <BuyerDocument>TIN</BuyerDocument>
      <BuyerCountry>IDN</BuyerCountry>
      <BuyerDocumentNumber/>
      <BuyerName>PT Pembeli</BuyerName>
      <BuyerAdress>Alamat pembeli</BuyerAdress>
      <BuyerEmail/>
      <BuyerIDTKU>0000000000000002000000</BuyerIDTKU>
      <ListOfGoodService>
        <GoodService>
          <Opt>A</Opt>
          <Code>000000</Code>
          <Name>Nama barang</Name>
          <Unit>UM.0021</Unit>
          <Price>120000</Price>
          <Qty>10</Qty>
          <TotalDiscount>0</TotalDiscount>
          <TaxBase>1200000</TaxBase>
          <OtherTaxBase>1100000</OtherTaxBase>
          <VATRate>12</VATRate>
          <VAT>132000</VAT>
          <STLGRate>0</STLGRate>
          <STLG>0</STLG>
        </GoodService>
      </ListOfGoodService>
    </TaxInvoice>
  </ListOfTaxInvoice>
</TaxInvoiceBulk>
```

| Elemen | Isi |
|---|---|
| `TIN` | NPWP penjual 16 digit, sama dengan akun yang masuk |
| `TaxInvoiceOpt` | `Normal` |
| `TrxCode` | 01-10 |
| `AddInfo`, `FacilityStamp` | hanya kode 07 dan 08: `TD.005xx` dan `TD.011xx`, dua digit akhir berpasangan. Lainnya kosong |
| `CustomDoc`, `CustomDocMonthYear` | dokumen pendukung; masa `MMYYYY` |
| `SellerIDTKU`, `BuyerIDTKU` | NPWP + 6 digit = 22 digit. Pembeli bukan NPWP: `000000` |
| `BuyerTin` | 16 digit; `0000000000000000` bila bukan NPWP |
| `BuyerDocument` | `TIN`, `National ID`, `Passport`, `Other ID` |
| `BuyerCountry` | ISO 3 huruf. Contoh DJP menulis `IND` (India); untuk Indonesia pakai `IDN` |
| `BuyerAdress` | ejaan memang satu "d" |
| `Opt` | `A` barang, `B` jasa |
| `Code` | 6 digit; `000000` bila tidak tahu |
| `OtherTaxBase` | kode 04: `TaxBase x 11/12`; kode 01: sama dengan `TaxBase` |
| `STLGRate`, `STLG` | PPnBM; 0 bila tidak ada |

**Kode 07 yang umum** (sekunder: [Odoo](https://raw.githubusercontent.com/odoo/odoo/18.0/addons/l10n_id_efaktur_coretax/models/account_move.py), yang memuat daftar lengkap 07 sampai `TD.00531` dan 08 sampai `TD.00510`): `TD.00501` kawasan bebas; `TD.00502` tempat penimbunan berikat; `TD.00505` lainnya; `TD.00513` rumah DTP 2025; `TD.00524` PPN DTP; `TD.00531` rumah DTP 2026.

**Satuan (`Unit`)**: 01 Metrik Ton, 02 Wet Ton, 03 Kilogram, 04 Gram, 05 Karat, 06 Kiloliter, 07 Liter, 08 Barrel, 09 MMBTU, 10 Ampere, 11 Sentimeter Kubik, 12 Meter Persegi, 13 Meter, 14 Inches, 15 Sentimeter, 16 Yard, 17 Lusin, 18 Unit, 19 Set, 20 Lembar, 21 Piece, 22 Boks, 23 Tahun, 24 Bulan, 25 Minggu, 26 Hari, 27 Jam, 28 Menit, 29 Persen, 30 Kegiatan, 31 Laporan, 32 Bahan, 33 Lainnya, 34 Meter Kubik, 35 Sentimeter Persegi, 36 Drum, 37 Karton, 38 Kwh, 39 Roll. Tulis sebagai `UM.00nn`. Sekunder (Odoo; 34-39 juga di [Pajakku](https://pajakku.com/artikel/djp-perbarui-template-xml-faktur-pajak-keluaran)).

### 7b. Bukti potong unifikasi (`BpuBulk`)

```xml
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<BpuBulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <TIN>0000000000000001</TIN>
  <ListOfBpu>
    <Bpu>
      <TaxPeriodMonth>12</TaxPeriodMonth>
      <TaxPeriodYear>2026</TaxPeriodYear>
      <CounterpartTin>0000000000000002</CounterpartTin>
      <IDPlaceOfBusinessActivityOfIncomeRecipient>0000000000000002000000</IDPlaceOfBusinessActivityOfIncomeRecipient>
      <TaxCertificate>N/A</TaxCertificate>
      <TaxObjectCode>24-104-03</TaxObjectCode>
      <TaxBase>10000000</TaxBase>
      <Rate>2</Rate>
      <Document>CommercialInvoice</Document>
      <DocumentNumber>INV-0001</DocumentNumber>
      <DocumentDate>2026-12-01</DocumentDate>
      <IDPlaceOfBusinessActivity>0000000000000001000000</IDPlaceOfBusinessActivity>
      <GovTreasurerOpt>N/A</GovTreasurerOpt>
      <SP2DNumber xsi:nil="true"/>
      <WithholdingDate>2026-12-01</WithholdingDate>
    </Bpu>
  </ListOfBpu>
</BpuBulk>
```

- `TaxCertificate`: `N/A`, `TaxExAr22`, `TaxExAr23`, `TaxExIntDep`, `TaxExIntPhtb`, `DTP`, `PP23`, `ETC`. Penerima UMKM dengan surat keterangan: `PP23`, kode objek `28-423-01`, tarif 0,5.
- `Document`: `Announcement`, `CommercialInvoice`, `Contract`, `CurrentAccount`, `Decree`, `DeedOfEngagement`, `DeedOfGeneral`, `Other`, `OtherFacilityDoc`, `PaymentProof`, `StatementLetter`, `TaxInvoice`, `TaxRegulationDoc`, `TradeConfirmation`.
- `GovTreasurerOpt`: `N/A`, `Imprest`, `Direct` (dua terakhir hanya instansi pemerintah).
- `WithholdingDate` tidak boleh sebelum masa pajak.

**Kode objek yang sering dipakai** (sekunder, salinan lembar REF converter BPPU di [kode ini](https://raw.githubusercontent.com/agas007/bupot-panrb/HEAD/src/lib/bpu.ts), yang memuat daftar panjangnya):

| Kode | Objek | Tarif |
|---|---|---|
| 24-101-01 | Dividen | 15 |
| 24-102-01 | Bunga | 15 |
| 24-103-01 | Royalti | 15 |
| 24-100-01 | Hadiah, penghargaan, bonus | 15 |
| 24-100-02 | Sewa harta selain tanah/bangunan | 2 |
| 24-104-01 / 02 / 03 | Jasa teknik / manajemen / konsultan | 2 |
| 24-104-06 | Akuntansi, pembukuan, atestasi | 2 |
| 24-104-07 | Hukum | 2 |
| 24-104-10 | Desain | 2 |
| 24-104-24 / 25 / 26 | Software-hardware / website / internet | 2 |
| 24-104-30 | Perawatan kendaraan | 2 |
| 24-104-31 | Maklon | 2 |
| 24-104-34 | Media dan periklanan | 2 |
| 24-104-36 / 39 | Kebersihan / katering | 2 |
| 24-104-56 | Ekspedisi/angkutan (kecuali Pasal 15) | 2 |
| 28-403-02 | Sewa tanah/bangunan | 10 |
| 28-402-01 | Pengalihan hak tanah/bangunan | 2,5 |
| 28-409-22 / 23 / 24 | Pekerjaan konstruksi: SBU kecil / tanpa SBU / SBU lain | 1,75 / 4 / 2,65 |
| 28-409-25 / 26 | Konstruksi terintegrasi: dengan / tanpa SBU | 2,65 / 4 |
| 28-409-27 / 28 | Konsultansi konstruksi: dengan / tanpa SBU | 3,5 / 6 |
| 28-423-01 | UMKM PP 23/55 | 0,5 |
| 22-910-01 | PPh 22 bendaharawan | 1,5 |
| 22-900-01 | PPh 22 BUMN/badan tertentu | 1,5 |

Repositori lain memakai label berbeda untuk sebagian kode (misalnya 24-104-06 dan sewa tanah 28-402-01), jadi daftar ini **wajib dicocokkan** dengan lembar REF asli.

### 7c. PPh 21 pegawai tidak tetap dan bukan pegawai (`Bp21Bulk`)

```xml
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Bp21Bulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <TIN>0000000000000001</TIN>
  <ListOfBp21>
    <Bp21>
      <TaxPeriodMonth>12</TaxPeriodMonth>
      <TaxPeriodYear>2026</TaxPeriodYear>
      <CounterpartTin>0000000000000003</CounterpartTin>
      <IDPlaceOfBusinessActivityOfIncomeRecipient>0000000000000003000000</IDPlaceOfBusinessActivityOfIncomeRecipient>
      <StatusTaxExemption>TK/0</StatusTaxExemption>
      <TaxCertificate>N/A</TaxCertificate>
      <TaxObjectCode>21-100-07</TaxObjectCode>
      <Gross>10000000</Gross>
      <Deemed>50</Deemed>
      <Rate>5</Rate>
      <Document>PaymentProof</Document>
      <DocumentNumber>BKK-0001</DocumentNumber>
      <DocumentDate>2026-12-01</DocumentDate>
      <IDPlaceOfBusinessActivity>0000000000000001000000</IDPlaceOfBusinessActivity>
      <WithholdingDate>2026-12-01</WithholdingDate>
    </Bp21>
  </ListOfBp21>
</Bp21Bulk>
```

`PPh = Gross x Deemed% x Rate%`. `TaxCertificate` yang terlihat di contoh: `N/A`, `TaxExAr21`, `DTP`, `ETC`. Kode `21-100-07` = tenaga ahli, 50% (sekunder). Daftar lengkap kode objek 21 **belum terverifikasi**; ambil dari lembar REF converter BP21 v4.

### 7d. PPh 21 bulanan pegawai tetap (`MmPayrollBulk`)

```xml
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<MmPayrollBulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <TIN>0000000000000001</TIN>
  <ListOfMmPayroll>
    <MmPayroll>
      <TaxPeriodMonth>11</TaxPeriodMonth>
      <TaxPeriodYear>2026</TaxPeriodYear>
      <CounterpartOpt>Resident</CounterpartOpt>
      <CounterpartPassport xsi:nil="true"/>
      <CounterpartTin>0000000000000003</CounterpartTin>
      <StatusTaxExemption>TK/0</StatusTaxExemption>
      <Position>Staf</Position>
      <TaxCertificate>N/A</TaxCertificate>
      <TaxObjectCode>21-100-01</TaxObjectCode>
      <Gross>15000000</Gross>
      <Rate>6</Rate>
      <IDPlaceOfBusinessActivity>0000000000000001000000</IDPlaceOfBusinessActivity>
      <WithholdingDate>2026-11-30</WithholdingDate>
    </MmPayroll>
  </ListOfMmPayroll>
</MmPayrollBulk>
```

- `CounterpartOpt`: `Resident`, `Foreign`.
- `StatusTaxExemption`: `TK/0`-`TK/3`, `K/0`-`K/3`, `HB/0`-`HB/3`.
- `TaxCertificate`: `N/A`, `DTP`, `ETC`. Satu XSD menulis `ECT`; contoh DJP memakai `ETC`.
- `TaxObjectCode`: `21-100-01` pegawai tetap, `21-100-02` pensiunan berkala, `21-100-32` fasilitas daerah tertentu.
- Masa pajak terakhir tidak lewat berkas ini, tetapi lewat BPA1.

### 7e. Bukti potong tahunan (`A1Bulk`, BPA1)

Akar `A1Bulk` > `TIN`, `ListOfA1` > `A1`, lalu berurutan:

`WorkForSecondEmployer` (Yes/No), `TaxPeriodMonthStart`, `TaxPeriodMonthEnd`, `TaxPeriodYear`, `CounterpartOpt`, `CounterpartPassport` (nil), `CounterpartTin`, `TaxExemptOpt` (status PTKP), `StatusOfWithholding` (`FullYear`/`PartialYear`/`Annualized`), `CounterpartPosition`, `TaxObjectCode`, `NumberOfMonths`, `SalaryPensionJhtTht`, `GrossUpOpt` (Yes/No), `IncomeTaxBenefit`, `OtherBenefit`, `Honorarium`, `InsurancePaidByEmployer`, `Natura`, `TantiemBonusThr`, `PensionContributionJhtThtFee`, `Zakat`, `PrevWhTaxSlip` (nil), `TaxCertificate`, `Article21IncomeTax`, `IDPlaceOfBusinessActivity`, `WithholdingDate`.

Rekap gaji di aplikasi sebaiknya disimpan dengan pos yang sama.

## 8. Standar akuntansi keuangan

| Standar | Untuk siapa | Berlaku | Status |
|---|---|---|---|
| SAK Internasional | adopsi penuh IFRS | - | sekunder ([KPMG, Oktober 2026](https://assets.kpmg.com/content/dam/kpmgsites/id/pdf/2026/10/sak-indonesia-oct-2026.pdf)) |
| SAK Indonesia (PSAK/ISAK) | entitas dengan akuntabilitas publik dan yang memilihnya | berjalan | sekunder |
| SAK Entitas Privat (SAK EP) | entitas tanpa akuntabilitas publik; **menggantikan SAK ETAP** | 1 Januari 2025 | [resmi dibaca, IAI](https://web.iaiglobal.or.id/assets/files/file_berita/Materi%20Presentasi_Sosialisasi%20SAK%20Entitas%20Privat.pdf) |
| SAK EMKM | usaha mikro, kecil, menengah | 1 Januari 2018 | [draf eksposur dibaca](https://www.iaiglobal.or.id/v03/files/draft_ed_sak_emkm_kompilasi.pdf), bukan versi final |
| ISAK 335 | penyajian laporan entitas nonlaba, di atas SAK Indonesia, SAK EP, atau SAK EMKM | 1 Januari 2020 (sebagai ISAK 35) | [resmi dibaca, IAI](https://web.iaiglobal.or.id/assets/files/file_sak/1.%20Discussion%20Paper%20PIR%20ISAK%20335%20(2025,%20Maret%2017).pdf) |
| PSAK 118 | pemakai SAK Indonesia, menggantikan PSAK 201 | **1 Januari 2027**, boleh lebih awal | [resmi dibaca, IAI](https://web.iaiglobal.or.id/assets/files/file_sak/DSAK%20Terkini%20Volume%207%202025.pdf) |

### Laporan wajib

| Laporan | SAK EMKM | SAK EP | Nonlaba (ISAK 335) |
|---|---|---|---|
| Laporan posisi keuangan | ya | ya | ya |
| Laba rugi | ya | ya | - |
| Penghasilan komprehensif | - | ya, satu laporan atau dua terpisah | ya |
| Perubahan ekuitas | - | ya | **Perubahan aset neto** |
| Arus kas | - | ya | ya |
| Catatan atas laporan keuangan | ya | ya | ya |
| Pembanding tahun lalu | ya | ya | ya |

### Pos SAK EMKM (draf eksposur par. 4.2, 5.2, 6.2)

- **Posisi keuangan:** kas dan setara kas; piutang; persediaan; aset tetap; utang usaha; utang bank; ekuitas.
- **Laba rugi:** pendapatan; beban keuangan; beban pajak.
- **Catatan:** pernyataan bahwa laporan disusun sesuai SAK EMKM; ringkasan kebijakan akuntansi; rincian akun tertentu.
- Format dan urutan tidak ditentukan. Aset tetap pada biaya perolehan; garis lurus atau saldo menurun; **tanpa nilai residu dan tanpa penurunan nilai**; tanah tidak disusutkan.
- Susunan yang lazim di contoh ilustratif (belum terverifikasi): kas, giro, deposito, piutang usaha, persediaan, beban dibayar di muka, aset tetap, akumulasi penyusutan; utang usaha, utang bank; modal, saldo laba. Pendapatan usaha, pendapatan lain, beban usaha, beban lain, laba sebelum pajak, beban PPh, laba setelah pajak.

### Pos minimum SAK EP

Sumber: [draf eksposur SAK EP, IAI](https://web.iaiglobal.or.id/assets/files/file_berita/1%20DE%20SAK%20ENTITAS%20PRIVAT.pdf) par. 3.17, 4.2, 4.11, 5.4-5.5, 5.11, 6.3. Resmi dibaca, tetapi **draf**, bukan versi final.

**Laporan posisi keuangan (4.2):** kas dan setara kas; piutang usaha dan lainnya; aset keuangan lain; persediaan; aset tetap; properti investasi pada biaya perolehan; properti investasi pada nilai wajar; aset takberwujud; aset biologis pada biaya perolehan; aset biologis pada nilai wajar; investasi pada entitas asosiasi; investasi pada pengendalian bersama entitas; utang usaha dan lainnya; liabilitas keuangan; liabilitas dan aset pajak kini; liabilitas dan aset pajak tangguhan (selalu tidak lancar); provisi; kepentingan nonpengendali; ekuitas pemilik entitas induk.

**Rincian di laporan atau catatan (4.11):** klasifikasi aset tetap; piutang pihak berelasi, pihak lain, dan akrual belum ditagih; persediaan untuk dijual, dalam proses, dan bahan; utang pemasok, pihak berelasi, pendapatan tangguhan, dan akrual; provisi imbalan kerja; modal disetor, agio, saldo laba, dan pos penghasilan komprehensif lain.

**Penghasilan komprehensif (5.5):** pendapatan; biaya keuangan; bagian laba rugi asosiasi dan pengendalian bersama; beban pajak; operasi yang dihentikan; laba rugi; pos penghasilan komprehensif lain (yang tidak dan yang akan direklasifikasi); bagian penghasilan komprehensif lain asosiasi; total penghasilan komprehensif.

**Empat jenis penghasilan komprehensif lain (5.4):** selisih penjabaran kegiatan usaha luar negeri; keuntungan/kerugian aktuarial; perubahan nilai wajar lindung nilai tertentu; surplus revaluasi aset tetap.

**Beban (5.11):** menurut sifat atau fungsi. Bila menurut fungsi, beban pokok penjualan wajib terpisah.

**Perubahan ekuitas (6.3):** total penghasilan komprehensif; dampak penerapan retrospektif; rekonsiliasi tiap komponen (laba rugi, penghasilan komprehensif lain, setoran, dividen).

### Nonlaba

Aset neto dipisah: **tanpa pembatasan** dan **dengan pembatasan** dari pemberi sumber daya. Saat pembatasan berakhir, tampilkan "aset neto yang dibebaskan dari pembatasan". [Draf amendemen ISAK 335](https://web.iaiglobal.or.id/assets/files/file_berita/Draf%20Eksposur%20Amendemen%20ISAK%20335.pdf) (disahkan sebagai draf 8 April 2026) menyesuaikan dengan PSAK 118 dan diterapkan bersama PSAK 118; pengesahan finalnya **belum terverifikasi**.

### PSAK 118 untuk rancangan aplikasi

Laba rugi dibagi lima kategori: **operasi, investasi, pendanaan, pajak penghasilan, operasi yang dihentikan**. Subtotal wajib: laba operasi; laba sebelum pendanaan dan pajak penghasilan; laba rugi. Sumber: [draf eksposur PSAK 118](https://web.iaiglobal.or.id/assets/files/file_sak/exposure-draft/DRAF%20EKSPOSUR%20PSAK%20118.pdf) par. 47, 69-74 (draf). Beri tiap akun laba rugi atribut kategori ini sejak awal; SAK EP dan SAK EMKM tidak mewajibkannya.

## 9. Belum terverifikasi

1. Berkas asli template Coretax (binari); daftar kode objek PPh 21; daftar resmi kode objek BPPU.
2. Surat resmi BPJS Ketenagakerjaan untuk batas JP Rp11.086.300, dan batas upah JKP Rp5 juta.
3. PMK PPh 21 DTP 2027 dan PTKP 2027: cek ulang sebelum gaji Januari 2027.
4. Versi final SAK EP, SAK EMKM, dan PSAK 118 (berbayar); yang dibaca drafnya.
5. Tabel tarif PMK 51/2025 (PPh 22), SE-02/PJ/2015, lampiran D PER-11/PJ/2025, isi lengkap PER-12/PJ/2026.
6. Ambang PKP di PMK 81/2024 stdd PMK 1/2026: hanya dari DDTC.
7. Beberapa halaman pajak.go.id menolak dibuka (misalnya halaman PPh 23); dipakai sumber resmi lain atau ditandai sekunder.
