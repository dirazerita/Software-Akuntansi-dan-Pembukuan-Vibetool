@extends('layouts.dasar', ['judul' => 'Tagihan '.$k->nama])
@php use App\Akuntansi\Uang; use App\Models\Dokumen; @endphp
@section('badan')
<main class="mx-auto max-w-3xl px-4 py-6 sm:py-10">
    <p class="text-tinta2">{{ $u->nama }}</p><h1 class="text-2xl font-bold">Tagihan {{ $k->nama }}</h1>
    <section class="lembar my-4 p-5"><p class="text-tinta2">Belum dibayar</p><p class="angka text-3xl font-bold">{{ Uang::rp(max(0, $piutang)) }}</p></section>
    <div class="lembar">@forelse ($data as $d)<a href="/f/{{ $d->token }}" class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-3 last:border-0 hover:bg-lembar2"><span><span class="font-semibold">{{ $d->nomor }}</span> <span class="cap cap-{{ $d->warnaStatus() }}">{{ $d->labelStatus() }}</span><span class="block text-sm text-tinta2">{{ $d->info('label') }}, {{ $d->tanggal->translatedFormat('j F Y') }}{{ $d->jenis === 'faktur_jual' && $d->jatuh_tempo && in_array($d->status, Dokumen::TERBUKA) ? ', jatuh tempo '.$d->jatuh_tempo->translatedFormat('j F Y') : '' }}</span></span><span class="angka font-semibold whitespace-nowrap">{{ Uang::rp($d->total, $d->mata_uang) }}</span></a>@empty<p class="p-6 text-center text-tinta2">Belum ada tagihan.</p>@endforelse</div>
    <x-merek class="mt-6 text-center text-tinta2" />
</main>
@endsection
