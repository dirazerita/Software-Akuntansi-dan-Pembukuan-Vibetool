@props(['n'])
@php
    static $simpan = [];
    $simpan[$n] ??= is_file($f = resource_path("ikon/{$n}.svg")) ? preg_replace(['/<!--.*?-->/s', '/\s+class="[^"]*"/', '/<svg/'], ['', '', '<svg aria-hidden="true"'], file_get_contents($f), 1) : '';
@endphp
{!! $attributes->has('class') ? str_replace('<svg', '<svg class="'.e($attributes->get('class')).'"', $simpan[$n]) : $simpan[$n] !!}
