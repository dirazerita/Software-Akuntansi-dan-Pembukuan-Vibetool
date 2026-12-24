@extends('layouts.app', ['judul' => 'Tarif PTKP dan BPJS'])
@php $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.'); $label = \App\Http\Controllers\PengaturanController::TARIF; @endphp
@section('isi')
<x-kepala judul="Tarif PTKP dan BPJS" sub="Ubah bila pemerintah menerbitkan angka baru. Gaji bulan sebelumnya tidak ikut berubah." :kembali="['/pengaturan', 'Pengaturan']" />
<div class="grid max-w-5xl items-start gap-4 lg:grid-cols-2">
    <section class="lembar">@foreach ($label as $k => $l)<div class="border-b border-garis2 px-4 py-3 last:border-0"><div class="flex justify-between gap-3"><span class="font-medium">{{ $l }}</span><span class="angka">{{ $rp($bawaan[$k]) }}</span></div>@foreach ($ganti[$k] ?? [] as $i => $x)<div class="mt-1 flex items-center justify-between text-sm"><span>Mulai {{ \Illuminate\Support\Carbon::parse($x['mulai'])->translatedFormat('j F Y') }}: <strong class="angka">{{ $rp($x['nilai']) }}</strong></span><form method="post" action="/pengaturan/tarif">@csrf<button class="tbl tbl-kecil" name="hapus" value="{{ $k }}:{{ $i }}">Hapus</button></form></div>@endforeach</div>@endforeach</section>
    <form method="post" action="/pengaturan/tarif" class="lembar">@csrf<h2 class="lembar-kepala">Angka baru</h2><div class="space-y-4 p-4"><x-pilihan nama="kunci" label="Tarif" :dari="$label" wajib /><x-isian nama="mulai" label="Berlaku mulai" tipe="date" wajib /><x-isian nama="nilai" label="Nilai" tipe="uang" wajib /><button class="tbl tbl-utama">Simpan angka baru</button></div></form>
</div>
@endsection
