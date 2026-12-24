@extends('layouts.app', ['judul' => $p->nama])
@php use App\Akuntansi\Uang; $sisa = $p->angsuran->whereNull('dibayar_pada'); $b = $sisa->sortBy('ke')->first(); @endphp
@section('isi')
<x-kepala :judul="$p->nama" :sub="($p->arah === 'utang' ? 'Pinjaman dari ' : 'Dipinjamkan ke ').($p->kontak?->nama ?? 'pihak lain').', bunga '.Uang::tulisQty($p->bunga_tahun).'% '.$p->metode" :kembali="['/pinjaman', 'Pinjaman']" />
<x-ringkas :isi="[['Pokok', $p->pokok], ['Sisa pokok', (int) $sisa->sum('pokok')], ['Total bunga', (int) $p->angsuran->sum('bunga')]]" />
<div class="lembar bungkus-lajur"><table class="lajur"><thead><tr><th>Ke</th><th>Jatuh tempo</th><th class="kanan">Pokok</th><th class="kanan">Bunga</th><th class="kanan">Angsuran</th><th>Status</th></tr></thead><tbody>
    @foreach ($p->angsuran->sortBy('ke') as $a)<tr><td>{{ $a->ke }}</td><td class="{{ ! $a->dibayar_pada && $a->jatuh_tempo->lt(today()) ? 'text-merah' : '' }}">{{ $a->jatuh_tempo->translatedFormat('j M Y') }}</td><td class="kanan">{{ Uang::tulis($a->pokok) }}</td><td class="kanan">{{ Uang::tulis($a->bunga) }}</td><td class="kanan">{{ Uang::tulis($a->pokok + $a->bunga) }}</td><td>@if ($a->dibayar_pada)<span class="cap cap-hijau">Dibayar {{ $a->dibayar_pada->translatedFormat('j M Y') }}</span>@elseif ($b && $a->id === $b->id && \App\Akuntansi\Konteks::boleh('aset.buat'))<form method="post" action="/pinjaman/{{ $p->id }}/bayar/{{ $a->id }}" class="flex gap-2">@csrf<input type="date" name="tanggal" value="{{ today()->toDateString() }}" class="isian w-auto" aria-label="Tanggal bayar"><button class="tbl tbl-kecil tbl-utama">Catat bayar</button></form>@else<span class="text-tinta3">Belum</span>@endif</td></tr>@endforeach
</tbody></table></div>
@endsection
