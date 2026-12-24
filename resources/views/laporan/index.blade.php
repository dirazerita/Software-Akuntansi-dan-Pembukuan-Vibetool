@extends('layouts.app', ['judul' => 'Laporan'])
@section('isi')
<x-kepala judul="Laporan" sub="Setiap laporan bisa diunduh ke Excel, CSV, atau PDF." />
<div x-data="{ q: '' }">
    <input x-model="q" class="isian mb-4 max-w-md" placeholder="Cari laporan" aria-label="Cari laporan">
    @if ($tersimpan->isNotEmpty())<section class="lembar mb-4" x-show="!q"><h2 class="lembar-kepala">Tersimpan</h2>@foreach ($tersimpan as $t)<div class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-2.5 last:border-0"><a class="font-medium hover:text-aksen hover:underline" href="/laporan/{{ $t->laporan }}?{{ http_build_query(($t->saringan ?? []) + ['tersimpan' => $t->id]) }}">{{ $t->nama }}</a><span class="flex items-center gap-3 text-sm text-tinta2">{{ $t->jadwal ? 'Dikirim '.$t->jadwal.' ke '.$t->penerima : '' }}@if (\App\Akuntansi\Konteks::boleh('laporan.buat'))<form method="post" action="/laporan/tersimpan/{{ $t->id }}" data-tanya="Hapus laporan tersimpan ini?">@csrf @method('delete')<button class="tbl tbl-kecil tbl-ikon" aria-label="Hapus {{ $t->nama }}"><x-ikon n="trash-2" /></button></form>@endif</span></div>@endforeach</section>@endif
    <div class="gap-4 lg:columns-2 2xl:columns-3">
        @foreach ($daftar as $g => $isi)
            <section class="lembar mb-4 break-inside-avoid" x-show="!q || $el.textContent.toLowerCase().includes(q.toLowerCase())"><h2 class="lembar-kepala">{{ $g }}</h2>
                @foreach ($isi as $k => $x)<a href="/laporan/{{ $k }}" class="block border-b border-garis2 px-4 py-2.5 last:border-0 hover:bg-lembar2" x-show="!q || $el.textContent.toLowerCase().includes(q.toLowerCase())"><span class="font-semibold">{{ $x[0] }}</span><span class="block text-sm text-tinta2">{{ $x[1] }}</span></a>@endforeach
            </section>
        @endforeach
    </div>
</div>
@endsection
