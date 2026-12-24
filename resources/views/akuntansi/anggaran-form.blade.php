@extends('layouts.app', ['judul' => $a->nama])
@php use App\Akuntansi\Uang; $bulan = array_map(fn ($b) => \Illuminate\Support\Carbon::create(2026, $b, 1)->translatedFormat('M'), range(1, 12)); $boleh = \App\Akuntansi\Konteks::boleh('akuntansi.buat'); @endphp
@section('isi')
<x-kepala :judul="$a->nama" :sub="'Tahun '.$a->tahun.'. Isi pendapatan dan beban sebagai angka positif.'" :kembali="['/anggaran', 'Anggaran']"><a class="tbl" href="/laporan/anggaran?anggaran_id={{ $a->id }}">Lihat realisasi</a></x-kepala>
<form method="post" action="/anggaran/{{ $a->id }}">@csrf
    <div class="lembar bungkus-lajur max-h-[70dvh] overflow-auto"><table class="lajur">
        <thead class="sticky top-0 z-10"><tr><th class="sticky left-0 min-w-56 bg-lembar2">Akun</th><th class="min-w-36">Isi cepat</th>@foreach ($bulan as $b)<th class="kanan min-w-32">{{ $b }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($akun as $x)@php $l = (int) ($lalu[$x->id] ?? 0) * ($x->normalDebit() ? 1 : -1); @endphp<tr x-data="{ bagi(n) { $el.querySelectorAll('[data-b]').forEach(e => { e.value = n ? Angka.tulis(Math.round(n / 12)) : '' }) } }">
            <td class="sticky left-0 bg-lembar"><span class="block">{{ $x->namaLengkap() }}</span>@if ($l)<span class="text-sm text-tinta2">Tahun lalu {{ Uang::laporan($l) }}</span>@endif</td>
            <td>@if ($l)<button type="button" class="tbl tbl-kecil" @click="bagi({{ $l / 100 }})">Pakai tahun lalu</button>@else<button type="button" class="tbl tbl-kecil" @click="const e = $root.querySelectorAll('[data-b]'); e.forEach(i => i.value = e[0].value)">Samakan Jan</button>@endif</td>
            @foreach (range(1, 12) as $b)<td><input data-b class="isian px-2!" name="isi[{{ $x->id }}][{{ $b }}]" x-angka value="{{ ($n = $isi[$x->id][$b] ?? 0) ? Uang::tulis($n) : '' }}" aria-label="{{ $x->nama }} {{ $bulan[$b - 1] }}" @disabled(! $boleh)></td>@endforeach
        </tr>@endforeach</tbody>
    </table></div>
    @if ($boleh)<button class="tbl tbl-utama mt-4">Simpan anggaran</button>@endif
</form>
@endsection
