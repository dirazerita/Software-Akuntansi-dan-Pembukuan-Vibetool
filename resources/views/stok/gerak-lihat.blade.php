@extends('layouts.app', ['judul' => $g->nomor])
@php use App\Akuntansi\Uang; @endphp
@section('isi')
<x-kepala :judul="(\App\Http\Controllers\StokController::GERAK[$g->jenis] ?? 'Stok awal').' '.$g->nomor" :sub="$g->tanggal->translatedFormat('j F Y').', '.$g->gudang?->nama.($g->gudangTujuan ? ' ke '.$g->gudangTujuan->nama : '')" :kembali="['/gerak-stok', 'Gerak stok']">@if ($g->status !== 'batal' && \App\Akuntansi\Konteks::boleh('persediaan.hapus'))<form method="post" action="/gerak-stok/{{ $g->id }}/batal" data-tanya="Batalkan? Stok dikembalikan.">@csrf<button class="tbl tbl-bahaya">Batalkan</button></form>@endif</x-kepala>
@if ($g->status === 'batal')<p class="mb-4"><span class="cap cap-abu">Sudah dibatalkan</span></p>@endif
@if ($g->keterangan || $g->produk)<p class="mb-4">{{ $g->produk ? $g->produk->nama.', '.Uang::tulisQty($g->qty_hasil).' '.$g->produk->satuan.'. ' : '' }}{{ $g->keterangan }}</p>@endif
<div class="lembar bungkus-lajur"><table class="lajur"><thead><tr><th>Barang</th>@if ($g->jenis === 'opname')<th class="kanan">Di buku</th><th class="kanan">Dihitung</th>@endif<th>Gudang</th><th class="kanan">Berubah</th><th class="kanan">Nilai</th></tr></thead><tbody>
    @forelse ($mutasi as $m)@php $b = $g->baris->firstWhere('produk_id', $m->produk_id); @endphp<tr><td><a class="font-medium" href="/produk/{{ $m->produk_id }}">{{ $m->produk->namaLengkap() }}</a></td>@if ($g->jenis === 'opname')<td class="kanan">{{ Uang::tulisQty($b->qty_buku ?? 0) }}</td><td class="kanan">{{ Uang::tulisQty($b->qty ?? 0) }}</td>@endif<td>{{ $m->gudang?->nama }}</td><td class="kanan">{{ $m->qty > 0 ? '+' : '' }}{{ Uang::tulisQty($m->qty) }}</td><td class="kanan">{{ Uang::tulis($m->nilai) }}</td></tr>@empty<tr><td colspan="6" class="text-center text-tinta2">Tidak ada selisih yang perlu dicatat.</td></tr>@endforelse
</tbody></table></div>
<x-jurnal :jurnal="$jurnal" />
@endsection
