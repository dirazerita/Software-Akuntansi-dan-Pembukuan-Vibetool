@extends('layouts.app', ['judul' => 'Gerak stok'])
@php use App\Akuntansi\Uang; use App\Http\Controllers\StokController as S; @endphp
@section('isi')
<x-kepala judul="Gerak stok">
    @if (\App\Akuntansi\Konteks::boleh('persediaan.buat'))<details class="relative" x-data @click.outside="$el.open = false"><summary class="tbl tbl-utama list-none [&::-webkit-details-marker]:hidden"><x-ikon n="plus" />Catat gerak stok</summary><div class="lembar absolute right-0 z-20 mt-1 w-60 py-1 shadow-lg max-sm:left-0">@foreach (S::GERAK as $k => $v)<a class="block px-3 py-2 hover:bg-lembar2" href="/gerak-stok/baru/{{ $k }}">{{ $v }}</a>@endforeach</div></details>@endif
</x-kepala>
<div class="lembar">
    <div class="flex flex-wrap gap-2 border-b border-garis2 p-3"><a href="/gerak-stok" class="tbl tbl-kecil {{ request('jenis') ? '' : 'tbl-utama' }}">Semua</a>@foreach (S::GERAK as $k => $v)<a href="?jenis={{ $k }}" class="tbl tbl-kecil {{ request('jenis') === $k ? 'tbl-utama' : '' }}">{{ $v }}</a>@endforeach</div>
    @if ($data->isEmpty())<x-kosong ikon="boxes" judul="Belum ada gerak stok">Pakai menu ini untuk opname, pindah gudang, atau produksi.</x-kosong>
    @else<div class="bungkus-lajur"><table class="lajur"><thead><tr><th>Tanggal</th><th>Nomor</th><th>Jenis</th><th>Gudang</th><th>Keterangan</th><th class="kanan">Nilai</th></tr></thead><tbody>@foreach ($data as $g)<tr><td class="whitespace-nowrap">{{ $g->tanggal->translatedFormat('j M Y') }}</td><td><a class="font-semibold" href="/gerak-stok/{{ $g->id }}">{{ $g->nomor }}</a> @if ($g->status === 'batal')<span class="cap cap-abu">Batal</span>@endif</td><td>{{ S::GERAK[$g->jenis] ?? 'Stok awal' }}</td><td>{{ $g->gudang?->nama }}{{ $g->gudangTujuan ? ' ke '.$g->gudangTujuan->nama : '' }}</td><td>{{ $g->produk ? $g->produk->nama.' x '.Uang::tulisQty($g->qty_hasil).'. ' : '' }}{{ $g->keterangan }}</td><td class="kanan">{{ Uang::tulis($g->nilai) }}</td></tr>@endforeach</tbody></table></div>@endif
</div>
<x-halaman :data="$data" />
@endsection
