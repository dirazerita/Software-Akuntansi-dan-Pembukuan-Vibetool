@extends('layouts.app', ['judul' => 'Biaya dan pendapatan di muka'])
@php use App\Akuntansi\Uang; @endphp
@section('isi')
<x-kepala judul="Biaya dan pendapatan di muka" sub="Contoh: sewa setahun dibayar sekarang, bebannya dibagi rata 12 bulan." />
@if (\App\Akuntansi\Konteks::boleh('akuntansi.buat'))<form method="post" action="/amortisasi" class="lembar mb-4 grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">@csrf
    <x-isian nama="nama" label="Nama" wajib lebar="sm:col-span-2" /><x-pilihan nama="jenis" label="Jenis" :dari="['beban' => 'Biaya dibayar di muka', 'pendapatan' => 'Pendapatan diterima di muka']" wajib /><x-isian nama="jumlah" label="Jumlah" tipe="uang" wajib />
    <x-cari nama="akun_asal_id" label="Tersimpan di akun" :daftar="$akun" :nilai="$bawaan['asal']" wajib /><x-cari nama="akun_tujuan_id" label="Dibagi ke akun" :daftar="$akun" :nilai="$bawaan['tujuan']" wajib /><x-isian nama="mulai" label="Mulai" tipe="date" :nilai="today()->startOfMonth()->toDateString()" wajib /><x-isian nama="bulan" label="Selama (bulan)" tipe="number" nilai="12" min="1" wajib />
    <button class="tbl tbl-utama w-fit">Simpan jadwal</button></form>@endif
<div class="lembar">@if ($data->isEmpty())<x-kosong ikon="calendar-clock" judul="Belum ada jadwal">Biaya yang manfaatnya beberapa bulan bisa dibagi dari sini.</x-kosong>
    @else<div class="bungkus-lajur"><table class="lajur"><thead><tr><th>Nama</th><th>Akun</th><th>Mulai</th><th>Bulan ke</th><th class="kanan">Jumlah</th><th class="kanan">Sudah diakui</th><th class="kanan">Sisa</th></tr></thead><tbody>@foreach ($data as $a)<tr><td class="font-medium">{{ $a->nama }}</td><td>{{ $a->akunAsal->nama }} ke {{ $a->akunTujuan->nama }}</td><td>{{ $a->mulai->translatedFormat('M Y') }}</td><td>{{ $a->sudah }} dari {{ $a->bulan }}</td><td class="kanan">{{ Uang::tulis($a->jumlah) }}</td><td class="kanan">{{ Uang::tulis($a->diakui) }}</td><td class="kanan">{{ Uang::tulis($a->jumlah - $a->diakui) }}</td></tr>@endforeach</tbody></table></div>@endif
</div>
@endsection
