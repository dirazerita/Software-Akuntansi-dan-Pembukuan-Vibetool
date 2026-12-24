@extends('layouts.app', ['judul' => 'Tambah aset'])
@php use App\Akuntansi\MesinAset; @endphp
@section('isi')
<x-kepala judul="Tambah aset" :kembali="['/aset', 'Aset tetap']" />
<form method="post" action="/aset" class="max-w-5xl space-y-4" x-data="{ metode: '{{ old('metode', 'garis_lurus') }}' }">@csrf
    <div class="lembar grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-isian nama="nama" label="Nama aset" wajib lebar="sm:col-span-2" /><x-isian nama="kode" label="Kode" petunjuk="Kosongkan agar dibuat otomatis" />
        <x-isian nama="tanggal_beli" label="Tanggal beli" tipe="date" :nilai="today()->toDateString()" wajib /><x-isian nama="harga" label="Harga perolehan" tipe="uang" wajib /><x-cari nama="akun_lawan_id" label="Dibayar dari" :daftar="$akunLawan" petunjuk="Kosongkan bila sudah masuk saldo awal atau faktur" contoh="Kas, bank, atau utang" />
        <x-cari nama="akun_aset_id" label="Akun aset" :daftar="$akunAset" wajib /><x-isian nama="akumulasi_awal" label="Penyusutan yang sudah lewat" tipe="uang" petunjuk="Untuk aset lama" />
    </div>
    <div class="lembar"><h2 class="lembar-kepala">Penyusutan</h2><div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-pilihan nama="metode" label="Metode" :dari="MesinAset::METODE" nilai="garis_lurus" wajib x-model="metode" /><x-isian nama="umur_bulan" label="Umur (bulan)" tipe="number" nilai="48" min="1" wajib /><x-isian nama="residu" label="Nilai sisa" tipe="uang" />
        <x-isian nama="mulai_susut" label="Mulai disusutkan" tipe="date" petunjuk="Kosongkan untuk bulan pembelian" /><div x-show="metode === 'unit_produksi'"><x-isian nama="unit_total" label="Perkiraan total unit" tipe="number" /></div>
        <x-pilihan nama="akun_akumulasi_id" label="Akun akumulasi" :dari="$akunAkumulasi" kosong="Otomatis" /><x-pilihan nama="akun_beban_id" label="Akun beban" :dari="$akunBeban" :nilai="$bebanSusut" />
        <x-pilihan nama="kelompok_fiskal" label="Kelompok pajak" :dari="MesinAset::KELOMPOK" petunjuk="Untuk rekonsiliasi fiskal" /><x-pilihan nama="metode_fiskal" label="Metode menurut pajak" :dari="['garis_lurus' => 'Garis lurus', 'saldo_menurun' => 'Saldo menurun']" wajib />
    </div></div>
    <details class="lembar"><summary class="cursor-pointer px-4 py-3 font-semibold">Letak, penanggung jawab, dan garansi</summary><div class="grid gap-4 border-t border-garis2 p-4 sm:grid-cols-2 lg:grid-cols-3"><x-isian nama="kategori" label="Kategori" /><x-isian nama="lokasi" label="Lokasi" /><x-isian nama="penanggung_jawab" label="Penanggung jawab" /><x-pilihan nama="departemen_id" label="Departemen" :dari="$dimensi['departemen']" /><x-isian nama="nomor_seri" label="Nomor seri" /><x-isian nama="garansi_sampai" label="Garansi sampai" tipe="date" /><x-isian nama="asuransi_sampai" label="Asuransi sampai" tipe="date" /><x-isian nama="catatan" label="Catatan" tipe="area" lebar="sm:col-span-2" /></div></details>
    <button class="tbl tbl-utama">Simpan aset</button>
</form>
@endsection
