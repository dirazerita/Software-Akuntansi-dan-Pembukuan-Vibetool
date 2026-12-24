@props(['n', 'mata' => 'IDR'])
<span {{ $attributes->merge(['class' => 'angka'.($n < 0 ? ' text-merah' : '')]) }}>{{ \App\Akuntansi\Uang::rp((int) $n, $mata) }}</span>
