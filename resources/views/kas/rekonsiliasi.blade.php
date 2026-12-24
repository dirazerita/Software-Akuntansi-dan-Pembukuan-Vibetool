@extends('layouts.app', ['judul' => 'Rekonsiliasi '.$a->nama])
@php use App\Akuntansi\Uang; @endphp
@section('isi')
<x-kepala :judul="'Rekonsiliasi '.$a->nama" sub="Centang transaksi yang ada di rekening koran sampai selisihnya nol." :kembali="['/kas/'.$a->id.'/mutasi', 'Mutasi']" />
<form class="lembar mb-4 flex flex-wrap items-end gap-3 p-4"><x-isian nama="tanggal" label="Sampai tanggal rekening koran" tipe="date" :nilai="$tanggal" /><button class="tbl">Tampilkan</button></form>
<form method="post" action="/kas/{{ $a->id }}/rekonsiliasi" x-data="{ pilih: {{ Js::from($baris->whereIn('id', $cocok)->pluck('id')->map(fn ($i) => (string) $i)->values()) }}, n: {{ Js::from($baris->mapWithKeys(fn ($b) => [$b->id => ($b->debit - $b->kredit) / 100])) }}, bank: '{{ old('saldo_bank') }}', awal: {{ $sudah / 100 }}, get jumlah() { return this.awal + this.pilih.reduce((s, i) => s + (this.n[i] || 0), 0) }, get beda() { return Math.round((Angka.baca(this.bank) - this.jumlah) * 100) / 100 } }">
    @csrf<input type="hidden" name="tanggal" value="{{ $tanggal }}">
    <div class="lembar bungkus-lajur"><table class="lajur"><thead><tr><th class="w-8"><input type="checkbox" class="centang" aria-label="Pilih semua" @change="pilih = $el.checked ? Object.keys(n) : []"></th><th>Tanggal</th><th>Keterangan</th><th class="kanan">Masuk</th><th class="kanan">Keluar</th></tr></thead><tbody>
        <tr class="baris-sub"><td></td><td colspan="2">Sudah dicocokkan sebelumnya</td><td class="kanan" colspan="2">{{ Uang::tulis($sudah) }}</td></tr>
        @forelse ($baris as $b)<tr><td><input type="checkbox" class="centang" name="pilih[]" value="{{ $b->id }}" x-model="pilih" aria-label="{{ $b->jurnal->nomor }}"></td><td class="whitespace-nowrap">{{ $b->tanggal->translatedFormat('j M Y') }}</td><td><a href="/jurnal/{{ $b->jurnal_id }}" target="_blank">{{ $b->jurnal->nomor }}</a> <span class="text-tinta2">{{ $b->jurnal->keterangan }}</span></td><td class="kanan">{{ $b->debit ? Uang::tulis($b->debit) : '' }}</td><td class="kanan">{{ $b->kredit ? Uang::tulis($b->kredit) : '' }}</td></tr>
        @empty<tr><td colspan="5" class="text-center text-tinta2">Semua transaksi sampai tanggal ini sudah dicocokkan.</td></tr>@endforelse
    </tbody></table></div>
    <div class="sticky bottom-0 mt-4 flex flex-wrap items-end gap-6 rounded-md border border-garis bg-lembar p-4 shadow-lg">
        <div><label class="label" for="bank">Saldo di rekening koran</label><input id="bank" name="saldo_bank" class="isian w-48" x-angka x-model="bank" required></div>
        <p><span class="block text-sm text-tinta2">Yang dicentang</span><span class="angka text-lg font-semibold" x-text="Angka.tulis(jumlah)"></span></p>
        <p><span class="block text-sm text-tinta2">Selisih</span><span class="angka text-lg font-bold" :class="beda ? 'text-merah' : 'text-aksen2'" x-text="Angka.tulis(beda)"></span></p>
        <button class="tbl tbl-utama ml-auto" :disabled="beda !== 0 || bank === ''">Simpan rekonsiliasi</button>
    </div>
</form>
@endsection
