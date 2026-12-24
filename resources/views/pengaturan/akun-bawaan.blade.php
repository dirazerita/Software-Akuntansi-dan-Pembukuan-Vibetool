@extends('layouts.app', ['judul' => 'Akun bawaan'])
@section('isi')
<x-kepala judul="Akun bawaan" sub="Jurnal otomatis memakai akun ini. Transaksi lama tidak ikut berubah." :kembali="['/pengaturan', 'Pengaturan']" />
<form method="post" action="/pengaturan/akun-bawaan" class="max-w-4xl">@csrf<div class="lembar grid gap-4 p-4 sm:grid-cols-2">@foreach (\App\Http\Controllers\PengaturanController::AKUN_BAWAAN as $k => $l)<x-cari :nama="$k" :label="$l" :daftar="$akun" :nilai="$pakai[$k] ?? ''" />@endforeach</div><button class="tbl tbl-utama mt-4">Simpan akun bawaan</button></form>
@endsection
