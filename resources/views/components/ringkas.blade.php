{{-- Baris angka ringkas di atas daftar. isi: [[label, sen atau teks, url|null, warna|null], ...] --}}
@props(['isi'])
<dl class="lembar mb-4 grid divide-garis2 max-sm:divide-y sm:auto-cols-fr sm:grid-flow-col sm:divide-x">
    @foreach ($isi as $x)
        <div class="px-4 py-3">
            <dt class="text-sm text-tinta2">{{ $x[0] }}</dt>
            <dd class="mt-0.5 text-xl font-semibold {{ $x[3] ?? '' }}">
                @if ($x[2] ?? null)<a href="{{ $x[2] }}" class="hover:text-aksen hover:underline">@endif
                <span class="angka">{{ is_int($x[1]) ? \App\Akuntansi\Uang::rp($x[1]) : $x[1] }}</span>
                @if ($x[2] ?? null)</a>@endif
            </dd>
        </div>
    @endforeach
</dl>
