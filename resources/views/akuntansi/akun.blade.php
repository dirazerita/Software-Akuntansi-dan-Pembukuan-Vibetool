@extends('layouts.app', ['judul' => 'Bagan akun'])
@php use App\Models\Akun; use App\Akuntansi\Uang; $boleh = \App\Akuntansi\Konteks::boleh('akuntansi.buat'); @endphp
@section('isi')
<x-kepala judul="Bagan akun" sub="Klik saldo untuk membuka buku besarnya.">@if ($boleh)<a href="/impor?jenis=akun" class="tbl"><x-ikon n="upload" />Impor</a><a href="/data/akun/baru" class="tbl tbl-utama"><x-ikon n="plus" />Tambah akun</a>@endif</x-kepala>
<div class="lembar bungkus-lajur" x-data="{ q: '' }">
    <div class="tanpa-cetak border-b border-garis2 p-3"><input x-model="q" class="isian max-w-xs" placeholder="Cari kode atau nama akun" aria-label="Cari akun"></div>
    <table class="lajur"><thead><tr><th class="w-28">Kode</th><th>Nama</th><th class="kanan">Saldo</th><th class="w-10"></th></tr></thead><tbody>
        @foreach (Akun::TIPE as $t => $info)
            @continue(! isset($akun[$t]))
            <tr class="baris-judul" x-show="!q"><td colspan="4">{{ $info[0] }}</td></tr>
            @foreach ($akun[$t] as $a)
                @php $s = (int) ($saldo[$a->id] ?? 0) * ($a->normalDebit() ? 1 : -1); @endphp
                <tr x-show="!q || '{{ Str::lower(addslashes($a->kode.' '.$a->nama)) }}'.includes(q.toLowerCase())" @class(['opacity-55' => ! $a->aktif])>
                    <td class="angka">{{ $a->kode }}</td><td class="{{ $a->induk_id ? 'pl-8!' : '' }}">@if ($boleh)<a href="/data/akun/{{ $a->id }}">{{ $a->nama }}</a>@else{{ $a->nama }}@endif @if ($a->peran_sistem)<span class="cap cap-abu" title="Dipakai jurnal otomatis">Bawaan</span>@endif @unless ($a->aktif)<span class="cap cap-abu">Nonaktif</span>@endunless</td>
                    <td class="kanan">@if ($s)<a href="/laporan/buku_besar?akun_id={{ $a->id }}">{{ Uang::laporan($s) }}</a>@endif</td>
                    <td>@if ($boleh)<a href="/data/akun/{{ $a->id }}" class="tbl tbl-kecil tbl-ikon" aria-label="Ubah {{ $a->nama }}"><x-ikon n="pencil" /></a>@endif</td>
                </tr>
            @endforeach
        @endforeach
    </tbody></table>
</div>
@endsection
