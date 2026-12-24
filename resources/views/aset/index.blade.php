@extends('layouts.app', ['judul' => 'Aset tetap'])
@php use App\Akuntansi\Uang; use App\Akuntansi\MesinAset; @endphp
@section('isi')
<x-kepala judul="Aset tetap">@if (\App\Akuntansi\Konteks::boleh('aset.buat'))<a href="/aset/baru" class="tbl tbl-utama"><x-ikon n="plus" />Tambah aset</a>@endif</x-kepala>
<x-ringkas :isi="[['Harga perolehan', $harga], ['Akumulasi penyusutan', $akumulasi], ['Nilai buku', $harga - $akumulasi, '/laporan/aset']]" />
<div class="lembar"><form class="tanpa-cetak flex gap-2 border-b border-garis2 p-3"><input name="q" value="{{ request('q') }}" class="isian max-w-xs" placeholder="Nama atau kode" aria-label="Cari"><button class="tbl">Cari</button></form>
    @if ($data->isEmpty())<x-kosong ikon="building-2" judul="Belum ada aset">Catat kendaraan, mesin, atau komputer supaya penyusutannya dihitung tiap bulan.</x-kosong>
    @else<div class="bungkus-lajur"><table class="lajur"><thead><tr><th>Kode</th><th>Nama</th><th>Dibeli</th><th>Metode</th><th class="kanan">Harga</th><th class="kanan">Nilai buku</th></tr></thead><tbody>@foreach ($data as $a)<tr><td>{{ $a->kode }}</td><td><a class="font-semibold" href="/aset/{{ $a->id }}">{{ $a->nama }}</a> @if ($a->status !== 'aktif')<span class="cap cap-abu">Sudah dilepas</span>@endif</td><td class="whitespace-nowrap">{{ $a->tanggal_beli->translatedFormat('j M Y') }}</td><td>{{ MesinAset::METODE[$a->metode] }}</td><td class="kanan">{{ Uang::tulis($a->harga) }}</td><td class="kanan">{{ $a->status === 'aktif' ? Uang::tulis($a->nilaiBuku()) : '' }}</td></tr>@endforeach</tbody></table></div>@endif
</div><x-halaman :data="$data" />
@endsection
