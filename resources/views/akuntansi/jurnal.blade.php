@extends('layouts.app', ['judul' => 'Jurnal'])
@php use App\Models\Jurnal; use App\Akuntansi\Uang; @endphp
@section('isi')
<x-kepala judul="Jurnal" sub="Jurnal dari faktur, kas, stok, dan gaji dibuat otomatis.">@if (\App\Akuntansi\Konteks::boleh('akuntansi.buat'))<a href="/impor?jenis=jurnal" class="tbl"><x-ikon n="upload" />Impor</a><a href="/jurnal/baru" class="tbl tbl-utama"><x-ikon n="plus" />Jurnal umum</a>@endif</x-kepala>
<div class="lembar">
    <form class="tanpa-cetak flex flex-wrap gap-2 border-b border-garis2 p-3"><input name="q" value="{{ request('q') }}" class="isian max-w-xs" placeholder="Nomor atau keterangan" aria-label="Cari"><select name="jenis" class="isian w-auto" aria-label="Jenis"><option value="">Semua jenis</option>@foreach (Jurnal::JENIS as $k => $v)<option value="{{ $k }}" @selected(request('jenis') === $k)>{{ $v }}</option>@endforeach</select><select name="status" class="isian w-auto" aria-label="Status">@foreach (['' => 'Semua status', 'posting' => 'Tercatat', 'draf' => 'Draf', 'batal' => 'Batal'] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select><button class="tbl">Saring</button></form>
    @if ($data->isEmpty())<x-kosong ikon="book-open" judul="Tidak ada jurnal">Jurnal muncul begitu ada transaksi.</x-kosong>
    @else<div class="bungkus-lajur"><table class="lajur"><thead><tr><th>Tanggal</th><th>Nomor</th><th>Jenis</th><th>Keterangan</th><th class="kanan">Jumlah</th></tr></thead><tbody>@foreach ($data as $j)<tr><td class="whitespace-nowrap">{{ $j->tanggal->translatedFormat('j M Y') }}</td><td class="whitespace-nowrap"><a class="font-semibold" href="/jurnal/{{ $j->id }}">{{ $j->nomor }}</a> @if ($j->status !== 'posting')<span class="cap {{ $j->status === 'draf' ? 'cap-kuning' : 'cap-abu' }}">{{ $j->status === 'draf' ? 'Draf' : 'Batal' }}</span>@endif</td><td>{{ Jurnal::JENIS[$j->jenis] ?? $j->jenis }}</td><td>{{ $j->keterangan }}</td><td class="kanan">{{ Uang::tulis($j->total) }}</td></tr>@endforeach</tbody></table></div>@endif
</div>
<x-halaman :data="$data" />
@endsection
