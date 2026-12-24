@extends('layouts.app', ['judul' => 'Tentang'])
@section('isi')
<x-kepala judul="Tentang {{ config('app.name') }}" />
<div class="lembar max-w-3xl space-y-4 p-6">
    <div class="flex items-center gap-4"><img src="/ikon.svg" alt="" class="h-14 w-14 rounded-lg bg-menu p-2"><div><p class="text-xl font-bold">{{ config('app.name') }}</p><p class="text-tinta2">Versi {{ config('app.versi') }}</p></div></div>
    <x-merek class="text-lg! font-semibold" />
    <p class="max-w-[65ch] text-tinta2">Pembukuan, faktur, stok, kas, pajak, gaji, dan laporan keuangan dalam satu tempat.</p>
    <p class="max-w-[65ch] text-sm text-tinta2">Tarif pajak dan BPJS diambil dari aturan yang berlaku saat aplikasi dibuat, Desember 2026. Periksa aturan terbaru sebelum melapor. Aplikasi ini bukan pengganti konsultan pajak dan tidak berafiliasi dengan DJP.</p>
    <p class="text-sm text-tinta2">Ikon dari Lucide (lisensi ISC).</p>
</div>
@endsection
