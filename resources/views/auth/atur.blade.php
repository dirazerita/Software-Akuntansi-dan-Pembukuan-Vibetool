@extends('layouts.tamu', ['judul' => 'Sandi baru'])
@section('isi')
<h1 class="text-2xl font-bold">Buat sandi baru</h1>
<form method="post" action="/atur-sandi" class="mt-6 space-y-4">
    @csrf<input type="hidden" name="token" value="{{ $token }}">
    <x-isian nama="email" label="Email" tipe="email" :nilai="$email" wajib autocomplete="username" />
    <x-isian nama="password" label="Kata sandi baru" tipe="password" wajib autocomplete="new-password" petunjuk="Paling sedikit 8 huruf atau angka" />
    <x-isian nama="password_confirmation" label="Ulangi kata sandi" tipe="password" wajib autocomplete="new-password" />
    <button class="tbl tbl-utama w-full">Simpan sandi</button>
</form>
@endsection
