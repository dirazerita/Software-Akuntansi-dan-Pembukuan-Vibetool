@extends('layouts.app', ['judul' => 'Profil dan aturan'])
@php use App\Models\Perusahaan; use App\Akuntansi\Uang; $s = fn ($k, $b = null) => $u->setelan($k, $b); $bulan = collect(range(1, 12))->mapWithKeys(fn ($b) => [$b => \Illuminate\Support\Carbon::create(2026, $b, 1)->translatedFormat('F')]); @endphp
@section('isi')
<x-kepala judul="Profil dan aturan" :kembali="['/pengaturan', 'Pengaturan']" />
<form method="post" action="/pengaturan/perusahaan" enctype="multipart/form-data" class="max-w-5xl space-y-4">@csrf
    <section class="lembar"><h2 class="lembar-kepala">Profil</h2><div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-isian nama="nama" label="Nama perusahaan" :nilai="$u->nama" wajib lebar="sm:col-span-2" /><x-pilihan nama="bentuk_usaha" label="Bentuk usaha" :dari="Perusahaan::BENTUK" :nilai="$u->bentuk_usaha" wajib />
        <x-isian nama="alamat" label="Alamat" tipe="area" rows="2" :nilai="$u->alamat" lebar="sm:col-span-2" /><x-isian nama="kota" label="Kota" :nilai="$u->kota" />
        <x-isian nama="telepon" label="Telepon" :nilai="$u->telepon" /><x-isian nama="email" label="Email" tipe="email" :nilai="$u->email" /><x-isian nama="situs" label="Situs web" :nilai="$u->situs" />
        <div><x-isian nama="logo" label="Logo (PNG atau JPG, maks 2 MB)" tipe="file" accept="image/png,image/jpeg" />@if ($u->logo)<div class="mt-2 flex items-center gap-3"><img src="/gambar/logo" alt="Logo sekarang" class="h-12 max-w-40 rounded bg-white object-contain p-1"><x-centang nama="hapus_logo" label="Hapus" /></div>@endif</div>
        <x-pilihan nama="induk_id" label="Bagian dari grup" :dari="$grup" :nilai="$u->induk_id" kosong="Berdiri sendiri" petunjuk="Untuk laporan konsolidasi" />
    </div></section>
    <section class="lembar"><h2 class="lembar-kepala">Pajak dan pembukuan</h2><div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-isian nama="npwp" label="NPWP" :nilai="$u->npwp" petunjuk="16 digit tanpa titik" /><x-isian nama="nitku" label="NITKU" :nilai="$u->nitku" petunjuk="22 digit" /><x-isian nama="tanggal_terdaftar" label="Terdaftar pajak sejak" tipe="date" :nilai="$u->tanggal_terdaftar?->toDateString()" petunjuk="Menentukan masa tarif 0,5%" />
        <x-pilihan nama="standar" label="Standar laporan" :dari="Perusahaan::STANDAR" :nilai="$u->standar" wajib /><x-pilihan nama="bulan_awal" label="Tahun buku mulai" :dari="$bulan" :nilai="$u->bulan_awal" wajib /><x-pilihan nama="metode_hpp" label="Harga pokok stok" :dari="['rata' => 'Rata-rata bergerak', 'fifo' => 'Masuk pertama keluar pertama (FIFO)']" :nilai="$u->metode_hpp" wajib />
        <x-centang nama="pkp" label="Pengusaha Kena Pajak (memungut PPN)" :nilai="$u->pkp" /><x-centang nama="harga_termasuk_pajak" label="Harga jual sudah termasuk PPN" :nilai="$s('harga_termasuk_pajak')" /><x-centang nama="tarif_umum" label="Memilih tarif umum, bukan 0,5% UMKM" :nilai="$s('pajak.tarif_umum')" />
        <x-isian nama="calk" label="Tambahan catatan atas laporan keuangan" tipe="area" :nilai="$s('calk')" lebar="sm:col-span-2 lg:col-span-3" />
    </div></section>
    <section class="lembar"><h2 class="lembar-kepala">Faktur</h2><div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-pilihan nama="gaya" label="Bentuk cetakan" :dari="['ledger' => 'Buku besar, bergaris', 'ringkas' => 'Ringkas, hemat kertas', 'klasik' => 'Klasik, kepala berwarna']" :nilai="$s('faktur.gaya', 'ledger')" wajib /><x-isian nama="warna" label="Warna aksen" tipe="color" :nilai="$s('faktur.warna', '#0c6b52')" class="isian h-10 w-20 p-1" /><x-pilihan nama="pembulatan_ke" label="Bulatkan total kasir ke" :dari="[0 => 'Tidak dibulatkan', 100 => 'Rp100', 500 => 'Rp500', 1000 => 'Rp1.000']" :nilai="$s('pembulatan_ke', 0)" wajib />
        <x-isian nama="syarat" label="Syarat dan ketentuan bawaan" tipe="area" :nilai="$s('faktur.syarat')" lebar="sm:col-span-2" /><x-isian nama="catatan_kaki" label="Kalimat di bawah faktur dan struk" :nilai="$s('faktur.catatan_kaki')" />
        <div><x-isian nama="qris" label="Gambar QRIS statis" tipe="file" accept="image/png,image/jpeg" petunjuk="Tampil di faktur. Pembayarannya dicatat sendiri." />@if ($s('faktur.qris'))<div class="mt-2 flex items-center gap-3"><img src="/gambar/qris" alt="QRIS sekarang" class="h-20 rounded bg-white p-1"><x-centang nama="hapus_qris" label="Hapus" /></div>@endif</div>
    </div></section>
    <section class="lembar"><h2 class="lembar-kepala">Pesan dan pengingat</h2><div class="grid gap-4 p-4 sm:grid-cols-2">
        <x-isian nama="pesan_kirim" label="Pesan saat mengirim faktur" tipe="area" rows="4" :nilai="$s('pesan.kirim')" petunjuk="Boleh memakai {nama} {jenis} {nomor} {total} {tempo} {tautan} {usaha}" /><x-isian nama="pesan_pengingat" label="Pesan pengingat tagihan" tipe="area" rows="4" :nilai="$s('pesan.pengingat')" petunjuk="Boleh memakai {nama} {nomor} {sisa} {tempo} {tautan} {usaha}" />
        <x-centang nama="pengingat_aktif" label="Kirim pengingat otomatis" :nilai="$s('pengingat.aktif')" /><x-isian nama="pengingat_hari" label="Dikirim pada hari ke" :nilai="implode(', ', (array) $s('pengingat.hari', [-3, 0, 7]))" petunjuk="Dihitung dari jatuh tempo. -3 berarti tiga hari sebelumnya." />
    </div></section>
    <section class="lembar"><h2 class="lembar-kepala">Aturan transaksi dan gaji</h2><div class="grid gap-x-6 gap-y-3 p-4 sm:grid-cols-2">
        <x-centang nama="stok_minus" label="Boleh menjual walau stok kurang" :nilai="$s('stok_minus')" /><x-centang nama="blokir_menunggak" label="Tahan faktur untuk pelanggan yang menunggak atau lewat batas kredit" :nilai="$s('blokir_menunggak')" />
        <x-centang nama="boleh_kirim_lebih" label="Boleh mengirim melebihi pesanan" :nilai="$s('boleh_kirim_lebih')" /><x-centang nama="mode_sederhana" label="Menu sederhana untuk usaha kecil" :nilai="$s('mode_sederhana')" />
        <x-centang nama="potong_alpa" label="Potong gaji bila tidak hadir tanpa kabar" :nilai="$s('gaji.potong_alpa', true)" /><x-isian nama="hari_kerja" label="Hari kerja sebulan" tipe="number" :nilai="$s('gaji.hari_kerja', 22)" />
        <x-pilihan nama="komisi_dasar" label="Komisi dihitung dari" :dari="['penjualan' => 'Nilai penjualan', 'laba' => 'Laba kotor']" :nilai="$s('komisi_dasar', 'penjualan')" wajib />
    </div></section>
    <button class="tbl tbl-utama">Simpan pengaturan</button>
</form>
@endsection
