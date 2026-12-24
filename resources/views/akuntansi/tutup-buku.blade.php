@extends('layouts.app', ['judul' => 'Tutup buku'])
@php $boleh = \App\Akuntansi\Konteks::boleh('akuntansi.setujui'); $per = fn ($t) => $t->translatedFormat('j F Y'); @endphp
@section('isi')
<x-kepala judul="Tutup buku"><a href="/periksa" class="tbl"><x-ikon n="shield-check" />Periksa buku</a></x-kepala>
<div class="grid items-start gap-4 lg:grid-cols-2">
    <section class="lembar"><h2 class="lembar-kepala">Sebelum menutup {{ $bulan->translatedFormat('F Y') }}</h2>
        @foreach ($cek as [$l, $n, $u])<div class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-2.5 last:border-0"><span class="flex items-center gap-2"><x-ikon :n="$n ? 'circle-alert' : 'circle-check'" class="{{ $n ? 'text-kuning' : 'text-aksen' }}" />{{ $l }}</span>@if ($n)@if ($u)<a class="tautan" href="{{ $u }}">{{ $n }} perlu dicek</a>@else<span class="font-semibold text-kuning">{{ $n }}</span>@endif @else<span class="text-tinta2">Beres</span>@endif</div>@endforeach
    </section>
    @if ($boleh)<section class="lembar"><h2 class="lembar-kepala">Akhir bulan</h2><div class="space-y-5 p-4">
        <form method="post" action="/tutup-buku/susut" class="flex flex-wrap items-end gap-3">@csrf<x-isian nama="periode" label="Catat penyusutan dan amortisasi sampai" tipe="month" :nilai="$bulan->format('Y-m')" wajib /><button class="tbl">Catat</button></form>
        <form method="post" action="/tutup-buku/kurs" class="flex flex-wrap items-end gap-3">@csrf<x-isian nama="tanggal" label="Sesuaikan saldo mata uang asing per" tipe="date" :nilai="$bulan->toDateString()" wajib /><button class="tbl">Sesuaikan kurs</button></form>
        <form method="post" action="/tutup-buku/kunci" class="flex flex-wrap items-end gap-3">@csrf<x-isian nama="kunci_sampai" label="Kunci transaksi sampai" tipe="date" :nilai="$p->kunci_sampai?->toDateString()" petunjuk="Kosongkan untuk membuka kunci" /><button class="tbl tbl-utama">Simpan kunci</button></form>
    </div></section>
    <section class="lembar lg:col-span-2"><h2 class="lembar-kepala">Akhir tahun buku</h2><div class="p-4"><p class="max-w-[70ch] text-tinta2">Pendapatan dan beban dinolkan, labanya pindah ke laba ditahan, dan tahun itu dikunci. Bisa dibatalkan dari jurnal penutupnya.</p>
        <form method="post" action="/tutup-buku/tahun" class="mt-4 flex flex-wrap items-end gap-3" data-tanya="Tutup tahun buku ini?">@csrf<x-isian nama="akhir" label="Tutup tahun yang berakhir" tipe="date" :nilai="$akhirTahun->toDateString()" wajib /><button class="tbl tbl-utama">Tutup tahun buku</button></form>
        @if ($sudahTutup->isNotEmpty())<ul class="mt-4 space-y-1">@foreach ($sudahTutup as $j)<li><a class="tautan" href="/jurnal/{{ $j->id }}">{{ $j->nomor }}</a> menutup tahun yang berakhir {{ $per($j->tanggal) }}</li>@endforeach</ul>@endif
    </div></section>@endif
</div>
@endsection
