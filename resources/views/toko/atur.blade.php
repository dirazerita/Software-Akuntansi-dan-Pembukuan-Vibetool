@extends('layouts.app', ['judul' => 'Pengaturan '.$nama])
@section('isi')
<x-kepala :judul="'Pengaturan '.$nama" :kembali="['/toko', 'Pesanan toko daring']" />
<form method="post" action="/toko/atur/{{ $kanal }}" class="lembar max-w-3xl">@csrf<div class="space-y-4 p-4">
    <x-centang nama="otomatis" label="Langsung jadikan faktur" :nilai="$a['otomatis']" petunjuk="Tanpa centang, pesanan menunggu tombol Catat yang siap." />
    <div class="grid gap-4 sm:grid-cols-2">
        <x-pilihan nama="sejak" label="Dicatat sejak pesanan" :dari="['siap' => 'Dibayar dan perlu dikirim', 'dikirim' => 'Dikirim', 'selesai' => 'Selesai']" :nilai="$a['sejak']" wajib />
        <x-pilihan nama="akun_id" label="Uang yang cair masuk ke" :dari="['baru' => 'Buat akun Saldo '.$nama] + $kas->all()" :nilai="$a['akun_id']" kosong="Belum dipilih" petunjuk="Pakai akun saldo bila uangnya ditahan di marketplace dulu, lalu catat transfer ke bank saat Anda menariknya." />
        <x-pilihan nama="biaya_id" label="Komisi dan biaya dicatat ke" :dari="$biaya" :nilai="$a['biaya_id']" kosong="Komisi dan biaya marketplace" />
        <x-pilihan nama="gudang_id" label="Barang keluar dari gudang" :dari="$gudang" :nilai="$a['gudang_id']" kosong="Gudang utama" />
        <x-pilihan nama="pajak_id" label="PPN" :dari="$pajak" :nilai="$a['pajak_id']" kosong="Tanpa PPN" petunjuk="Harga di marketplace dianggap sudah termasuk pajak ini." />
    </div>
    <x-centang nama="lunas" label="Anggap uangnya langsung diterima penuh" :nilai="$a['lunas']" petunjuk="Untuk toko sendiri seperti WooCommerce, yang tidak memotong komisi. Jangan dipakai untuk marketplace." />
    <div class="flex justify-end border-t border-garis2 pt-4"><button class="tbl tbl-utama">Simpan</button></div>
</div></form>
@endsection
