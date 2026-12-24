@extends('layouts.app', ['judul' => 'Anggaran'])
@section('isi')
<x-kepala judul="Anggaran" sub="Isi rencana per bulan, lalu bandingkan dengan kenyataan di laporan anggaran." />
<div class="lembar">
    @forelse ($data as $a)<div class="flex flex-wrap items-center justify-between gap-3 border-b border-garis2 px-4 py-3 last:border-0"><div><a href="/anggaran/{{ $a->id }}" class="font-semibold hover:text-aksen hover:underline">{{ $a->nama }}</a><span class="block text-sm text-tinta2">{{ $a->tahun }}{{ $a->departemen ? ', '.$a->departemen->nama : '' }}{{ $a->proyek ? ', '.$a->proyek->nama : '' }}</span></div><div class="flex gap-2"><a class="tbl tbl-kecil" href="/laporan/anggaran?anggaran_id={{ $a->id }}">Lihat realisasi</a>@if (\App\Akuntansi\Konteks::boleh('akuntansi.hapus'))<form method="post" action="/anggaran/{{ $a->id }}" data-tanya="Hapus anggaran ini?">@csrf @method('delete')<button class="tbl tbl-kecil tbl-bahaya tbl-ikon" aria-label="Hapus {{ $a->nama }}"><x-ikon n="trash-2" /></button></form>@endif</div></div>
    @empty<x-kosong ikon="calculator" judul="Belum ada anggaran">Buat satu di bawah, lalu isi angkanya per akun.</x-kosong>@endforelse
</div>
@if (\App\Akuntansi\Konteks::boleh('akuntansi.buat'))<form method="post" action="/anggaran" class="lembar mt-4 flex flex-wrap items-end gap-4 p-4">@csrf<x-isian nama="nama" label="Nama anggaran" nilai="Anggaran {{ today()->year }}" wajib lebar="min-w-56 flex-1" /><x-isian nama="tahun" label="Tahun" tipe="number" :nilai="today()->year" wajib lebar="w-28" /><x-pilihan nama="departemen_id" label="Departemen" :dari="$dimensi['departemen']" kosong="Semua" /><x-pilihan nama="proyek_id" label="Proyek" :dari="$dimensi['proyek']" kosong="Semua" /><button class="tbl tbl-utama">Buat anggaran</button></form>@endif
@endsection
