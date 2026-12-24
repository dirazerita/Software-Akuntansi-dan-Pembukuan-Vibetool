@extends('layouts.app', ['judul' => 'Pemberitahuan'])
@section('isi')
<x-kepala judul="Pemberitahuan" />
<div class="lembar">
    @forelse ($data as $p)
        <a href="{{ $p->tautan ?: '#' }}" class="flex items-start gap-3 border-b border-garis2 px-4 py-3 last:border-0 hover:bg-lembar2">
            <x-ikon :n="$p->jenis === 'galat' ? 'circle-alert' : 'bell'" class="mt-0.5 h-5 w-5 flex-none {{ $p->jenis === 'galat' ? 'text-merah' : 'text-tinta3' }}" />
            <span class="min-w-0 flex-1"><span class="block {{ $p->dibaca_pada ? '' : 'font-bold' }}">{{ $p->judul }}</span>@if ($p->isi)<span class="block text-tinta2">{{ $p->isi }}</span>@endif</span>
            <span class="flex-none text-sm text-tinta3">{{ $p->created_at->diffForHumans() }}</span>
        </a>
    @empty<x-kosong ikon="bell" judul="Belum ada kabar">Faktur jatuh tempo, stok menipis, dan pembayaran masuk akan tampil di sini.</x-kosong>@endforelse
</div>
<x-halaman :data="$data" />
@endsection
