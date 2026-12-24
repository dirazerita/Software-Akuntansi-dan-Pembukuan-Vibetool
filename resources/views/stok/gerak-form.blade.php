@extends('layouts.app', ['judul' => \App\Http\Controllers\StokController::GERAK[$jenis]])
@php
    $judul = \App\Http\Controllers\StokController::GERAK[$jenis];
    $ket = ['penyesuaian' => 'Tambah stok dengan angka positif, kurangi dengan angka minus.', 'opname' => 'Isi jumlah hasil hitung fisik. Selisihnya dicatat otomatis.', 'pindah' => 'Nilai barang ikut pindah, tidak ada laba atau rugi.', 'produksi' => 'Bahan berkurang, barang jadi bertambah dengan harga pokok bahan ditambah biaya produksi.', 'bongkar' => 'Barang rakitan dikembalikan menjadi bagian-bagiannya.', 'nilai' => 'Tambahkan ongkos angkut, bea masuk, atau biaya lain ke harga pokok barang.'][$jenis];
    $rakit = in_array($jenis, ['produksi', 'bongkar']);
@endphp
@section('isi')
<x-kepala :judul="$judul" :sub="$ket" :kembali="['/gerak-stok', 'Gerak stok']" />
@if ($jenis === 'opname')<form class="lembar mb-4 flex flex-wrap items-end gap-3 p-4"><x-pilihan nama="gudang" label="Muat semua barang di gudang" :dari="$gudang" :nilai="request('gudang')" wajib /><button class="tbl">Muat lembar hitung</button></form>@endif
@if ($rakit)<form class="lembar mb-4 flex flex-wrap items-end gap-3 p-4"><x-cari nama="produk" label="Barang {{ $jenis === 'produksi' ? 'yang dibuat' : 'yang dibongkar' }}" url="/cari/produk?stok=1" :nilai="$hasil?->id" :teks="$hasil ? $hasil->kode.' '.$hasil->namaLengkap() : ''" lebar="min-w-64 flex-1 max-w-md" wajib /><x-isian nama="qty" label="Jumlah" tipe="qty" :nilai="$n" wajib lebar="w-32" /><button class="tbl">Muat resep</button></form>@endif
@if (! $rakit || $hasil)
<form method="post" action="/gerak-stok/baru/{{ $jenis }}" x-data="{ b: {{ Js::from(array_map(fn ($x) => $x + ['kunci' => $x['produk_id'], 'nilai' => '', 'batch' => '', 'kedaluwarsa' => '', 'seri' => ''], $baris) ?: [['kunci' => 1, 'produk_id' => '', 'label' => '', 'qty' => '', 'nilai' => '', 'lacak' => 'tidak', 'satuan' => '', 'batch' => '', 'kedaluwarsa' => '', 'seri' => '']]) }}, tambah() { this.b.push({ kunci: Math.random(), produk_id: '', label: '', qty: '', nilai: '', lacak: 'tidak', satuan: '', batch: '', kedaluwarsa: '', seri: '' }) } }">
    @csrf @if ($hasil)<input type="hidden" name="produk_id" value="{{ $hasil->id }}"><input type="hidden" name="qty_hasil" value="{{ $n }}">@endif
    <div class="lembar grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-isian nama="tanggal" label="Tanggal" tipe="date" :nilai="today()->toDateString()" wajib /><x-pilihan nama="gudang_id" :label="$jenis === 'pindah' ? 'Dari gudang' : 'Gudang'" :dari="$gudang" :nilai="request('gudang')" wajib />
        @if ($jenis === 'pindah')<x-pilihan nama="gudang_tujuan_id" label="Ke gudang" :dari="$gudang" wajib />@endif
        @if (in_array($jenis, ['penyesuaian', 'opname', 'nilai']))<x-cari nama="akun_id" :label="$jenis === 'nilai' ? 'Biaya diambil dari akun' : 'Akun lawan'" :daftar="$akun" contoh="{{ $jenis === 'nilai' ? 'Misalnya utang usaha atau bank' : 'Otomatis: selisih stok' }}" :wajib="$jenis === 'nilai'" />@endif
        @if ($jenis === 'produksi')<x-isian nama="biaya_tambahan" label="Upah dan biaya lain" tipe="uang" />@endif
        @if ($jenis === 'nilai')<x-isian nama="total_biaya" label="Total biaya" tipe="uang" petunjuk="Dibagi otomatis menurut nilai stok tiap barang" />@endif
        <x-isian nama="keterangan" label="Keterangan" lebar="sm:col-span-2" />
    </div>
    <div class="lembar mt-4"><h2 class="lembar-kepala">{{ $rakit ? ($jenis === 'produksi' ? 'Bahan yang dipakai' : 'Bagian yang didapat') : 'Barang' }}</h2>
        <template x-for="(x, i) in b" :key="x.kunci"><div class="flex flex-wrap items-end gap-3 border-b border-garis2 p-3 last:border-0">
            <div class="min-w-56 flex-1" x-data="pilih({ nilai: x.produk_id, label: x.label, url: '/cari/produk?stok=1' })" @terpilih="Object.assign(x, { produk_id: $event.detail.id, label: $event.detail.label, lacak: $event.detail.lacak || 'tidak', satuan: $event.detail.satuan || '', buku: $event.detail.stok })"><div class="relative"><input class="isian" x-model="teks" @focus="cari()" @input="cari()" @blur="tutup()" @keydown="tombol($event)" placeholder="Cari barang" aria-label="Barang" autocomplete="off"><ul x-show="buka" x-cloak class="lembar absolute z-20 mt-1 max-h-56 w-full overflow-auto py-1 shadow-lg"><template x-for="(y, n) in hasil" :key="y.id"><li class="cursor-pointer px-3 py-1.5" :class="n === sorot && 'bg-aksenmuda'" @mousedown.prevent="ambil(y)" x-text="y.label"></li></template></ul></div><input type="hidden" :name="`baris[${i}][produk_id]`" :value="x.produk_id"></div>
            @if ($jenis === 'opname')<p class="w-28 pb-2 text-right text-sm text-tinta2">Di buku <span class="angka" x-text="x.buku ?? 0"></span></p>@endif
            @if ($jenis !== 'nilai')<label class="label mb-0 w-32">{{ $jenis === 'opname' ? 'Hasil hitung' : 'Jumlah' }}<input class="isian isian-angka" inputmode="decimal" :name="`baris[${i}][qty]`" x-model="x.qty" :aria-label="'Jumlah ' + x.label"></label><span class="w-12 pb-2 text-sm text-tinta2" x-text="x.satuan"></span>@endif
            @if (in_array($jenis, ['penyesuaian', 'nilai']))<label class="label mb-0 w-40">{{ $jenis === 'nilai' ? 'Tambah nilai' : 'Nilai (boleh kosong)' }}<input class="isian" x-angka :name="`baris[${i}][nilai]`" x-model="x.nilai"></label>@endif
            <label class="label mb-0 w-32" x-show="x.lacak === 'batch'">Batch<input class="isian" :name="`baris[${i}][batch]`" x-model="x.batch"></label><label class="label mb-0" x-show="x.lacak === 'batch'">Kedaluwarsa<input type="date" class="isian" :name="`baris[${i}][kedaluwarsa]`" x-model="x.kedaluwarsa"></label><label class="label mb-0 w-48" x-show="x.lacak === 'seri'">Nomor seri<textarea class="isian min-h-10!" rows="1" :name="`baris[${i}][seri]`" x-model="x.seri"></textarea></label>
            <button type="button" class="tbl tbl-ikon" @click="b.splice(i, 1)" aria-label="Hapus baris"><x-ikon n="x" /></button>
        </div></template>
        <div class="p-3"><button type="button" class="tbl" @click="tambah()"><x-ikon n="plus" />Tambah barang</button></div>
    </div>
    <button class="tbl tbl-utama mt-4">Simpan</button>
</form>
@endif
@endsection
