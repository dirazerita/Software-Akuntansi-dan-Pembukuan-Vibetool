@extends('layouts.app', ['judul' => $d['judul']])
@php
    use App\Akuntansi\Uang; use App\Akuntansi\Konteks;
    $tipe = collect($d['isian'])->mapWithKeys(fn ($i) => [$i[0] => [$i[2], $i[3]['dari'] ?? null]]);
    $pilih = $tipe->map(fn ($t) => $t[1] ? collect(is_callable($t[1]) ? $t[1]() : $t[1]) : null);
    $isi = fn ($m, $k) => match ($tipe[$k][0] ?? 'teks') { 'uang' => Uang::rp($m->$k), 'persen' => Uang::tulisQty($m->$k ?? 0).'%', 'qty', 'kurs' => Uang::tulisQty($m->$k ?? 0), 'tanggal' => $m->$k?->translatedFormat('j M Y'), 'pilih' => $pilih[$k][$m->$k] ?? $m->$k, default => $m->$k };
@endphp
@section('isi')
<x-kepala :judul="$d['judul']">
    @if (Konteks::boleh($d['izin'].'.buat'))
        @if (isset(\App\Support\Pengimpor::JENIS[$d['kunci']]))<a href="/impor?jenis={{ $d['kunci'] }}" class="tbl"><x-ikon n="upload" />Impor</a>@endif
        <a href="/data/{{ $d['kunci'] }}/baru" class="tbl tbl-utama"><x-ikon n="plus" />Tambah</a>
    @endif
</x-kepala>
<div class="lembar">
    @if ($d['cari'])
        <form class="tanpa-cetak flex flex-wrap items-center gap-2 border-b border-garis2 p-3">
            <input name="q" value="{{ request('q') }}" class="isian max-w-xs" placeholder="Cari" aria-label="Cari">
            @if ($d['kunci'] === 'kontak')<select name="jenis" class="isian w-auto" aria-label="Jenis kontak" onchange="this.form.submit()">@foreach (['' => 'Semua', 'pelanggan' => 'Pelanggan', 'pemasok' => 'Pemasok', 'karyawan' => 'Karyawan', 'sales' => 'Tenaga penjual'] as $k => $v)<option value="{{ $k }}" @selected(request('jenis') === $k)>{{ $v }}</option>@endforeach</select>@endif
            <button class="tbl">Cari</button>
        </form>
    @endif
    @if ($data->isEmpty())<x-kosong :judul="request('q') ? 'Tidak ditemukan' : 'Belum ada data'">{{ request('q') ? 'Coba kata lain.' : 'Tekan Tambah untuk mengisi yang pertama.' }}</x-kosong>
    @else
        <div class="bungkus-lajur"><table class="lajur">
            <thead><tr>@foreach ($d['kolom'] as $k => $l)<th class="{{ in_array($tipe[$k][0] ?? '', ['uang', 'persen', 'qty', 'kurs']) ? 'kanan' : '' }}">{{ $l }}</th>@endforeach<th></th></tr></thead>
            <tbody>
                @foreach ($data as $m)
                    <tr>
                        @foreach (array_keys($d['kolom']) as $i => $k)<td class="{{ in_array($tipe[$k][0] ?? '', ['uang', 'persen', 'qty', 'kurs']) ? 'kanan' : '' }}">@if ($i === 0 || $k === 'nama')<a class="font-medium" href="{{ $d['lihat'] ? $d['lihat'].$m->id : "/data/{$d['kunci']}/{$m->id}" }}">{{ $isi($m, $k) ?: '-' }}</a>@else{{ $isi($m, $k) }}@endif</td>@endforeach
                        <td class="kanan">@if (array_key_exists('aktif', $m->getAttributes()) && ! $m->aktif)<span class="cap cap-abu">Nonaktif</span>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</div>
<x-halaman :data="$data" />
@endsection
