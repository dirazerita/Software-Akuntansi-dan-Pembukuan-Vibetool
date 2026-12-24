@extends('layouts.app', ['judul' => 'Bayar banyak faktur'])
@php use App\Akuntansi\Uang; @endphp
@section('isi')
<x-kepala judul="Bayar banyak faktur" sub="Setiap pemasok mendapat satu catatan pembayaran." :kembali="['/pembayaran', 'Pembayaran']" />
@if ($tagihan->isEmpty())<div class="lembar"><x-kosong ikon="circle-check" judul="Tidak ada yang perlu dibayar">Semua faktur pemasok sudah lunas.</x-kosong></div>
@else
<form method="post" action="/bayar/massal" x-data="{ pilih: [], n: {{ Js::from($tagihan->mapWithKeys(fn ($d) => [$d->id => $d->sisa() / 100])) }} }">
    @csrf
    <div class="lembar bungkus-lajur"><table class="lajur"><thead><tr><th class="w-8"></th><th>Pemasok</th><th>Nomor</th><th>Jatuh tempo</th><th class="kanan">Sisa</th></tr></thead><tbody>
        @foreach ($tagihan as $d)<tr><td><input type="checkbox" class="centang" name="pilih[]" value="{{ $d->id }}" x-model="pilih" aria-label="Pilih {{ $d->nomor }}"></td><td class="font-medium">{{ $d->namaKontak() }}</td><td><a href="/dokumen/{{ $d->id }}" target="_blank">{{ $d->nomor }}</a></td><td class="{{ $d->jatuh_tempo?->lt(today()) ? 'text-merah' : '' }}">{{ $d->jatuh_tempo?->translatedFormat('j M Y') }}</td><td class="kanan">{{ Uang::rp($d->sisa()) }}</td></tr>@endforeach
    </tbody></table></div>
    <div class="lembar mt-4 flex flex-wrap items-end gap-4 p-4"><x-isian nama="tanggal" label="Tanggal" tipe="date" :nilai="today()->toDateString()" wajib /><x-pilihan nama="akun_kas_id" label="Keluar dari" :dari="$kas" wajib /><p class="ml-auto text-lg">Total <span class="angka text-2xl font-bold" x-text="'Rp' + Angka.tulis(pilih.reduce((s, i) => s + n[i], 0))"></span></p><button class="tbl tbl-utama" :disabled="!pilih.length">Bayar semua yang dicentang</button></div>
</form>
@endif
@endsection
