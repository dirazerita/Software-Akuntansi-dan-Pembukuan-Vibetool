@extends('layouts.tamu', ['judul' => 'Perusahaan baru'])
@php use App\Models\Perusahaan; $bulan = collect(range(1, 12))->mapWithKeys(fn ($b) => [$b => \Illuminate\Support\Carbon::create(2026, $b, 1)->translatedFormat('F')]); @endphp
@section('isi')
<h1 class="text-2xl font-bold">Buat buku perusahaan</h1>
<p class="mt-1 text-tinta2">Bagan akun disiapkan sesuai bidang usaha dan bisa diubah kapan saja.</p>
<x-pesan />
<form method="post" action="/perusahaan" class="mt-5 space-y-4">@csrf
    <x-isian nama="nama" label="Nama usaha" wajib autofocus />
    <div class="grid gap-4 sm:grid-cols-2"><x-pilihan nama="bentuk_usaha" label="Bentuk usaha" :dari="Perusahaan::BENTUK" wajib /><x-pilihan nama="bidang" label="Bidang" :dari="Perusahaan::BIDANG" wajib /><x-pilihan nama="bulan_awal" label="Tahun buku mulai" :dari="$bulan" nilai="1" wajib /><x-pilihan nama="metode_hpp" label="Harga pokok stok" :dari="['rata' => 'Rata-rata bergerak', 'fifo' => 'FIFO']" wajib /></div>
    <x-centang nama="pkp" label="Usaha ini Pengusaha Kena Pajak (PKP)" />
    @if ($punya->isNotEmpty())<x-pilihan nama="induk_id" label="Bagian dari grup" :dari="$punya->pluck('nama', 'id')" kosong="Berdiri sendiri" />@endif
    <button class="tbl tbl-utama w-full">Buat perusahaan</button>
</form>
<div class="mt-6 space-y-3 border-t border-garis pt-5">
    <form method="post" action="/perusahaan/contoh" class="flex items-center justify-between gap-3">@csrf<span><span class="block font-semibold">Lihat-lihat dulu</span><span class="text-sm text-tinta2">Perusahaan contoh berisi transaksi karangan.</span></span><button class="tbl">Buka contoh</button></form>
    <details><summary class="cursor-pointer font-semibold">Pulihkan dari cadangan</summary><form method="post" action="/cadangan/pulihkan" enctype="multipart/form-data" class="mt-3 flex gap-2">@csrf<input type="file" name="berkas" accept=".zip" required class="isian" aria-label="Berkas cadangan"><button class="tbl">Pulihkan</button></form></details>
    @foreach ($punya as $p)<form method="post" action="/perusahaan/{{ $p->id }}/buka">@csrf<button class="tautan">Buka {{ $p->nama }}</button></form>@endforeach
    <form method="post" action="/keluar">@csrf<button class="tautan text-tinta2!">Keluar</button></form>
</div>
@endsection
