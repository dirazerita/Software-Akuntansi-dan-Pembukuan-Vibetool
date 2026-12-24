@extends('layouts.app', ['judul' => 'Hitung ulang stok'])
@section('isi')
<x-kepala judul="Hitung ulang harga pokok" sub="Menghitung lagi harga pokok semua barang menurut urutan tanggal, lalu memperbaiki jurnalnya. Periode yang dikunci tidak disentuh." :kembali="['/periksa', 'Pemeriksaan buku']" />
<form method="post" action="/stok/hitung-ulang">@csrf<button class="tbl tbl-utama">Hitung ulang sekarang</button></form>
@endsection
