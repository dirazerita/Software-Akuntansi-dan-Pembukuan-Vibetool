# Catatan pengembangan

Laravel 13, Blade, Alpine.js, Tailwind 4. Bahasa tampilan, nama kelas, tabel, dan kolom: Indonesia.

## Letak

- `app/Akuntansi`: mesin pembukuan. Semua pencatatan lewat sini, jangan menulis tabel `jurnal` atau `stok_mutasi` langsung dari pengendali.
  - `MesinDokumen` faktur dan dokumen lain, `MesinPembayaran`, `MesinJurnal`, `MesinStok` dan `KeadaanStok` harga pokok, `MesinGerak` opname dan produksi, `MesinGaji`, `MesinAset`, `MesinKas`, `MesinMutasi` bank.
  - `Konteks` perusahaan yang dibuka, `Peta` akun bawaan, `Uang` hitungan bulat, `Tarif` tarif bertanggal.
- `app/Laporan`: semua laporan, didaftarkan di `Laporan::daftar`.
- `app/Support`: ekspor, impor, cetak, cadangan, Coretax, gerbang bayar, asisten, pemeriksa.
- `desktop`: jendela Electron yang menjalankan PHP di komputer pengguna.
- `docs/riset`: riset pesaing dan pajak. `python3 docs/riset/susun-matriks.py` menyusun ulang `docs/perbandingan-fitur.md` setelah `status-fitur.json` diubah.

## Aturan

- Uang disimpan bulat dalam sen. Jumlah barang, persen, dan kurs bulat dikali 10.000. Jangan pakai pecahan.
- Setiap transaksi basis data yang mencatat pembukuan dimulai dengan `Konteks::kunci()`, supaya dua orang yang menyimpan bersamaan tidak memakai stok atau sisa tagihan yang sama.
- Model usaha mewarisi `App\Models\Dasar`, yang membatasi data per perusahaan dan mencatat jejak. Kueri `DB::table` harus dibatasi sendiri.
- Kesalahan yang boleh dibaca pengguna: lempar `GalatAkuntansi`.
- Tarif pajak baru: tambahkan dengan tanggal mulai di `Tarif`, tulis sumbernya di `docs/riset/pajak-dan-sak.md`.
- Merek harus persis: `Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id`, lewat komponen `x-merek`.
- Integrasi yang belum punya kunci tampil sebagai belum aktif, bukan pura-pura berhasil.
- Setelah mengubah `resources/css` atau `resources/js`, jalankan `npm run build` dan ikutkan `public/build`.

## Uji

`php artisan test`. `TransaksiTest` dan `ModulTest` memeriksa hitungan, `HttpTest` alur web dan API, `HalamanTest` membuka semua tautan dan mengirim semua formulir. `App\Support\Pemeriksa` mencocokkan buku besar dengan piutang, utang, stok, dan kas; pakai di uji baru.

GitHub Actions menjalankan uji di SQLite dan MySQL, membangun aplikasi Windows, lalu memasang dan mencobanya.
