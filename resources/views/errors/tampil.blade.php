@extends('layouts.dasar')
@section('badan')
<main class="grid min-h-dvh place-items-center p-6"><div class="max-w-lg text-center"><p class="angka text-5xl font-semibold text-tinta3">{{ $kode }}</p><h1 class="mt-3 text-2xl font-bold">{{ $judul }}</h1><p class="mt-2 text-tinta2">{{ $teks }}</p><a href="/" class="tbl tbl-utama mt-5">Ke beranda</a><x-merek class="mt-10 text-tinta3" /></div></main>
@endsection
