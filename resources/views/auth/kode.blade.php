@extends('layouts.tamu', ['judul' => 'Verifikasi dua langkah'])
@section('isi')
<h1 class="text-2xl font-bold">Masukkan kode</h1>
<p class="mt-1 text-tinta2">Buka aplikasi autentikator di ponsel Anda, lalu ketik 6 angka yang tampil.</p>
<form method="post" action="/masuk/kode" class="mt-6 space-y-4">
    @csrf
    <x-isian nama="kode" label="Kode 6 angka" wajib inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus class="isian text-center text-xl tracking-[.3em] angka" />
    <button class="tbl tbl-utama w-full">Lanjut</button>
</form>
<p class="mt-6"><a href="/masuk" class="tautan">Kembali ke halaman masuk</a></p>
@endsection
