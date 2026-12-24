@extends('layouts.app', ['judul' => 'Cadangan'])
@section('isi')
<x-kepala judul="Cadangan" :kembali="['/pengaturan', 'Pengaturan']" />
<div class="grid max-w-5xl items-start gap-4 lg:grid-cols-2">
    <section class="lembar"><h2 class="lembar-kepala">Unduh cadangan</h2><div class="space-y-3 p-4"><p class="text-tinta2">Satu berkas ZIP berisi semua transaksi, data, dan lampiran perusahaan ini. Kunci integrasi tidak ikut disimpan.</p><a class="tbl tbl-utama" href="/pengaturan/cadangan/unduh"><x-ikon n="download" />Unduh cadangan</a></div></section>
    <section class="lembar"><h2 class="lembar-kepala">Pulihkan cadangan</h2><form method="post" action="/cadangan/pulihkan" enctype="multipart/form-data" class="space-y-3 p-4">@csrf<p class="text-tinta2">Isinya dibuka sebagai perusahaan baru, jadi buku yang sekarang tidak tertimpa.</p><x-isian nama="berkas" label="Berkas cadangan (ZIP)" tipe="file" accept=".zip" wajib /><button class="tbl">Pulihkan</button></form></section>
    @if (\App\Akuntansi\Konteks::anggota()->peran->pemilik)<section class="lembar lg:col-span-2"><h2 class="lembar-kepala text-merah">Hapus perusahaan ini</h2><form method="post" action="/pengaturan/hapus-perusahaan" class="flex flex-wrap items-end gap-3 p-4" data-tanya="Seluruh buku {{ $usaha->nama }} akan dihapus dan tidak bisa dikembalikan. Lanjutkan?">@csrf<p class="basis-full text-tinta2">Semua transaksi dan lampirannya hilang untuk selamanya. Unduh cadangan dulu.</p><x-isian nama="nama" label="Ketik {{ $usaha->nama }} untuk memastikan" wajib autocomplete="off" lebar="min-w-64" /><button class="tbl tbl-bahaya">Hapus perusahaan</button></form></section>@endif
</div>
@endsection
