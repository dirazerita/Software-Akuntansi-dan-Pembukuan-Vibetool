@props(['nama', 'label' => null, 'dari' => [], 'nilai' => null, 'kosong' => null, 'petunjuk' => null, 'wajib' => false, 'lebar' => ''])
@php
    $kunci = trim(str_replace(['[', ']'], ['.', ''], $nama), '.');
    $id = 'f-'.str_replace('.', '-', $kunci);
    $isi = (string) old($kunci, $nilai);
    $galat = $errors->first($kunci);
@endphp
<div class="{{ $lebar }}">
    @if ($label)<label class="label" for="{{ $id }}">{{ $label }}</label>@endif
    <select id="{{ $id }}" name="{{ $nama }}" {{ $attributes->merge(['class' => 'isian']) }} @required($wajib)>
        @if ($kosong !== null || ! $wajib)<option value="">{{ $kosong ?? 'Tidak dipilih' }}</option>@endif
        @foreach ($dari as $k => $v)<option value="{{ $k }}" @selected($isi === (string) $k)>{{ $v }}</option>@endforeach
    </select>
    @if ($galat)<p class="mt-1 text-sm font-semibold text-merah">{{ $galat }}</p>@elseif ($petunjuk)<p class="petunjuk">{{ $petunjuk }}</p>@endif
</div>
