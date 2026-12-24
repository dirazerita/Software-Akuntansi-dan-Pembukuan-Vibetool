@props(['nama', 'label' => null, 'tipe' => 'text', 'nilai' => null, 'petunjuk' => null, 'wajib' => false, 'lebar' => ''])
@php
    $kunci = trim(str_replace(['[', ']'], ['.', ''], $nama), '.');
    $id = 'f-'.str_replace('.', '-', $kunci);
    $isi = $tipe === 'password' || $tipe === 'file' ? null : old($kunci, $nilai);
    $galat = $errors->first($kunci);
@endphp
<div class="{{ $lebar }}">
    @if ($label)<label class="label" for="{{ $id }}">{{ $label }}</label>@endif
    @if ($tipe === 'area')
        <textarea id="{{ $id }}" name="{{ $nama }}" {{ $attributes->merge(['class' => 'isian', 'rows' => 3]) }} @required($wajib)>{{ $isi }}</textarea>
    @elseif (in_array($tipe, ['uang', 'qty', 'persen'], true))
        <input id="{{ $id }}" name="{{ $nama }}" value="{{ $isi }}" x-data x-angka{{ $tipe === 'uang' ? '' : '.qty' }} {{ $attributes->merge(['class' => 'isian isian-angka']) }} @required($wajib)>
    @else
        <input id="{{ $id }}" name="{{ $nama }}" type="{{ $tipe }}" value="{{ $isi }}" {{ $attributes->merge(['class' => 'isian']) }} @required($wajib)>
    @endif
    @if ($galat)<p class="mt-1 text-sm font-semibold text-merah">{{ $galat }}</p>@elseif ($petunjuk)<p class="petunjuk">{{ $petunjuk }}</p>@endif
</div>
