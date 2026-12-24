@extends('layouts.app', ['judul' => 'Produk dan jasa'])
@php use App\Akuntansi\Uang; use App\Akuntansi\Konteks; use App\Models\Produk; @endphp
@section('isi')
<x-kepala judul="Produk dan jasa">@if (Konteks::boleh('persediaan.buat'))<a href="/impor?jenis=produk" class="tbl"><x-ikon n="upload" />Impor</a><a href="/produk/baru" class="tbl tbl-utama"><x-ikon n="plus" />Tambah produk</a>@endif</x-kepala>
<x-ringkas :isi="[['Nilai persediaan', $nilai, '/laporan/nilai_stok'], ['Stok menipis', $menipis.' barang', '/produk?status=menipis', $menipis ? 'text-kuning' : '']]" />
<div class="lembar" x-data="{ pilih: [] }">
    <form class="tanpa-cetak flex flex-wrap gap-2 border-b border-garis2 p-3"><input name="q" value="{{ request('q') }}" class="isian max-w-xs" placeholder="Nama, kode, atau barcode" aria-label="Cari"><select name="kategori" class="isian w-auto" aria-label="Kategori"><option value="">Semua kategori</option>@foreach ($kategori as $k => $v)<option value="{{ $k }}" @selected(request('kategori') == $k)>{{ $v }}</option>@endforeach</select><select name="jenis" class="isian w-auto" aria-label="Jenis"><option value="">Semua jenis</option>@foreach (Produk::JENIS as $k => $v)<option value="{{ $k }}" @selected(request('jenis') === $k)>{{ $v }}</option>@endforeach</select><button class="tbl">Saring</button></form>
    @if ($data->isEmpty())<x-kosong ikon="package" judul="Tidak ada produk">Tambah satu per satu, atau impor dari Excel.</x-kosong>
    @else<form action="/produk/label" target="_blank" data-ulang="1">
        <div x-show="pilih.length" x-cloak class="flex items-center gap-2 border-b border-garis2 bg-aksenmuda px-3 py-2"><span class="font-semibold" x-text="pilih.length + ' dipilih'"></span><label class="flex items-center gap-2">Label per barang<input name="jumlah" type="number" min="1" max="60" value="1" class="isian w-20"></label><button class="tbl tbl-kecil"><x-ikon n="printer" />Cetak label barcode</button></div>
        <div class="bungkus-lajur"><table class="lajur"><thead><tr><th class="w-8"></th><th>Kode</th><th>Nama</th><th>Kategori</th><th class="kanan">Harga jual</th><th class="kanan">Harga pokok</th><th class="kanan">Stok</th></tr></thead><tbody>
            @foreach ($data as $p)<tr><td><input type="checkbox" class="centang" name="id[]" value="{{ $p->id }}" x-model="pilih" aria-label="Pilih {{ $p->nama }}"></td><td>{{ $p->kode }}</td><td><a class="font-semibold" href="/produk/{{ $p->id }}">{{ $p->namaLengkap() }}</a> @unless ($p->aktif)<span class="cap cap-abu">Nonaktif</span>@endunless</td><td>{{ $p->kategori?->nama }}</td><td class="kanan">{{ Uang::tulis($p->harga_jual) }}</td><td class="kanan">{{ $p->berstok() && $p->stok > 0 ? Uang::tulis($p->hppRata()) : '' }}</td><td class="kanan {{ $p->berstok() && $p->stok_minimum && $p->stok <= $p->stok_minimum ? 'font-semibold text-kuning' : '' }}">{{ $p->berstok() ? Uang::tulisQty($p->stok).' '.$p->satuan : Produk::JENIS[$p->jenis] }}</td></tr>@endforeach
        </tbody></table></div></form>@endif
</div>
<x-halaman :data="$data" />
@endsection
