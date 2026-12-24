@extends('layouts.app', ['judul' => $info['label']])
@php use App\Akuntansi\Uang; use App\Akuntansi\Konteks; use App\Models\Dokumen; $m = Dokumen::modul($jenis); @endphp
@section('isi')
<x-kepala :judul="$info['label']">
    @if (Konteks::boleh($m.'.buat'))
        @if ($jenis === 'biaya' && \App\Support\Asisten::aktif())
            <form method="post" action="/asisten/struk" enctype="multipart/form-data" x-data>@csrf<label class="tbl cursor-pointer focus-within:outline-2"><x-ikon n="sparkles" />Baca foto struk<input type="file" name="struk" accept="image/*,application/pdf" class="sr-only" @change="$el.form.submit()"></label></form>
        @endif
        @if (isset(\App\Support\Pengimpor::JENIS[$jenis]))<a href="/impor?jenis={{ $jenis }}" class="tbl"><x-ikon n="upload" />Impor</a>@endif
        <a href="/dokumen/baru/{{ $jenis }}" class="tbl tbl-utama"><x-ikon n="plus" />Buat {{ mb_strtolower($info['label']) }}</a>
    @endif
</x-kepala>
@if ($ringkas)<x-ringkas :isi="array_map(fn ($r) => [$r[0], $r[1], $r[2], $r[0] === 'Lewat jatuh tempo' && $r[1] ? 'text-merah' : ''], $ringkas)" />@endif
<div class="lembar" x-data="{ pilih: [] }">
    <form class="tanpa-cetak flex flex-wrap items-center gap-2 border-b border-garis2 p-3">
        <input name="q" value="{{ request('q') }}" class="isian max-w-xs" placeholder="Nomor, kontak, atau referensi" aria-label="Cari">
        <select name="status" class="isian w-auto" aria-label="Status" onchange="this.form.submit()"><option value="">Semua status</option>@foreach (['terbuka' => 'Terbuka', 'lewat' => 'Lewat jatuh tempo', 'lunas' => 'Lunas', 'selesai' => 'Selesai', 'draf' => 'Draf', 'menunggu' => 'Menunggu persetujuan', 'batal' => 'Batal'] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>
        <input type="date" name="dari" value="{{ request('dari') }}" class="isian w-auto" aria-label="Dari tanggal"><input type="date" name="sampai" value="{{ request('sampai') }}" class="isian w-auto" aria-label="Sampai tanggal">
        <button class="tbl">Saring</button>
    </form>
    @if ($data->isEmpty())
        <x-kosong ikon="receipt-text" :judul="request()->hasAny(['q', 'status', 'dari']) ? 'Tidak ada yang cocok' : 'Belum ada '.mb_strtolower($info['label'])">{{ request()->hasAny(['q', 'status', 'dari']) ? 'Longgarkan saringannya.' : 'Yang Anda buat akan tampil di sini.' }}</x-kosong>
    @else
        <form method="post" action="/dokumen/massal" x-ref="massal" target="_blank" data-ulang="1">
            @csrf
            <div x-show="pilih.length" x-cloak class="flex items-center gap-2 border-b border-garis2 bg-aksenmuda px-3 py-2"><span class="font-semibold" x-text="pilih.length + ' dipilih'"></span><button name="aksi" value="cetak" class="tbl tbl-kecil"><x-ikon n="printer" />Cetak</button><button name="aksi" value="sahkan" class="tbl tbl-kecil" @click="$refs.massal.target = '_self'"><x-ikon n="check" />Catat yang masih draf</button></div>
            <div class="bungkus-lajur"><table class="lajur">
                <thead><tr><th class="w-8"><input type="checkbox" class="centang" aria-label="Pilih semua" @change="pilih = $el.checked ? {{ Js::from($data->pluck('id')->map(fn ($i) => (string) $i)) }} : []"></th><th>Tanggal</th><th>Nomor</th><th>{{ $info['sisi'] === 'jual' ? 'Pelanggan' : 'Pemasok' }}</th>@if (in_array($jenis, ['faktur_jual', 'faktur_beli', 'biaya', 'penawaran']))<th>{{ $jenis === 'penawaran' ? 'Berlaku sampai' : 'Jatuh tempo' }}</th>@endif<th>Status</th><th class="kanan">Total</th>@if ($ringkas)<th class="kanan">Sisa</th>@endif</tr></thead>
                <tbody>
                    @foreach ($data as $d)
                        <tr>
                            <td><input type="checkbox" class="centang" name="id[]" value="{{ $d->id }}" x-model="pilih" aria-label="Pilih {{ $d->nomor }}"></td>
                            <td class="whitespace-nowrap">{{ $d->tanggal->translatedFormat('j M Y') }}</td>
                            <td class="whitespace-nowrap"><a class="font-semibold" href="/dokumen/{{ $d->id }}">{{ $d->nomor }}</a></td>
                            <td class="max-w-64 truncate">{{ $d->namaKontak() }}</td>
                            @if (in_array($jenis, ['faktur_jual', 'faktur_beli', 'biaya', 'penawaran']))<td class="whitespace-nowrap">{{ $d->jatuh_tempo?->translatedFormat('j M Y') }}</td>@endif
                            <td><span class="cap cap-{{ $d->warnaStatus() }}">{{ $d->labelStatus() }}</span></td>
                            <td class="kanan">{{ Uang::rp($d->total, $d->mata_uang) }}</td>
                            @if ($ringkas)<td class="kanan">{{ in_array($d->status, Dokumen::TERBUKA) ? Uang::rp($d->sisa(), $d->mata_uang) : '' }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        </form>
    @endif
</div>
<x-halaman :data="$data" />
@endsection
