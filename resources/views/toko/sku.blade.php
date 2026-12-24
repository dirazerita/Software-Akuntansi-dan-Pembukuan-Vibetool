@extends('layouts.app', ['judul' => 'Pasangkan SKU'])
@section('isi')
<x-kepala judul="Pasangkan SKU" sub="SKU yang sama dengan kode atau barcode produk dikenali sendiri. Yang tersisa dipasangkan sekali di sini." :kembali="['/toko', 'Pesanan toko daring']" />
@if ($data->isEmpty())<div class="lembar"><x-kosong ikon="tags" judul="Semua SKU sudah dikenali">SKU baru yang tidak cocok dengan produk mana pun akan muncul di sini.</x-kosong></div>@else
<form method="post" action="/toko/sku" class="lembar">@csrf
    @foreach ($data as $m)<div class="grid items-center gap-3 border-b border-garis2 p-4 sm:grid-cols-2"><span class="min-w-0"><span class="block font-semibold break-words">{{ $m->sku }}</span><span class="block text-sm break-words text-tinta2">{{ \App\Akuntansi\MesinToko::KANAL[$m->kanal] ?? $m->kanal }}{{ $m->nama && $m->nama !== $m->sku ? ', '.$m->nama : '' }}</span></span><x-cari nama="produk[{{ $m->id }}]" url="/cari/produk" :nilai="$m->produk_id" :teks="$m->produk?->namaLengkap()" contoh="Pilih produk di sini" /></div>@endforeach
    <div class="flex items-center justify-between gap-3 p-4"><a class="tautan" href="/produk/baru">Tambah produk baru</a><button class="tbl tbl-utama">Simpan pasangan</button></div>
</form>@endif
<x-halaman :data="$data" />
@endsection
