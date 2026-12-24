@extends('layouts.app', ['judul' => 'Klaim biaya'])
@php use App\Akuntansi\Uang; use App\Http\Controllers\KlaimController as K; @endphp
@section('isi')
<x-kepala judul="Klaim biaya" sub="Uang pribadi yang Anda pakai untuk usaha, diganti setelah diperiksa." />
<form method="post" action="/klaim" enctype="multipart/form-data" class="lembar mb-4 grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">@csrf
    <x-isian nama="keterangan" label="Untuk apa" wajib lebar="sm:col-span-2 lg:col-span-1" />
    <x-isian nama="jumlah" label="Jumlah" tipe="uang" wajib />
    <x-isian nama="tanggal" label="Tanggal nota" tipe="date" :nilai="today()->toDateString()" wajib />
    <x-pilihan nama="akun_id" label="Jenis biaya" :dari="$akun" kosong="Pilih jenis" wajib />
    @if ($proyek->isNotEmpty())<x-pilihan nama="proyek_id" label="Proyek" :dari="$proyek" kosong="Tidak dipilih" />@endif
    <x-isian nama="nota" label="Foto atau PDF nota" tipe="file" accept="image/*,application/pdf" />
    <button class="tbl tbl-utama w-fit">Kirim klaim</button>
</form>
<div class="lembar">@if ($data->isEmpty())<x-kosong ikon="wallet" judul="Belum ada klaim">Klaim yang Anda kirim dan hasil pemeriksaannya akan tampil di sini.</x-kosong>
    @else<ul>@foreach ($data as $d)@php [$s, $w] = K::status($d); @endphp
        <li class="flex items-start justify-between gap-3 border-b border-garis2 px-4 py-3 last:border-0"><span class="min-w-0"><span class="block font-semibold">{{ $d->baris->first()?->deskripsi }}</span><span class="block text-sm text-tinta2">{{ $d->tanggal->translatedFormat('j M Y') }}, {{ $d->baris->first()?->akun?->nama }}</span>@if (isset($nota[$d->id]))<a href="/klaim/{{ $d->id }}/nota" class="tautan text-sm" target="_blank">Lihat nota</a>@endif @if ($d->alasan)<span class="block text-sm text-merah">{{ $d->alasan }}</span>@endif</span>
        <span class="flex-none text-right"><span class="angka block font-semibold">{{ Uang::rp($d->total) }}</span><span class="cap cap-{{ $w }}">{{ $s }}</span></span></li>@endforeach</ul>@endif
</div><x-halaman :data="$data" />
@endsection
