@props(['nama', 'label', 'nilai' => false, 'petunjuk' => null])
<label class="flex items-start gap-2.5 py-1">
    <input type="hidden" name="{{ $nama }}" value="0">
    <input type="checkbox" name="{{ $nama }}" value="1" class="centang mt-0.5" @checked(old(str_replace(['[', ']'], ['.', ''], $nama), $nilai)) {{ $attributes }}>
    <span><span class="font-medium">{{ $label }}</span>@if ($petunjuk)<span class="petunjuk mt-0 block">{{ $petunjuk }}</span>@endif</span>
</label>
