@extends('layouts.app', ['judul' => 'Pemeriksaan buku'])
@section('isi')
<x-kepala judul="Pemeriksaan buku" sub="Mencocokkan buku besar dengan rincian piutang, utang, stok, dan kas." :kembali="['/tutup-buku', 'Tutup buku']">@if (\App\Akuntansi\Konteks::boleh('persediaan.buat'))<a href="/stok/hitung-ulang" class="tbl">Hitung ulang stok</a>@endif</x-kepala>
<div class="lembar max-w-4xl">@foreach ($hasil as [$l, $ok, $k, $u])<div class="flex items-start gap-3 border-b border-garis2 px-4 py-3 last:border-0"><x-ikon :n="$ok ? 'circle-check' : 'circle-alert'" class="mt-0.5 flex-none {{ $ok ? 'text-aksen' : 'text-merah' }}" /><div class="min-w-0 flex-1 break-words"><p class="font-semibold">{{ $l }}</p><p class="text-sm text-tinta2">{{ $k }}</p></div>@if (! $ok && $u)<a class="tbl tbl-kecil" href="{{ $u }}">Periksa</a>@endif</div>@endforeach</div>
@endsection
