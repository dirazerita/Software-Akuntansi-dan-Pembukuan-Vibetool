@extends('layouts.tamu', ['judul' => 'Masuk'])
@section('isi')
<h1 class="text-2xl font-bold">Masuk</h1>
<form method="post" action="/masuk" class="mt-6 space-y-4">
    @csrf
    <x-isian nama="email" label="Email" tipe="email" wajib autocomplete="username" autofocus />
    <x-isian nama="password" label="Kata sandi" tipe="password" wajib autocomplete="current-password" />
    <div class="flex items-center justify-between gap-3"><label class="flex items-center gap-2"><input type="checkbox" name="ingat" value="1" class="centang">Tetap masuk di perangkat ini</label><a href="/lupa-sandi" class="tautan">Lupa sandi</a></div>
    <button class="tbl tbl-utama w-full">Masuk</button>
</form>
@if (\App\Http\Controllers\AuthController::bolehDaftar())<p class="mt-6 text-tinta2">Belum punya akun? <a href="/daftar" class="tautan">Daftar</a></p>@endif
@endsection
