@extends('layouts.dasar')
@php
    use App\Akuntansi\Konteks;
    $b = fn (string $i) => Konteks::boleh($i);
    $di = fn (string ...$p) => request()->is(...$p);
    $sederhana = $usaha->setelan('mode_sederhana');
    $dok = fn (string $j) => ["/dokumen/daftar/{$j}", \App\Models\Dokumen::JENIS[$j]['label'], null, $di("dokumen/daftar/{$j}", "dokumen/baru/{$j}") || ($jenisMenu ?? '') === $j];
    $grup = array_filter([
        [null, 'house', array_filter([
            ['/', 'Beranda', 'house', $di('/')],
            $b('kas.buat') ? ['/catat', 'Catat cepat', 'hand-coins', $di('catat*')] : null,
            $b('klaim.buat') ? ['/klaim', 'Klaim biaya', 'wallet', $di('klaim')] : null,
            $b('penjualan.buat') ? ['/kasir', 'Kasir', 'scan-barcode', $di('kasir')] : null,
        ])],
        $b('penjualan.lihat') ? ['Penjualan', 'receipt-text', array_filter([$dok('faktur_jual'), $dok('penawaran'), ...($sederhana ? [] : [$dok('pesanan_jual'), $dok('surat_jalan')]), $dok('retur_jual'), ['/toko', 'Pesanan toko daring', null, $di('toko*')], $sederhana ? null : ['/data/target', 'Target penjualan', null, $di('data/target*')]])] : null,
        $b('pembelian.lihat') ? ['Pembelian', 'shopping-cart', array_filter([$dok('biaya'), $dok('faktur_beli'), ...($sederhana ? [] : [$dok('permintaan_beli'), $dok('permintaan_harga'), $dok('pesanan_beli'), $dok('penerimaan')]), $dok('retur_beli')])] : null,
        $b('kas.lihat') ? ['Kas dan bank', 'landmark', array_filter([['/kas', 'Saldo dan mutasi', null, $di('kas', 'kas/*')], ['/pembayaran', 'Pembayaran', null, $di('pembayaran*', 'bayar/*')], $dok('kas_masuk'), $sederhana ? null : ['/giro', 'Giro', null, $di('giro')], $sederhana ? null : ['/data/aturan-bank', 'Aturan mutasi', null, $di('data/aturan-bank*')]])] : null,
        $b('persediaan.lihat') ? ['Produk dan stok', 'package', array_filter([['/produk', 'Produk dan jasa', null, $di('produk*')], ['/gerak-stok', 'Gerak stok', null, $di('gerak-stok*')], ['/data/gudang', 'Gudang', null, $di('data/gudang*')], ['/data/kategori', 'Kategori', null, $di('data/kategori*')], ['/data/level-harga', 'Level harga', null, $di('data/level-harga*')]])] : null,
        $b('kontak.lihat') ? ['Kontak', 'contact', [['/data/kontak', 'Pelanggan dan pemasok', null, $di('data/kontak*', 'kontak/*')], ['/peluang', 'Peluang penjualan', null, $di('peluang*')]]] : null,
        $b('proyek.lihat') && ! $sederhana ? ['Proyek', 'folder-kanban', [['/data/proyek', 'Daftar proyek', null, $di('data/proyek*', 'proyek/*')]]] : null,
        $b('akuntansi.lihat') ? ['Akuntansi', 'scale', array_filter([['/akun', 'Bagan akun', null, $di('akun', 'data/akun*')], ['/jurnal', 'Jurnal', null, $di('jurnal*')], ['/berulang', 'Transaksi berulang', null, $di('berulang*')], $sederhana ? null : ['/amortisasi', 'Biaya dan pendapatan di muka', null, $di('amortisasi')], $sederhana ? null : ['/anggaran', 'Anggaran', null, $di('anggaran*')], ['/saldo-awal', 'Saldo awal', null, $di('saldo-awal')], ['/tutup-buku', 'Tutup buku', null, $di('tutup-buku', 'periksa')], $sederhana ? null : ['/data/kurs', 'Kurs', null, $di('data/kurs*')]])] : null,
        $b('aset.lihat') ? ['Aset dan pinjaman', 'building-2', [['/aset', 'Aset tetap', null, $di('aset*')], ['/pinjaman', 'Pinjaman', null, $di('pinjaman*')]]] : null,
        $b('gaji.lihat') ? ['Gaji', 'users', [['/gaji', 'Penggajian', null, $di('gaji*')], ['/data/karyawan', 'Karyawan', null, $di('data/karyawan*', 'karyawan/*')], ['/absensi', 'Absensi', null, $di('absensi')], ['/kasbon', 'Kasbon', null, $di('kasbon')], ['/data/komponen-gaji', 'Komponen gaji', null, $di('data/komponen-gaji*')]]] : null,
        $b('pajak.lihat') ? ['Pajak', 'percent', [['/pajak', 'Kewajiban pajak', null, $di('pajak')], ['/pajak/kirim', 'Kirim lewat PJAP', null, $di('pajak/kirim')], ['/data/pajak', 'Jenis pajak', null, $di('data/pajak*')], ['/pajak/hitung', 'Kalkulator pajak', null, $di('pajak/hitung')]]] : null,
    ]);
    $bawah = array_filter([['/laporan', 'Laporan', 'chart-column', $di('laporan*')], ['/asisten', 'Asisten', 'bot', $di('asisten*')], $b('pengaturan.lihat') ? ['/pengaturan', 'Pengaturan', 'settings', $di('pengaturan*', 'sambungan*', 'data/cabang*', 'data/departemen*', 'data/kolom-kustom*', 'data/persetujuan*')] : null, ['/panduan', 'Panduan', 'circle-help', $di('panduan')], ['/tentang', 'Tentang', 'info', $di('tentang')]]);
    $kabar = \App\Models\Pemberitahuan::whereNull('dibaca_pada')->untukSaya()->count();
@endphp
@section('badan')
<div x-data="{ menu: false }" class="lg:grid lg:grid-cols-[15.5rem_minmax(0,1fr)]">
    <a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:bg-lembar focus:px-3 focus:py-2">Langsung ke isi</a>
    <div x-show="menu" x-cloak @click="menu = false" class="fixed inset-0 z-30 bg-black/50 lg:hidden"></div>
    <aside :class="menu ? 'translate-x-0' : 'max-lg:-translate-x-full'" class="tanpa-cetak fixed inset-y-0 left-0 z-40 flex w-[15.5rem] flex-col bg-menu text-menuteks transition-transform max-lg:-translate-x-full lg:sticky lg:top-0 lg:h-dvh">
        <div class="flex items-center gap-2.5 px-4 pt-4 pb-3 text-white"><img src="/ikon.svg" alt="" class="h-7 w-7"><span class="font-bold">{{ config('app.name') }}</span></div>
        <nav class="flex-1 overflow-y-auto px-2.5 pb-3 [scrollbar-width:thin]" aria-label="Menu utama">
            @foreach ($grup as [$judulGrup, $ikonGrup, $butir])
                @if ($judulGrup === null)
                    @foreach ($butir as [$url, $label, $ikon, $aktif])<a href="{{ $url }}" class="menu-butir {{ $aktif ? 'menu-aktif' : '' }}" @if ($aktif) aria-current="page" @endif><x-ikon :n="$ikon" />{{ $label }}</a>@endforeach
                @else
                    @php $terbuka = collect($butir)->contains(fn ($x) => $x[3]); @endphp
                    <details class="group" @if ($terbuka) open @endif>
                        <summary class="menu-butir cursor-pointer list-none [&::-webkit-details-marker]:hidden"><x-ikon :n="$ikonGrup" /><span class="flex-1">{{ $judulGrup }}</span><x-ikon n="chevron-right" class="h-4! w-4! opacity-60 transition-transform group-open:rotate-90" /></summary>
                        <div class="mb-1 ml-[1.35rem] border-l border-white/15 pl-1.5">
                            @foreach ($butir as [$url, $label, $ikon, $aktif])<a href="{{ $url }}" class="menu-butir py-1.5! {{ $aktif ? 'menu-aktif' : '' }}" @if ($aktif) aria-current="page" @endif>{{ $label }}</a>@endforeach
                        </div>
                    </details>
                @endif
            @endforeach
            <div class="my-2 border-t border-white/12"></div>
            @foreach ($bawah as [$url, $label, $ikon, $aktif])<a href="{{ $url }}" class="menu-butir {{ $aktif ? 'menu-aktif' : '' }}" @if ($aktif) aria-current="page" @endif><x-ikon :n="$ikon" />{{ $label }}</a>@endforeach
        </nav>
        <x-merek class="border-t border-white/12 px-4 py-3 text-menuteks" />
    </aside>
    <div class="min-w-0">
        <header class="tanpa-cetak sticky top-0 z-20 flex items-center gap-2 border-b border-garis bg-kertas/95 px-4 py-2.5 backdrop-blur lg:px-7">
            <button type="button" class="tbl tbl-ikon flex-none lg:hidden" @click="menu = true" aria-label="Buka menu"><x-ikon n="menu" /></button>
            <details class="relative min-w-0" @click.outside="$el.open = false">
                <summary class="flex min-w-0 cursor-pointer list-none items-center gap-1.5 rounded px-2 py-1.5 font-semibold hover:bg-garis2 [&::-webkit-details-marker]:hidden"><span class="min-w-0 truncate sm:max-w-64">{{ $usaha->nama }}</span>@if ($usaha->contoh)<span class="cap cap-kuning max-sm:hidden">Contoh</span>@endif<x-ikon n="chevron-down" class="h-4 w-4 flex-none text-tinta3" /></summary>
                <div class="lembar absolute left-0 z-30 mt-1 w-72 py-1 shadow-lg">
                    @foreach ($perusahaanSaya as $p)
                        <form method="post" action="/perusahaan/{{ $p->id }}/buka">@csrf<button class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-lembar2">@if ($p->id === $usaha->id)<x-ikon n="check" class="h-4 w-4 text-aksen" />@else<span class="w-4"></span>@endif<span class="truncate">{{ $p->nama }}</span></button></form>
                    @endforeach
                    <a href="/perusahaan/baru" class="mt-1 flex items-center gap-2 border-t border-garis2 px-3 py-2 font-medium text-aksen hover:bg-lembar2"><x-ikon n="plus" class="h-4 w-4" />Tambah perusahaan</a>
                </div>
            </details>
            <form action="/cari" class="ml-auto hidden w-full max-w-xs sm:block" role="search"><div class="relative"><x-ikon n="search" class="absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-tinta3" /><input name="q" value="{{ request()->is('cari') ? request('q') : '' }}" class="isian pl-8" placeholder="Cari nomor, kontak, produk" aria-label="Cari di semua data"></div></form>
            <a href="/cari" class="tbl tbl-ikon ml-auto flex-none sm:hidden" aria-label="Cari"><x-ikon n="search" /></a>
            <button type="button" class="tbl tbl-ikon flex-none" x-data @click="$store.tema.ganti()" :aria-label="$store.tema.gelap ? 'Pakai tampilan terang' : 'Pakai tampilan gelap'"><span class="contents" x-show="!$store.tema.gelap"><x-ikon n="moon" /></span><span class="contents" x-show="$store.tema.gelap" x-cloak><x-ikon n="sun" /></span></button>
            <a href="/pemberitahuan" class="tbl tbl-ikon relative flex-none" aria-label="Pemberitahuan{{ $kabar ? ', '.$kabar.' belum dibaca' : '' }}"><x-ikon n="bell" />@if ($kabar)<span class="absolute -top-1.5 -right-1.5 min-w-5 rounded-full bg-merah px-1 text-center text-xs font-bold text-white">{{ min(99, $kabar) }}</span>@endif</a>
            <details class="relative flex-none" @click.outside="$el.open = false">
                <summary class="tbl tbl-ikon list-none [&::-webkit-details-marker]:hidden" aria-label="Akun saya"><x-ikon n="user-round" /></summary>
                <div class="lembar absolute right-0 z-30 mt-1 w-56 py-1 shadow-lg">
                    <p class="border-b border-garis2 px-3 py-2"><span class="block truncate font-semibold">{{ auth()->user()->name }}</span><span class="block truncate text-sm text-tinta2">{{ $anggota->peran->nama }}</span></p>
                    <a href="/akun-saya" class="flex items-center gap-2 px-3 py-2 hover:bg-lembar2"><x-ikon n="shield-check" class="h-4 w-4" />Akun dan keamanan</a>
                    <form method="post" action="/keluar">@csrf<button class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-lembar2"><x-ikon n="log-out" class="h-4 w-4" />Keluar</button></form>
                </div>
            </details>
        </header>
        <main id="isi" class="px-4 py-5 lg:px-7 lg:py-6">
            <x-pesan />
            @yield('isi')
        </main>
    </div>
</div>
@endsection
