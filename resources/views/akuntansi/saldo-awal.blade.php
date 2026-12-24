@extends('layouts.app', ['judul' => 'Saldo awal'])
@php use App\Akuntansi\Uang; $boleh = \App\Akuntansi\Konteks::boleh('akuntansi.buat'); @endphp
@section('isi')
<x-kepala judul="Saldo awal" sub="Isi saldo buku lama pada satu tanggal, biasanya hari terakhir sebelum memakai aplikasi ini."><a href="/impor?jenis=saldo_awal" class="tbl"><x-ikon n="upload" />Impor dari Excel</a></x-kepala>
<div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
    <form method="post" action="/saldo-awal" class="lembar" x-data="{ s: {}, tanda: {{ Js::from($akun->mapWithKeys(fn ($a) => [$a->id => $a->normalDebit() ? 1 : -1])) }}, mulai: {{ Js::from($isi->map(fn ($n) => $n / 100)) }}, get beda() { return Object.entries(this.tanda).reduce((t, [i, k]) => t + k * (this.s[i] !== undefined ? this.s[i] : (this.mulai[i] || 0) * k), 0) } }">@csrf
        <div class="lembar-kepala"><h2>Saldo per akun</h2><x-isian nama="tanggal" tipe="date" :nilai="$tanggal->toDateString()" wajib aria-label="Per tanggal" /></div>
        <div class="bungkus-lajur"><table class="lajur"><tbody>
            @foreach ($akun->groupBy('tipe') as $t => $g)
                <tr class="baris-judul"><td colspan="2">{{ \App\Models\Akun::TIPE[$t][0] }}</td></tr>
                @foreach ($g as $a)@php $n = (int) ($isi[$a->id] ?? 0) * ($a->normalDebit() ? 1 : -1); @endphp<tr><td>{{ $a->namaLengkap() }}</td><td class="w-52"><input class="isian" name="saldo[{{ $a->id }}]" x-angka value="{{ $n ? Uang::tulis($n) : '' }}" @input="s[{{ $a->id }}] = Angka.baca($el.value)" aria-label="{{ $a->nama }}" @disabled(! $boleh)></td></tr>@endforeach
            @endforeach
        </tbody></table></div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-garis2 p-4"><p class="text-sm text-tinta2">Selisih yang masuk ke akun penyeimbang: <span class="angka font-semibold" x-text="Angka.tulis(beda)"></span></p>@if ($boleh)<button class="tbl tbl-utama">Simpan saldo awal</button>@endif</div>
    </form>
    <section class="lembar"><h2 class="lembar-kepala">Piutang dan utang lama</h2><p class="px-4 pt-3 text-sm text-tinta2">Catat per faktur supaya bisa ditagih dan dilunasi satu per satu. Stok awal diisi di masing-masing produk.</p>
        @if ($boleh)<form method="post" action="/saldo-awal/faktur" class="grid gap-3 p-4 sm:grid-cols-2">@csrf<x-pilihan nama="jenis" label="Jenis" :dari="['faktur_jual' => 'Piutang, pelanggan belum bayar', 'faktur_beli' => 'Utang, kita belum bayar']" wajib lebar="sm:col-span-2" /><x-cari nama="kontak_id" label="Kontak" :daftar="$kontak" wajib lebar="sm:col-span-2" /><x-isian nama="nomor" label="Nomor faktur" /><x-isian nama="jumlah" label="Sisa tagihan" tipe="uang" wajib /><x-isian nama="tanggal" label="Tanggal faktur" tipe="date" :nilai="$tanggal->toDateString()" wajib /><x-isian nama="jatuh_tempo" label="Jatuh tempo" tipe="date" /><button class="tbl tbl-utama w-fit">Tambah faktur lama</button></form>@endif
        @foreach ($faktur as $f)<a href="/dokumen/{{ $f->id }}" class="flex justify-between gap-3 border-t border-garis2 px-4 py-2 hover:bg-lembar2"><span>{{ $f->nomor }}<span class="block text-sm text-tinta2">{{ $f->jenis === 'faktur_jual' ? 'Piutang' : 'Utang' }} {{ $f->namaKontak() }}</span></span><x-uang :n="$f->total" /></a>@endforeach
    </section>
</div>
@endsection
