@extends('layouts.app', ['judul' => 'Giro'])
@php use App\Akuntansi\Uang; use App\Akuntansi\Konteks; $l = ['dipegang' => ['Belum cair', 'kuning'], 'cair' => ['Cair', 'hijau'], 'tolak' => ['Ditolak', 'merah']]; @endphp
@section('isi')
<x-kepala judul="Cek dan giro" sub="Giro masuk lewat pembayaran dengan cara bayar cek atau giro." />
<div class="lembar">
    @forelse ($giro as $g)
        <div class="grid items-center gap-3 border-b border-garis2 p-4 last:border-0 lg:grid-cols-[minmax(0,1.4fr)_auto_minmax(0,1.6fr)]">
            <div><a href="/pembayaran/{{ $g->pembayaran_id }}" class="font-semibold hover:text-aksen hover:underline">{{ $g->nomor }}</a> <span class="cap cap-{{ $l[$g->status][1] ?? 'abu' }}">{{ $l[$g->status][0] ?? $g->status }}</span><span class="block text-sm text-tinta2">{{ $g->arah === 'terima' ? 'Dari' : 'Untuk' }} {{ $g->pembayaran->kontak?->nama }}, {{ $g->bank }}, jatuh tempo {{ $g->jatuh_tempo->translatedFormat('j M Y') }}</span></div>
            <x-uang :n="$g->jumlah" class="text-lg font-semibold" />
            @if (Konteks::boleh('kas.buat'))
                @if ($g->status === 'dipegang')<form method="post" action="/giro/{{ $g->id }}/cair" class="flex flex-wrap justify-end gap-2">@csrf<input type="date" name="tanggal" value="{{ max(today(), $g->jatuh_tempo)->toDateString() }}" class="isian w-auto" aria-label="Tanggal cair"><select name="akun_kas_id" class="isian w-auto" aria-label="Akun bank">@foreach ($kas as $k => $v)<option value="{{ $k }}" @selected($g->akun_kas_id === $k)>{{ $v }}</option>@endforeach</select><button class="tbl tbl-utama">Cairkan</button><button class="tbl tbl-bahaya" formaction="/giro/{{ $g->id }}/tolak">Ditolak bank</button></form>
                @elseif ($g->status === 'cair')<form method="post" action="/giro/{{ $g->id }}/batal" class="text-right">@csrf<button class="tbl tbl-kecil">Batalkan pencairan</button></form>@endif
            @endif
        </div>
    @empty<x-kosong ikon="banknote" judul="Belum ada giro">Pilih cara bayar "Cek atau giro" saat mencatat pembayaran.</x-kosong>@endforelse
</div>
<x-halaman :data="$giro" />
@endsection
