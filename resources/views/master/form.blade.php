@extends('layouts.app', ['judul' => $d['judul']])
@php use App\Http\Controllers\MasterController as M; @endphp
@section('isi')
<x-kepala :judul="$m->exists ? ($m->nama ?? $d['judul']) : 'Tambah '.mb_strtolower($d['judul'])" :kembali="[$d['kembali'], $d['judul']]" />
<form method="post" action="/data/{{ $d['kunci'] }}{{ $m->exists ? '/'.$m->id : '' }}" class="lembar max-w-4xl">
    @csrf
    <div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($d['isian'] as $f)
            @php
                [$n, $l, $t] = $f; $o = $f[3] ?? [];
                $lebar = ['2' => 'sm:col-span-2', '3' => 'sm:col-span-2 lg:col-span-3'][$o['lebar'] ?? ''] ?? '';
            @endphp
            @if ($t === 'centang')<div class="self-end pb-1 {{ $lebar }}"><x-centang :nama="$n" :label="$l" :nilai="$m->$n" :petunjuk="$o['petunjuk'] ?? null" /></div>
            @elseif ($t === 'pilih')<x-pilihan :nama="$n" :label="$l" :dari="is_callable($o['dari']) ? $o['dari']() : $o['dari']" :nilai="$m->$n" :kosong="$o['kosong'] ?? null" :wajib="isset($o['wajib'])" :petunjuk="$o['petunjuk'] ?? null" :lebar="$lebar" />
            @else<x-isian :nama="$n" :label="$l" :tipe="['teks' => 'text', 'tanggal' => 'date', 'bulat' => 'number', 'kurs' => 'qty'][$t] ?? $t" :nilai="M::tampil($m->$n, $t)" :wajib="isset($o['wajib'])" :petunjuk="$o['petunjuk'] ?? null" :lebar="$lebar" />@endif
        @endforeach
        @foreach ($kustom as $k)<x-isian :nama="'kustom['.$k->kunci.']'" :label="$k->nama" :tipe="['angka' => 'number', 'tanggal' => 'date'][$k->tipe] ?? 'text'" :nilai="$m->kustom[$k->kunci] ?? ''" />@endforeach
    </div>
    <div class="flex items-center gap-2 border-t border-garis2 p-4"><button class="tbl tbl-utama">Simpan</button><a href="{{ $d['kembali'] }}" class="tbl">Batal</a></div>
</form>
@if ($m->exists && \App\Akuntansi\Konteks::boleh($d['izin'].'.hapus'))
    <form method="post" action="/data/{{ $d['kunci'] }}/{{ $m->id }}" class="mt-4" data-tanya="Hapus data ini?">@csrf @method('delete')<button class="tbl tbl-bahaya"><x-ikon n="trash-2" />Hapus</button></form>
@endif
@endsection
