@extends('layouts.app', ['judul' => 'Cari'])
@section('isi')
<x-kepala judul="Cari" />
<form class="mb-4 flex max-w-xl gap-2"><input name="q" value="{{ $q }}" class="isian" placeholder="Nomor faktur, nama kontak, produk, atau keterangan jurnal" aria-label="Kata yang dicari" autofocus><button class="tbl tbl-utama">Cari</button></form>
@forelse ($hasil as $grup => $isi)
    <section class="lembar mb-4"><h2 class="lembar-kepala">{{ $grup }}</h2>@foreach ($isi as [$url, $judul, $ket])<a href="{{ $url }}" class="block border-b border-garis2 px-4 py-2 last:border-0 hover:bg-lembar2"><span class="font-medium">{{ $judul }}</span><span class="block text-sm text-tinta2">{{ $ket }}</span></a>@endforeach</section>
@empty @if (mb_strlen($q) > 1)<div class="lembar"><x-kosong ikon="search" judul="Tidak ditemukan">Tidak ada data yang memuat "{{ $q }}".</x-kosong></div>@endif @endforelse
@endsection
