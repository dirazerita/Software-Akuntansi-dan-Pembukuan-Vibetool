@extends('layouts.app', ['judul' => $arah === 'terima' ? 'Terima pembayaran' : 'Bayar pemasok'])
@php use App\Akuntansi\Uang; use App\Models\Pembayaran; $terima = $arah === 'terima';
    $data = $tagihan->map(fn ($d) => ['id' => $d->id, 'nota' => str_starts_with($d->jenis, 'retur'), 'sisa' => $d->sisa() / 100, 'jumlah' => $dok ? ($d->id === $dok->id ? $d->sisa() / 100 : 0) : 0, 'diskon' => 0, 'potongan' => 0, 'potong_id' => '', 'dpp' => $d->dpp / 100, 'total' => $d->total / 100, 'rinci' => false])->values();
@endphp
@section('isi')
<x-kepala :judul="$terima ? 'Terima pembayaran' : 'Bayar pemasok'" :kembali="$dok ? ['/dokumen/'.$dok->id, $dok->nomor] : ['/pembayaran', 'Pembayaran']" />
<div class="lembar mb-4 p-4">
    <form class="max-w-md" x-data @terpilih="$nextTick(() => $el.requestSubmit())"><x-cari nama="kontak" :label="$terima ? 'Pelanggan' : 'Pemasok'" :nilai="$kontak?->id" :teks="$kontak?->nama ?? ''" url="/cari/kontak" />@if (request('mata_uang'))<input type="hidden" name="mata_uang" value="{{ $mata }}">@endif</form>
</div>
@if ($kontak || $dok)
<form method="post" action="/bayar/{{ $arah }}" x-data="{
    t: {{ Js::from($data) }}, metode: '{{ old('metode', 'transfer') }}', admin: '', lebih: '', pajak: {{ Js::from($potong->mapWithKeys(fn ($p) => [$p->id => $p->tarif / 1000000 * $p->dpp_pembilang / $p->dpp_penyebut])) }},
    get neto() { return this.t.reduce((s, x) => s + (x.nota ? -1 : 1) * x.jumlah - (x.nota ? 0 : x.diskon + x.potongan), 0) },
    get kas() { return this.neto + Angka.baca(this.lebih) + ({{ $terima ? -1 : 1 }}) * Angka.baca(this.admin) },
    potong(x) { x.potongan = x.potong_id ? Math.round(x.dpp * (x.total ? x.jumlah / x.total : 1) * this.pajak[x.potong_id]) : 0 },
    bagi(n) { this.t.forEach(x => { if (x.nota) return; x.jumlah = Math.min(x.sisa, Math.max(0, n)); n -= x.jumlah }) },
}">
    @csrf<input type="hidden" name="kontak_id" value="{{ $kontak?->id }}"><input type="hidden" name="mata_uang" value="{{ $mata }}">
    <div class="lembar">
        @if ($tagihan->isEmpty())<x-kosong ikon="receipt-text" judul="Tidak ada tagihan terbuka">Uang yang {{ $terima ? 'diterima' : 'dibayar' }} sekarang bisa disimpan sebagai uang muka di bawah.</x-kosong>
        @else
        <div class="lembar-kepala"><span>Tagihan</span><label class="flex items-center gap-2 text-sm font-medium">Bagi otomatis <input class="isian w-36" x-angka @change="bagi(Angka.baca($el.value))" placeholder="Jumlah uang"></label></div>
        <div class="bungkus-lajur"><table class="lajur">
            <thead><tr><th>Nomor</th><th>Jatuh tempo</th><th class="kanan">Sisa</th><th class="kanan">Dibayar</th><th></th></tr></thead>
            <tbody>
                @foreach ($tagihan as $i => $d)
                    <tr>
                        <td><a class="font-semibold" href="/dokumen/{{ $d->id }}" target="_blank">{{ $d->nomor }}</a>@if (str_starts_with($d->jenis, 'retur')) <span class="cap cap-biru">Nota retur, mengurangi</span>@endif</td>
                        <td class="whitespace-nowrap {{ $d->jatuh_tempo?->lt(today()) ? 'text-merah' : '' }}">{{ $d->jatuh_tempo?->translatedFormat('j M Y') }}</td><td class="kanan">{{ Uang::tulis($d->sisa()) }}</td>
                        <td class="kanan"><input class="isian ml-auto w-36" name="alokasi[{{ $d->id }}][jumlah]" x-angka :value="t[{{ $i }}].jumlah ? Angka.tulis(t[{{ $i }}].jumlah) : ''" @input="t[{{ $i }}].jumlah = Angka.baca($el.value); potong(t[{{ $i }}])" aria-label="Dibayar untuk {{ $d->nomor }}" placeholder="0"></td>
                        <td class="whitespace-nowrap"><button type="button" class="tbl tbl-kecil" @click="t[{{ $i }}].jumlah = t[{{ $i }}].sisa">Penuh</button> @unless (str_starts_with($d->jenis, 'retur'))<button type="button" class="tbl tbl-kecil" @click="t[{{ $i }}].rinci = !t[{{ $i }}].rinci" :aria-expanded="t[{{ $i }}].rinci">Potongan</button>@endunless</td>
                    </tr>
                    <tr x-show="t[{{ $i }}].rinci" x-cloak><td colspan="5" class="bg-lembar2"><div class="flex flex-wrap items-end gap-3">
                        <label class="label">Diskon pembayaran<input class="isian w-36" name="alokasi[{{ $d->id }}][diskon]" x-angka @input="t[{{ $i }}].diskon = Angka.baca($el.value)"></label>
                        <label class="label">PPh yang dipotong<select class="isian" name="alokasi[{{ $d->id }}][potong_id]" x-model="t[{{ $i }}].potong_id" @change="potong(t[{{ $i }}])"><option value="">Tidak ada</option>@foreach ($potong as $p)<option value="{{ $p->id }}">{{ $p->nama }}</option>@endforeach</select></label>
                        <label class="label">Jumlah PPh<input class="isian w-36" name="alokasi[{{ $d->id }}][potongan]" x-angka :value="t[{{ $i }}].potongan ? Angka.tulis(t[{{ $i }}].potongan) : ''" @input="t[{{ $i }}].potongan = Angka.baca($el.value)"></label>
                    </div></td></tr>
                @endforeach
            </tbody>
        </table></div>
        @endif
    </div>
    <div class="lembar mt-4 grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-isian nama="tanggal" label="Tanggal" tipe="date" :nilai="today()->toDateString()" wajib />
        <x-pilihan nama="metode" label="Cara bayar" :dari="collect(Pembayaran::METODE)->except('daring')->when(! $uangMuka, fn ($c) => $c->except('uang_muka'))" wajib x-model="metode" />
        <div x-show="!['uang_muka', 'giro'].includes(metode)"><x-pilihan nama="akun_kas_id" :label="$terima ? 'Masuk ke' : 'Keluar dari'" :dari="$kas" wajib :nilai="App\Akuntansi\Peta::id('bank')" /></div>
        <x-isian nama="referensi" label="Referensi" maxlength="100" petunjuk="Nomor transfer atau bukti" />
        <template x-if="metode === 'giro'"><div class="contents"><x-isian nama="giro_nomor" label="Nomor cek atau giro" /><x-isian nama="giro_bank" label="Bank penerbit" /><x-isian nama="giro_jatuh_tempo" label="Jatuh tempo giro" tipe="date" /></div></template>
        @if ($mata !== $usaha->mata_uang)<x-isian nama="kurs" :label="'Kurs '.$mata" tipe="qty" petunjuk="Kosongkan untuk memakai kurs tersimpan" />@endif
        <div><label class="label" for="admin">Biaya admin bank</label><input id="admin" name="biaya_admin" class="isian" x-angka x-model="admin" placeholder="0"></div>
        @if ($kontak)<div><label class="label" for="lebih">{{ $terima ? 'Uang muka pelanggan' : 'Uang muka ke pemasok' }}</label><input id="lebih" name="uang_muka" class="isian" x-angka x-model="lebih" placeholder="0" value="{{ old('uang_muka') }}"><p class="petunjuk">{{ $uangMuka ? 'Tersimpan sekarang '.Uang::rp($uangMuka) : 'Untuk kelebihan bayar atau DP' }}</p></div>@endif
        <x-isian nama="catatan" label="Catatan" lebar="sm:col-span-2" />
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3"><p class="text-lg">{{ $terima ? 'Uang yang masuk' : 'Uang yang keluar' }} <span class="angka text-2xl font-bold" x-text="'{{ $mata === 'IDR' ? 'Rp' : $mata.' ' }}' + Angka.tulis(kas)"></span></p><button class="tbl tbl-utama">Simpan pembayaran</button></div>
</form>
@endif
@endsection
