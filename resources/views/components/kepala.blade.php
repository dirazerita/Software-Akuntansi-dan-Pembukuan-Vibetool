@props(['judul', 'kembali' => null, 'sub' => null])
<div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div class="min-w-0">
        @if ($kembali)<a href="{{ $kembali[0] }}" class="tanpa-cetak mb-1 inline-flex items-center gap-1 text-sm font-semibold text-tinta2 hover:text-aksen"><x-ikon n="chevron-left" class="h-4 w-4" />{{ $kembali[1] }}</a>@endif
        <h1 class="text-[1.55rem] leading-tight font-bold">{{ $judul }}</h1>
        @if ($sub)<p class="mt-0.5 max-w-[70ch] text-tinta2">{{ $sub }}</p>@endif
    </div>
    @if (! $slot->isEmpty())<div class="tanpa-cetak flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>
