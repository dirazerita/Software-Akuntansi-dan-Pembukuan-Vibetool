@extends('layouts.tamu', ['judul' => 'Daftar'])
@section('isi')
<h1 class="text-2xl font-bold">{{ $pertama ? 'Buat akun pertama' : 'Daftar' }}</h1>
@if ($pertama)<p class="mt-1 text-tinta2">Akun ini akan menjadi pemilik di pemasangan ini.</p>@endif
<form method="post" action="/daftar" class="mt-6 space-y-4">
    @csrf
    <x-isian nama="name" label="Nama" wajib autocomplete="name" autofocus />
    <x-isian nama="email" label="Email" tipe="email" wajib autocomplete="username" />
    <x-isian nama="password" label="Kata sandi" tipe="password" wajib autocomplete="new-password" petunjuk="Paling sedikit 8 huruf atau angka" />
    <x-isian nama="password_confirmation" label="Ulangi kata sandi" tipe="password" wajib autocomplete="new-password" />
    <button class="tbl tbl-utama w-full">Buat akun</button>
</form>
@unless ($pertama)<p class="mt-6 text-tinta2">Sudah punya akun? <a href="/masuk" class="tautan">Masuk</a></p>@endunless
@endsection
