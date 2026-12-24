@extends('layouts.app', ['judul' => 'Beranda'])
@php use App\Akuntansi\Uang; @endphp
@section('isi')
<x-kepala :judul="'Halo, '.explode(' ', auth()->user()->name)[0]" :sub="today()->translatedFormat('l, j F Y')">
    @if (\App\Akuntansi\Konteks::boleh('penjualan.buat'))<a href="/dokumen/baru/faktur_jual" class="tbl tbl-utama"><x-ikon n="plus" />Faktur penjualan</a>@endif
    @if (\App\Akuntansi\Konteks::boleh('pembelian.buat'))<a href="/dokumen/baru/biaya" class="tbl"><x-ikon n="plus" />Biaya</a>@endif
</x-kepala>
@if ($langkah)
    <section class="lembar mb-4">
        <h2 class="lembar-kepala">Menyiapkan buku</h2>
        <ol class="divide-y divide-garis2">
            @foreach ($langkah as $i => [$teks, $url, $sudah])
                <li><a href="{{ $url }}" class="flex items-center gap-3 px-4 py-2.5 hover:bg-lembar2">@if ($sudah)<x-ikon n="circle-check" class="h-5 w-5 text-aksen" />@else<span class="grid h-5 w-5 place-items-center rounded-full border border-tinta3 text-xs font-bold">{{ $i + 1 }}</span>@endif<span class="{{ $sudah ? 'text-tinta3 line-through' : 'font-medium' }}">{{ $teks }}</span><span class="sr-only">{{ $sudah ? 'selesai' : 'belum' }}</span></a></li>
            @endforeach
        </ol>
    </section>
@endif
@if ($setuju->isNotEmpty())
    <section class="lembar mb-4 border-sorot!">
        <h2 class="lembar-kepala">Menunggu persetujuan Anda</h2>
        @foreach ($setuju as $d)<a href="/dokumen/{{ $d->id }}" class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-2.5 last:border-0 hover:bg-lembar2"><span>{{ $d->info('label') }} {{ $d->nomor }}, {{ $d->namaKontak() }}</span><x-uang :n="$d->total" :mata="$d->mata_uang" class="font-semibold" /></a>@endforeach
    </section>
@endif
<div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]">
    <div class="space-y-4">
        @if ($grafik)
            <section class="lembar">
                <h2 class="lembar-kepala"><span>Pendapatan dan beban, 6 bulan</span><a href="/laporan/laba_rugi_bulanan" class="tautan text-sm">Laba rugi per bulan</a></h2>
                <div class="p-4">
                    @php $bl = end($grafik); $laba = $bl['masuk'] - $bl['keluar']; @endphp
                    <p class="mb-4 text-tinta2">{{ $laba < 0 ? 'Rugi' : 'Laba' }} bulan ini <x-uang :n="abs($laba)" class="ml-1 text-xl font-semibold text-tinta" /></p>
                    <x-grafik judul="Pendapatan dan beban enam bulan terakhir" :g="['jenis' => 'batang', 'label' => array_column($grafik, 'label'), 'seri' => ['Pendapatan' => array_column($grafik, 'masuk'), 'Beban' => array_column($grafik, 'keluar')]]" />
                </div>
            </section>
        @endif
        <section class="grid gap-4 md:grid-cols-2">
            @foreach ([['Akan diterima', $piutang, 'faktur_jual', $tempo, 'terima', 'Belum ada faktur yang terbuka.'], ['Harus dibayar', $utang, 'faktur_beli', $bayarSegera, 'bayar', 'Tidak ada yang jatuh tempo dalam 14 hari.']] as [$j, $n, $jenis, $daftar, $arah, $sepi])
                @if ($n)
                    <div class="lembar">
                        <h2 class="lembar-kepala"><span>{{ $j }}</span><a href="/dokumen/daftar/{{ $jenis }}?status=terbuka" class="angka text-lg hover:text-aksen">{{ Uang::rp($n[0]) }}</a></h2>
                        @if ($n[1])<p class="border-b border-garis2 px-4 py-2 text-sm font-semibold text-merah"><a href="/dokumen/daftar/{{ $jenis }}?status=lewat" class="hover:underline">{{ Uang::rp($n[1]) }} sudah lewat jatuh tempo</a></p>@endif
                        @forelse ($daftar as $d)
                            <a href="/dokumen/{{ $d->id }}" class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-2 last:border-0 hover:bg-lembar2"><span class="min-w-0"><span class="block truncate font-medium">{{ $d->namaKontak() }}</span><span class="block text-sm {{ $d->jatuh_tempo->lt(today()) ? 'text-merah' : 'text-tinta2' }}">{{ $d->jatuh_tempo->translatedFormat('j M') }}, {{ $d->nomor }}</span></span><x-uang :n="$d->sisa()" :mata="$d->mata_uang" /></a>
                        @empty<p class="px-4 py-4 text-tinta2">{{ $sepi }}</p>@endforelse
                    </div>
                @endif
            @endforeach
        </section>
    </div>
    <div class="space-y-4">
        @if ($kas)
            <section class="lembar">
                <h2 class="lembar-kepala"><span>Kas dan bank</span><span class="angka text-lg">{{ Uang::rp($kas->sum(1)) }}</span></h2>
                @foreach ($kas as [$a, $n])<a href="/kas/{{ $a->id }}/mutasi" class="flex justify-between gap-3 border-b border-garis2 px-4 py-2 last:border-0 hover:bg-lembar2"><span class="truncate">{{ $a->nama }}</span><x-uang :n="$n" /></a>@endforeach
                @if ($giro)<a href="/giro" class="block border-t border-garis2 px-4 py-2 text-sm font-medium text-kuning hover:underline">{{ $giro }} giro jatuh tempo dalam 7 hari</a>@endif
            </section>
        @endif
        @if ($stok)
            <section class="lembar">
                <h2 class="lembar-kepala"><span>Stok menipis</span><a href="/laporan/stok_minimum" class="tautan text-sm">Pesan ulang</a></h2>
                @foreach ($stok as [$p, $datang])<a href="/produk/{{ $p->id }}" class="flex justify-between gap-3 border-b border-garis2 px-4 py-2 last:border-0 hover:bg-lembar2"><span class="truncate">{{ $p->namaLengkap() }}</span><span class="angka">{{ Uang::tulisQty($p->stok) }} {{ $p->satuan }}</span></a>@endforeach
            </section>
        @endif
        @if ($tindak->isNotEmpty())
            <section class="lembar">
                <h2 class="lembar-kepala">Tindak lanjut hari ini</h2>
                @foreach ($tindak as $t)<a href="/kontak/{{ $t->kontak_id }}" class="block border-b border-garis2 px-4 py-2 last:border-0 hover:bg-lembar2"><span class="block font-medium">{{ $t->kontak?->nama }}</span><span class="block truncate text-sm text-tinta2">{{ $t->isi }}</span></a>@endforeach
            </section>
        @endif
    </div>
</div>
@endsection
