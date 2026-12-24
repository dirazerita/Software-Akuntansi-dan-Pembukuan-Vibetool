@extends('layouts.app', ['judul' => 'Kas dan bank'])
@php use App\Akuntansi\Uang; use App\Akuntansi\Konteks; $boleh = Konteks::boleh('kas.buat'); @endphp
@section('isi')
<x-kepala judul="Kas dan bank">@if (Konteks::boleh('akuntansi.buat'))<a href="/data/akun/baru?tipe=kas_bank" class="tbl"><x-ikon n="plus" />Tambah rekening</a>@endif</x-kepala>
<div class="lembar bungkus-lajur"><table class="lajur">
    <thead><tr><th>Akun</th><th>Rekening</th><th>Terakhir dicocokkan</th><th class="kanan">Saldo buku</th><th></th></tr></thead>
    <tbody>
        @foreach ($akun as $x)<tr><td><a class="font-semibold" href="/laporan/buku_besar?akun_id={{ $x['akun']->id }}">{{ $x['akun']->namaLengkap() }}</a></td><td class="text-tinta2">{{ $x['akun']->nomor_rekening }}</td><td>{{ $x['rekon']?->tanggal->translatedFormat('j M Y') ?? 'Belum pernah' }}</td>
            <td class="kanan font-semibold {{ $x['saldo'] < 0 ? 'text-merah' : '' }}">{{ Uang::rp($x['saldo']) }}@if ($x['asing'] !== null)<span class="block text-sm font-normal text-tinta2">{{ Uang::rp($x['asing'], $x['akun']->mata_uang) }}</span>@endif</td>
            <td class="whitespace-nowrap text-right"><a href="/kas/{{ $x['akun']->id }}/mutasi" class="tbl tbl-kecil">Mutasi bank @if ($x['belum'])<span class="cap cap-kuning">{{ $x['belum'] }}</span>@endif</a> <a href="/kas/{{ $x['akun']->id }}/rekonsiliasi" class="tbl tbl-kecil">Rekonsiliasi</a></td></tr>@endforeach
        <tr class="baris-total"><td colspan="3">Jumlah</td><td class="kanan">{{ Uang::rp($akun->sum('saldo')) }}</td><td></td></tr>
    </tbody>
</table></div>
<div class="mt-4 grid items-start gap-4 lg:grid-cols-2">
    @if ($boleh)
        <form method="post" action="/kas/transfer" class="lembar">@csrf<h2 class="lembar-kepala">Pindahkan uang antarakun</h2>
            <div class="grid gap-4 p-4 sm:grid-cols-2">
                <x-pilihan nama="dari_akun_id" label="Dari" :dari="$pilihan" wajib /><x-pilihan nama="ke_akun_id" label="Ke" :dari="$pilihan" wajib :nilai="$pilihan->keys()->get(1)" />
                <x-isian nama="tanggal" label="Tanggal" tipe="date" :nilai="today()->toDateString()" wajib /><x-isian nama="jumlah" label="Jumlah" tipe="uang" wajib />
                <x-isian nama="biaya_admin" label="Biaya admin" tipe="uang" /><x-isian nama="jumlah_diterima" label="Diterima" tipe="uang" petunjuk="Isi bila akun tujuan memakai mata uang lain" />
                <x-isian nama="keterangan" label="Keterangan" lebar="sm:col-span-2" /><button class="tbl tbl-utama w-fit">Catat transfer</button>
            </div></form>
    @endif
    <section class="lembar"><h2 class="lembar-kepala">Transfer terakhir</h2>
        @forelse ($transfer as $t)<div class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-2 last:border-0"><span><span class="block text-sm text-tinta2">{{ $t->tanggal->translatedFormat('j M Y') }}, {{ $t->nomor }}</span>{{ $t->dari->nama }} ke {{ $t->ke->nama }}</span><span class="flex items-center gap-2"><x-uang :n="$t->jumlah" />@if (Konteks::boleh('kas.hapus'))<form method="post" action="/kas/transfer/{{ $t->id }}" data-tanya="Hapus transfer ini?">@csrf @method('delete')<button class="tbl tbl-kecil tbl-ikon tbl-bahaya" aria-label="Hapus {{ $t->nomor }}"><x-ikon n="trash-2" /></button></form>@endif</span></div>
        @empty<p class="p-4 text-tinta2">Belum ada transfer.</p>@endforelse
    </section>
</div>
@endsection
