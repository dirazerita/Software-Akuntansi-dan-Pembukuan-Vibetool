@extends('layouts.app', ['judul' => $i['judul']])
@php
    use App\Support\Ekspor;
    $p = $i['saringan']; $pakaiAwal = ! in_array($k, ['neraca', 'umur_piutang', 'umur_utang', 'nilai_stok', 'stok_minimum', 'kedaluwarsa', 'proyeksi_kas', 'neraca_konsolidasi', 'aset', 'pesanan_jual', 'pesanan_beli', 'konsinyasi']);
    $q = array_filter(request()->except(['unduh', 'page']), fn ($x) => $x !== null && $x !== '');
    $h = today(); $awalTahun = $usaha->awalTahunBuku($h);
    $cepat = ['Bulan ini' => [$h->copy()->startOfMonth(), $h->copy()->endOfMonth()], 'Bulan lalu' => [$h->copy()->subMonthNoOverflow()->startOfMonth(), $h->copy()->subMonthNoOverflow()->endOfMonth()], 'Tahun ini' => [$awalTahun, $h], 'Tahun lalu' => [$awalTahun->copy()->subYear(), $awalTahun->copy()->subDay()]];
@endphp
@section('isi')
<x-kepala :judul="$t->judul" :sub="$t->sub" :kembali="['/laporan', 'Laporan']">
    @foreach (['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'] as $u => $l)<a class="tbl" href="/laporan/{{ $k }}?{{ http_build_query($q + ['unduh' => $u]) }}" @if ($u === 'pdf') target="_blank" @endif><x-ikon n="download" />{{ $l }}</a>@endforeach
    <button type="button" class="tbl tbl-ikon" onclick="print()" aria-label="Cetak"><x-ikon n="printer" /></button>
</x-kepala>
@if ($k === 'rakitan')@include('laporan.rakit')@else
<form class="lembar tanpa-cetak mb-4 p-3" x-data>
    <div class="flex flex-wrap items-end gap-3">
        @if ($pakaiAwal)<label class="label mb-0">Dari<input type="date" name="dari" value="{{ $s->dari->toDateString() }}" class="isian"></label>@endif
        <label class="label mb-0">{{ $pakaiAwal ? 'Sampai' : 'Per tanggal' }}<input type="date" name="sampai" value="{{ $s->sampai->toDateString() }}" class="isian"></label>
        @if (in_array('banding', $p))<label class="label mb-0">Bandingkan<select name="banding" class="isian"><option value="">Tidak</option><option value="periode" @selected($s->get('banding') === 'periode')>Periode sebelumnya</option><option value="tahun" @selected($s->get('banding') === 'tahun')>Tahun sebelumnya</option></select></label><label class="label mb-0 w-20">Sebanyak<input type="number" min="1" max="12" name="jumlah_banding" value="{{ $s->get('jumlah_banding', 1) }}" class="isian"></label>@endif
        @if (in_array('basis', $p))<label class="label mb-0">Basis<select name="basis" class="isian"><option value="">Akrual</option><option value="kas" @selected($s->get('basis') === 'kas')>Kas</option></select></label>@endif
        @if (in_array('pilih_dimensi', $p))<label class="label mb-0">Dibagi per<select name="dimensi" class="isian">@foreach (['departemen' => 'Departemen', 'proyek' => 'Proyek', 'cabang' => 'Cabang'] as $a => $v)<option value="{{ $a }}" @selected($s->get('dimensi') === $a)>{{ $v }}</option>@endforeach</select></label>@endif
        @if (in_array('sisi', $p))<label class="label mb-0">Sisi<select name="sisi" class="isian"><option value="jual">Piutang</option><option value="beli" @selected($s->get('sisi') === 'beli')>Utang</option></select></label>@endif
        @foreach (['akun' => 'Akun', 'kontak' => 'Kontak', 'produk' => 'Barang', 'gudang' => 'Gudang', 'kategori' => 'Kategori', 'sales' => 'Tenaga penjual', 'anggaran' => 'Anggaran'] as $x => $l)@if (in_array($x, $p))<label class="label mb-0 max-w-64">{{ $l }}<select name="{{ $x }}_id" class="isian"><option value="">Semua</option>@foreach ($pilihan[$x] as $a => $v)<option value="{{ $a }}" @selected((string) $s->get($x.'_id') === (string) $a)>{{ $v }}</option>@endforeach</select></label>@endif @endforeach
        @if (in_array('jenis_jurnal', $p))<label class="label mb-0">Jenis<select name="jenis" class="isian"><option value="">Semua</option>@foreach ($pilihan['jenis'] as $a => $v)<option value="{{ $a }}" @selected($s->get('jenis') === $a)>{{ $v }}</option>@endforeach</select></label>@endif
        @foreach (['departemen', 'proyek', 'cabang'] as $x)@if ((in_array('dimensi', $p) || $x === 'proyek' && in_array('proyek', $p)) && $dimensi[$x]->isNotEmpty())<label class="label mb-0 max-w-52">{{ ucfirst($x) }}<select name="{{ $x }}_id" class="isian"><option value="">Semua</option>@foreach ($dimensi[$x] as $a => $v)<option value="{{ $a }}" @selected((string) $s->get($x.'_id') === (string) $a)>{{ $v }}</option>@endforeach</select></label>@endif @endforeach
        <button class="tbl tbl-utama">Tampilkan</button>
    </div>
    <div class="mt-3 flex flex-wrap gap-2">@foreach ($cepat as $l => [$a, $b])<a class="tbl tbl-kecil" href="?{{ http_build_query(['dari' => $a->toDateString(), 'sampai' => $b->toDateString()] + $q) }}">{{ $l }}</a>@endforeach</div>
</form>
@endif
@if ($t->grafik)<div class="lembar mb-4 p-4"><x-grafik :g="$t->grafik" :judul="$t->judul" /></div>@endif
<div class="lembar">
    @if ($t->kosong())<x-kosong ikon="chart-column" judul="Belum ada data">Tidak ada transaksi yang cocok dengan saringan ini.</x-kosong>
    @else<div class="bungkus-lajur"><table class="lajur"><thead><tr>@foreach ($t->kolom as [$l, $tp])<th class="{{ Ekspor::kanan($tp) ? 'kanan' : '' }}">{{ $l }}</th>@endforeach</tr></thead><tbody>
        @foreach ($t->baris as $b)
            <tr class="{{ ['judul' => 'baris-judul', 'sub' => 'baris-sub', 'total' => 'baris-total'][$b['jenis']] ?? '' }}">
                @foreach ($t->kolom as $n => [$l, $tp])@php $v = $b['sel'][$n] ?? null; $teks = Ekspor::sel($v, $tp); @endphp<td class="{{ Ekspor::kanan($tp) ? 'kanan' : '' }}" @if (! $n && $b['level']) style="padding-left:{{ .85 + $b['level'] * 1.25 }}rem" @endif>@if (! $n && $b['url'])<a href="{{ $b['url'] }}">{{ $teks }}</a>@else{{ $teks }}@endif</td>@endforeach
            </tr>
        @endforeach
    </tbody></table></div>@endif
</div>
@foreach ($t->catatan as $c)<p class="mt-3 max-w-[75ch] text-sm whitespace-pre-line text-tinta2">{{ $c }}</p>@endforeach
@if (\App\Akuntansi\Konteks::boleh('laporan.lihat'))<details class="lembar tanpa-cetak mt-4"><summary class="cursor-pointer px-4 py-3 font-semibold">Simpan atau jadwalkan laporan ini</summary><form method="post" action="/laporan/{{ $k }}/simpan" class="flex flex-wrap items-end gap-3 border-t border-garis2 p-4">@csrf<input type="hidden" name="saringan" value="{{ json_encode($q) }}"><x-isian nama="nama" label="Nama" :nilai="$tersimpan?->nama ?? $t->judul" wajib /><x-pilihan nama="jadwal" label="Kirim lewat email" :nilai="$tersimpan?->jadwal" :dari="['harian' => 'Setiap hari', 'mingguan' => 'Setiap minggu', 'bulanan' => 'Setiap bulan']" kosong="Tidak dikirim" /><x-isian nama="penerima" label="Email penerima" :nilai="$tersimpan?->penerima" petunjuk="{{ \App\Support\Penerima::surelSiap() ? 'Pisahkan dengan koma' : 'Belum aktif: SMTP belum diatur di server' }}" />@if ($tersimpan && \App\Akuntansi\Konteks::boleh('laporan.buat'))<button class="tbl tbl-utama" name="timpa" value="{{ $tersimpan->id }}">Perbarui "{{ $tersimpan->nama }}"</button><button class="tbl">Simpan sebagai baru</button>@else<button class="tbl">Simpan laporan</button>@endif</form></details>@endif
@endsection
