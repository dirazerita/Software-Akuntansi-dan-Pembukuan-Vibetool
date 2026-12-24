{{-- g: ['jenis' => batang|garis|mendatar, 'label' => [...], 'seri' => [nama => [sen, ...]]] --}}
@props(['g', 'judul' => 'Grafik'])
@php
    $ringkas = function (float $sen) {
        $r = $sen / 100; $a = abs($r); $t = $r < 0 ? '-' : '';
        foreach (\App\Support\Bahasa::kini() === 'en' ? [[1e12, ' T'], [1e9, ' B'], [1e6, ' M'], [1e3, ' K']] : [[1e12, ' T'], [1e9, ' M'], [1e6, ' jt'], [1e3, ' rb']] as [$b, $s]) { if ($a >= $b) return $t.rtrim(rtrim(number_format($a / $b, 1, ',', '.'), '0'), ',').$s; }
        return $t.number_format($a, 0, ',', '.');
    };
    $semua = array_merge(...array_values(array_map('array_values', $g['seri'])));
    $maks = max(0, ...($semua ?: [0])); $min = min(0, ...($semua ?: [0]));
    $rentang = ($maks - $min) ?: 1;
    $kasar = $rentang / 4; $p = 10 ** floor(log10($kasar)); $langkah = collect([1, 2, 2.5, 5, 10])->map(fn ($x) => $x * $p)->first(fn ($x) => $x >= $kasar) ?? $kasar;
    $atas = ceil($maks / $langkah) * $langkah; $bawah = floor($min / $langkah) * $langkah; $tinggi = ($atas - $bawah) ?: 1;
    $y = fn ($v) => round(($v - $bawah) / $tinggi * 100, 3);
    $n = count($g['label']); $banyak = count($g['seri']) > 1;
@endphp
@if ($semua && ($maks || $min))
<figure {{ $attributes->merge(['class' => 'grafik']) }} role="group" aria-label="{{ $judul }}">
    @if ($banyak)<figcaption class="mb-3 flex flex-wrap gap-x-5 gap-y-1 text-sm">@foreach (array_keys($g['seri']) as $i => $s)<span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-xs" style="background:var(--seri-{{ $i + 1 }})"></span>{{ $s }}</span>@endforeach</figcaption>@endif
    @if ($g['jenis'] === 'mendatar')
        @php $m = max(1, ...array_map('abs', $semua)); @endphp
        <div class="grid grid-cols-[minmax(6rem,14rem)_minmax(0,1fr)] items-center gap-x-3 gap-y-2 text-sm">
            @foreach ($g['label'] as $i => $l)
                @php $v = array_values($g['seri'])[0][$i] ?? 0; @endphp
                <span class="truncate text-right" title="{{ $l }}">{{ $l }}</span>
                <span class="flex items-center gap-2"><span class="h-4 rounded-r-sm" style="width:{{ round(abs($v) / $m * 78, 2) }}%;min-width:2px;background:var(--seri-{{ $v < 0 ? 2 : 1 }})"></span><span class="angka text-tinta2">{{ $ringkas($v) }}</span></span>
            @endforeach
        </div>
    @else
        <div class="flex gap-2 text-xs text-tinta2" x-data="{ i: null }" @mouseleave="i = null">
            <div class="relative w-14 flex-none" style="height:13rem" aria-hidden="true">@for ($v = $bawah; $v <= $atas + $langkah / 100; $v += $langkah)<span class="angka absolute right-0 translate-y-1/2" style="bottom:{{ $y($v) }}%">{{ $ringkas($v) }}</span>@endfor</div>
            <div class="min-w-0 flex-1">
                <div class="relative" style="height:13rem">
                    @for ($v = $bawah; $v <= $atas + $langkah / 100; $v += $langkah)<span class="absolute inset-x-0 border-t {{ abs($v) < $langkah / 100 ? 'border-tinta3' : 'border-garis2' }}" style="bottom:{{ $y($v) }}%"></span>@endfor
                    @if ($g['jenis'] === 'garis')
                        <svg class="absolute inset-0 h-full w-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                            @foreach (array_values($g['seri']) as $k => $s)<polyline fill="none" stroke="var(--seri-{{ $k + 1 }})" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" points="{{ collect($s)->map(fn ($v, $i) => round(($i + .5) / $n * 100, 3).','.(100 - $y($v)))->join(' ') }}" />@endforeach
                        </svg>
                    @endif
                    <div class="absolute inset-0 flex">
                        @foreach ($g['label'] as $i => $l)
                            <div class="relative flex h-full min-w-0 flex-1 justify-center gap-0.5 px-1 outline-none" tabindex="0" @mouseenter="i = {{ $i }}" @focus="i = {{ $i }}" @blur="i = null" :class="i === {{ $i }} && 'bg-garis2/50'" aria-label="{{ $l }}: {{ collect($g['seri'])->map(fn ($s, $k) => $k.' '.\App\Akuntansi\Uang::rp((int) $s[$i]))->join(', ') }}">
                                @foreach (array_values($g['seri']) as $k => $s)
                                    @php $v = $s[$i] ?? 0; @endphp
                                    @if ($g['jenis'] === 'garis')<span class="absolute h-2 w-2 -translate-x-1/2 translate-y-1/2 rounded-full ring-2 ring-lembar" style="left:50%;bottom:{{ $y($v) }}%;background:var(--seri-{{ $k + 1 }})"></span>
                                    @else<span class="relative h-full w-full max-w-6"><span class="absolute inset-x-0 {{ $v < 0 ? 'rounded-b-sm' : 'rounded-t-sm' }}" style="bottom:{{ $y(min(0, $v)) }}%;height:{{ round(abs($v) / $tinggi * 100, 3) }}%;background:var(--seri-{{ $k + 1 }})"></span></span>@endif
                                @endforeach
                                <div x-show="i === {{ $i }}" x-cloak class="lembar pointer-events-none absolute top-0 z-10 px-3 py-2 text-left whitespace-nowrap shadow-md {{ $i < $n / 2 ? 'left-full ml-1' : 'right-full mr-1' }}"><p class="font-semibold text-tinta">{{ $l }}</p>@foreach ($g['seri'] as $nama => $s)<p class="flex justify-between gap-4"><span>{{ $nama }}</span><span class="angka text-tinta">{{ \App\Akuntansi\Uang::rp((int) $s[$i]) }}</span></p>@endforeach</div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="mt-1.5 flex" aria-hidden="true">@foreach ($g['label'] as $i => $l)<span class="min-w-0 flex-1 truncate text-center {{ $n > 14 && $i % 2 ? 'max-md:hidden' : '' }}">{{ $l }}</span>@endforeach</div>
            </div>
        </div>
    @endif
</figure>
@endif
