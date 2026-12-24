@extends('layouts.app', ['judul' => 'Kasir'])
@php use App\Akuntansi\Uang; @endphp
@section('isi')
<div x-data="kasir({{ Js::from(['akun' => $kas, 'kontak' => $kontak]) }})">
    <x-kepala judul="Kasir" :sub="($hariIni->n ?? 0).' penjualan hari ini, '.Uang::rp((int) ($hariIni->t ?? 0))" />
    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_23rem]">
        <div>
            <div class="mb-3 flex gap-2"><div class="relative flex-1"><x-ikon n="scan-barcode" class="absolute top-1/2 left-3 h-5 w-5 -translate-y-1/2 text-tinta3" /><input x-model="cari" @input.debounce.200ms="muat()" @keydown.enter.prevent="enter()" class="isian pl-10 text-lg" placeholder="Pindai barcode atau ketik nama barang" aria-label="Cari barang" :autofocus="!$store.hp.ada"></div><template x-if="$store.hp.ada"><button type="button" class="tbl" @click="kamera()"><x-ikon n="scan-barcode" />Kamera</button></template></div>
            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 xl:grid-cols-4">
                <template x-for="x in barang" :key="x.id"><button type="button" @click="masuk(x)" class="lembar flex min-h-24 flex-col justify-between p-3 text-left hover:border-aksen"><span class="line-clamp-2 font-medium" x-text="x.nama"></span><span class="mt-2 flex items-end justify-between gap-2"><span class="angka font-bold" x-text="tulis(x.harga_jual)"></span><span class="angka text-xs text-tinta3" x-show="x.stok !== null" x-text="'stok ' + tulisQty(x.stok || 0)"></span></span></button></template>
            </div>
            <p x-show="!barang.length" x-cloak class="py-8 text-center text-tinta2">Barang tidak ditemukan.</p>
        </div>
        <div class="lembar lg:sticky lg:top-20">
            <h2 class="lembar-kepala">Belanjaan</h2>
            <div x-show="selesai" x-cloak class="border-b border-garis2 bg-aksenmuda p-4 text-aksen2"><p class="font-bold">Tersimpan sebagai <span x-text="selesai?.nomor"></span></p><p class="mt-1 text-2xl font-bold">Kembali <span class="angka" x-text="'Rp' + tulis(selesai?.kembali || 0)"></span></p><a :href="selesai?.struk" target="_blank" class="tbl mt-3"><x-ikon n="printer" />Cetak struk</a></div>
            <div class="max-h-[42vh] overflow-auto">
                <template x-for="k in keranjang" :key="k.id"><div class="flex items-center gap-2 border-b border-garis2 px-4 py-2"><span class="min-w-0 flex-1"><span class="block truncate font-medium" x-text="k.nama"></span><span class="angka text-sm text-tinta2" x-text="tulis(k.harga * Angka.baca(k.qty))"></span></span><button type="button" class="tbl tbl-kecil tbl-ikon" @click="ubah(k, -1)" :aria-label="'Kurangi ' + k.nama">-</button><input class="isian w-14 text-center" x-model="k.qty" inputmode="decimal" :aria-label="'Jumlah ' + k.nama"><button type="button" class="tbl tbl-kecil tbl-ikon" @click="ubah(k, 1)" :aria-label="'Tambah ' + k.nama">+</button></div></template>
                <p x-show="!keranjang.length && !selesai" class="px-4 py-8 text-center text-tinta2">Pilih barang di sebelah kiri.</p>
            </div>
            <div class="space-y-3 p-4">
                <div class="flex items-center justify-between gap-3"><label for="diskon">Potongan</label><input id="diskon" class="isian w-36" x-angka x-model="diskon" placeholder="0"></div>
                <div class="flex items-baseline justify-between gap-3 border-t border-tinta pt-2"><span class="font-bold">Total</span><span class="angka text-3xl font-bold" x-text="'Rp' + tulis(total)"></span></div>
                <div><label class="label" for="cara">Dibayar dengan</label><select id="cara" class="isian" x-model="akun">@foreach ($akun as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div><label class="label" for="terima">Uang diterima</label><input id="terima" class="isian text-lg" x-angka x-model="diterima" :placeholder="tulis(total)" @keydown.enter.prevent="bayar()"></div>
                <div class="flex flex-wrap gap-1.5">@foreach ([20000, 50000, 100000, 200000] as $n)<button type="button" class="tbl tbl-kecil angka" @click="diterima = tulis({{ $n }})">{{ number_format($n, 0, ',', '.') }}</button>@endforeach<button type="button" class="tbl tbl-kecil" @click="diterima = tulis(total)">Uang pas</button></div>
                <p class="flex justify-between font-semibold" x-show="Angka.baca(diterima) > 0"><span>Kembali</span><span class="angka" :class="kembali < 0 && 'text-merah'" x-text="tulis(kembali)"></span></p>
                <p x-show="galat" x-cloak class="font-semibold text-merah" role="alert" x-text="galat"></p>
                <button type="button" class="tbl tbl-utama min-h-12! w-full text-lg!" @click="bayar()" :disabled="sibuk || !keranjang.length">Bayar</button>
            </div>
        </div>
    </div>
</div>
@endsection
