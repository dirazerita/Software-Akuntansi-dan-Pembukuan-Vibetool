@extends('layouts.app', ['judul' => 'Penomoran'])
@php use App\Akuntansi\Nomor; @endphp
@section('isi')
<x-kepala judul="Penomoran" sub="Kode yang bisa dipakai: {AWALAN} {TAHUN} {TH} {BULAN} {ROMAWI} {URUT:4}. Urutan mulai lagi dari 1 tiap bulan atau tahun yang ada di pola." :kembali="['/pengaturan', 'Pengaturan']" />
<form method="post" action="/pengaturan/nomor" class="max-w-4xl">@csrf<div class="lembar bungkus-lajur"><table class="lajur"><thead><tr><th>Jenis</th><th>Pola</th><th>Contoh</th></tr></thead><tbody>@foreach ($jenis as $k => $l)<tr><td class="font-medium">{{ $l }}</td><td><input class="isian min-w-64" name="pola[{{ $k }}]" value="{{ $usaha->setelan("nomor.{$k}") }}" placeholder="{{ Nomor::pola($k) }}" maxlength="60" aria-label="Pola {{ $l }}"></td><td class="angka whitespace-nowrap text-tinta2">{{ Nomor::contoh($k) }}</td></tr>@endforeach</tbody></table></div><button class="tbl tbl-utama mt-4">Simpan penomoran</button></form>
@endsection
