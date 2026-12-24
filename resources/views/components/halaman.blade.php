@props(['data'])
@if ($data->hasPages())
    <nav class="mt-3 flex items-center justify-between gap-3 tanpa-cetak" aria-label="Halaman">
        <p class="text-sm text-tinta2">{{ $data->firstItem() }}-{{ $data->lastItem() }} dari {{ number_format($data->total(), 0, ',', '.') }}</p>
        <div class="flex gap-2">
            @if ($data->previousPageUrl())<a class="tbl tbl-kecil" href="{{ $data->previousPageUrl() }}"><x-ikon n="chevron-left" />Sebelumnya</a>@endif
            @if ($data->nextPageUrl())<a class="tbl tbl-kecil" href="{{ $data->nextPageUrl() }}">Berikutnya<x-ikon n="chevron-right" /></a>@endif
        </div>
    </nav>
@endif
