@props(['ikon' => 'file-text', 'judul'])
<div class="px-6 py-12 text-center">
    <x-ikon :n="$ikon" class="mx-auto h-9 w-9 text-tinta3" />
    <p class="mt-3 text-lg font-bold">{{ $judul }}</p>
    <div class="mx-auto mt-1 max-w-[52ch] text-tinta2">{{ $slot }}</div>
</div>
