@extends('layouts.app', ['judul' => 'Pinjaman'])
@php use App\Akuntansi\Uang; @endphp
@section('isi')
<x-kepala judul="Pinjaman" sub="Jadwal angsuran dihitung otomatis, pokok dan bunganya dipisah saat dibayar." />
<div class="lembar">@if ($data->isEmpty())<x-kosong ikon="handshake" judul="Belum ada pinjaman">Catat pinjaman bank atau uang yang dipinjamkan ke orang lain.</x-kosong>
    @else<div class="bungkus-lajur"><table class="lajur"><thead><tr><th>Nama</th><th>Mulai</th><th>Bunga setahun</th><th>Tenor</th><th class="kanan">Pokok</th><th class="kanan">Sisa pokok</th></tr></thead><tbody>@foreach ($data as $p)<tr><td><a class="font-semibold" href="/pinjaman/{{ $p->id }}">{{ $p->nama }}</a> <span class="cap {{ $p->status === 'lunas' ? 'cap-hijau' : 'cap-biru' }}">{{ $p->status === 'lunas' ? 'Lunas' : ($p->arah === 'utang' ? 'Kita berutang' : 'Kita meminjami') }}</span></td><td>{{ $p->tanggal->translatedFormat('j M Y') }}</td><td>{{ Uang::tulisQty($p->bunga_tahun) }}% {{ $p->metode }}</td><td>{{ $p->tenor }} bulan</td><td class="kanan">{{ Uang::tulis($p->pokok) }}</td><td class="kanan">{{ Uang::tulis((int) $p->sisa) }}</td></tr>@endforeach</tbody></table></div>@endif
</div>
@if (\App\Akuntansi\Konteks::boleh('aset.buat'))<details class="lembar mt-4" @if ($errors->any()) open @endif><summary class="cursor-pointer px-4 py-3 font-semibold">Tambah pinjaman</summary><form method="post" action="/pinjaman" class="grid gap-4 border-t border-garis2 p-4 sm:grid-cols-2 lg:grid-cols-3">@csrf
    <x-isian nama="nama" label="Nama" wajib /><x-pilihan nama="arah" label="Arah" :dari="['utang' => 'Kita meminjam', 'piutang' => 'Kita meminjami']" wajib /><x-pilihan nama="kontak_id" label="Pemberi atau penerima" :dari="$kontak" />
    <x-isian nama="tanggal" label="Tanggal cair" tipe="date" :nilai="today()->toDateString()" wajib /><x-isian nama="pokok" label="Pokok" tipe="uang" wajib /><x-isian nama="bunga_tahun" label="Bunga setahun (%)" tipe="persen" />
    <x-isian nama="tenor" label="Tenor (bulan)" tipe="number" nilai="12" min="1" wajib /><x-pilihan nama="metode" label="Cara hitung bunga" :dari="['anuitas' => 'Anuitas, angsuran tetap', 'efektif' => 'Efektif, pokok tetap', 'flat' => 'Flat, bunga tetap']" wajib /><x-pilihan nama="akun_kas_id" label="Kas atau bank" :dari="$kas" wajib />
    <x-cari nama="akun_pokok_id" label="Akun pokok" :daftar="$akun" :nilai="$bawaan['pokok']" wajib petunjuk="Bila meminjami, pilih akun piutang" /><x-cari nama="akun_bunga_id" label="Akun bunga" :daftar="$akun" :nilai="$bawaan['bunga']" wajib petunjuk="Bila meminjami, pilih akun pendapatan" />
    <x-centang nama="sudah_dicatat" label="Pencairannya sudah ada di saldo awal" /><div class="sm:col-span-2 lg:col-span-3"><button class="tbl tbl-utama">Simpan pinjaman</button></div>
</form></details>@endif
@endsection
