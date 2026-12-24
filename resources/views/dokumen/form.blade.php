@extends('layouts.app', ['judul' => $info['label'], 'jenisMenu' => $jenis])
@php
    $jual = $info['sisi'] === 'jual'; $tagihan = in_array($jenis, ['faktur_jual', 'faktur_beli', 'biaya', 'kas_masuk']); $akunBaris = in_array($jenis, ['biaya', 'kas_masuk']);
    $tempo = in_array($jenis, ['faktur_jual', 'faktur_beli', 'biaya', 'penawaran', 'pesanan_jual', 'pesanan_beli']);
    $berharga = ! in_array($jenis, ['surat_jalan', 'penerimaan', 'permintaan_beli', 'permintaan_harga']);
    $adaDimensi = collect($dimensi)->contains(fn ($x) => $x->isNotEmpty());
@endphp
@section('isi')
<x-kepala :judul="$d ? 'Ubah '.$d->nomor : $info['label'].' baru'" :kembali="$d ? ['/dokumen/'.$d->id, $d->nomor] : ['/dokumen/daftar/'.$jenis, $info['label']]" />
<div x-data="dokumen({{ Js::from(['dokumen' => $data, 'pajak' => $pajakJs, 'sisi' => $info['sisi'], 'url' => $d ? "/dokumen/{$d->id}" : "/dokumen/baru/{$jenis}", 'cara' => $d ? 'PUT' : 'POST', 'pajakBawaan' => $berharga && ! $akunBaris ? $pajakBawaan : null, 'pembulatan' => (int) $usaha->setelan('pembulatan_ke', 0)]) }})" @keydown.ctrl.s.window.prevent="simpan(true)">
    <div x-show="galat" x-cloak x-ref="galat" class="mb-4 flex items-start gap-2.5 rounded-md border border-merah/40 bg-merahmuda px-4 py-2.5 font-medium text-merah" role="alert"><x-ikon n="circle-alert" class="mt-0.5 h-5 w-5 flex-none" /><span x-text="galat"></span></div>
    @if ($d && ! in_array($d->status, ['draf', 'ditolak', 'menunggu']))<p class="mb-4 rounded-md border border-garis bg-kuningmuda px-4 py-2.5 text-kuning">Dokumen ini sudah tercatat. Jurnal dan stoknya akan dihitung ulang begitu disimpan.</p>@endif
    <div class="lembar">
        <div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2" x-data="pilih({{ Js::from(['nilai' => $data['kontak_id'], 'label' => $data['kontak_label'] ?: $data['nama_kontak'], 'url' => '/cari/kontak']) }})" @terpilih="pilihKontak($event.detail)">
                <label class="label" for="kontak">{{ $jual ? 'Pelanggan' : ($jenis === 'biaya' ? 'Penerima' : 'Pemasok') }}</label>
                <div class="relative">
                    <input id="kontak" class="isian pr-8" x-model="teks" @focus="cari()" @input="cari()" @blur="@if ($akunBaris) if (!nilai) { d.nama_kontak = teks; awal = teks } @endif tutup()" @keydown="tombol($event)" placeholder="Ketik nama" autocomplete="off" role="combobox" :aria-expanded="buka">
                    <ul x-show="buka" x-cloak class="lembar absolute z-30 mt-1 max-h-64 w-full overflow-auto py-1 shadow-lg" role="listbox">
                        <template x-for="(x, i) in hasil" :key="x.id"><li class="cursor-pointer px-3 py-1.5" :class="i === sorot && 'bg-aksenmuda'" @mousedown.prevent="ambil(x)" role="option"><span x-text="x.label"></span></li></template>
                        <li x-show="!hasil.length && !muat" class="px-3 py-1.5 text-tinta3">Tidak ditemukan. <a href="/data/kontak/baru?{{ $jual ? 'pelanggan' : 'pemasok' }}=1" target="_blank" class="tautan">Tambah kontak</a></li>
                    </ul>
                </div>
            </div>
            <div><label class="label" for="tanggal">Tanggal</label><input id="tanggal" type="date" class="isian" x-model="d.tanggal" required></div>
            @if ($tempo)<div><label class="label" for="tempo">{{ $jenis === 'penawaran' ? 'Berlaku sampai' : 'Jatuh tempo' }}</label><input id="tempo" type="date" class="isian" x-model="d.jatuh_tempo" @change="d.tempoManual = true"></div>@endif
            <div><label class="label" for="nomor">Nomor</label><input id="nomor" class="isian" x-model="d.nomor" placeholder="Otomatis" maxlength="60"><p class="petunjuk">Contoh: {{ $contohNomor }}</p></div>
            <div><label class="label" for="ref">{{ $jual ? 'Nomor PO pelanggan' : 'Nomor nota pemasok' }}</label><input id="ref" class="isian" x-model="d.referensi" maxlength="100"></div>
            @if ($tagihan)<div><label class="label" for="kas">{{ $jenis === 'kas_masuk' ? 'Masuk ke' : 'Dibayar langsung dari' }}</label><select id="kas" class="isian" x-model="d.akun_kas_id">@if ($jenis !== 'kas_masuk')<option value="">Belum dibayar</option>@endif @foreach ($kas as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>@endif
            @if (! $akunBaris && $gudang->count() > 1)<div><label class="label" for="gudang">Gudang</label><select id="gudang" class="isian" x-model="d.gudang_id">@foreach ($gudang as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>@endif
            @if (in_array($jenis, ['retur_jual', 'retur_beli']))<div class="sm:col-span-2"><label class="label" for="alasan">Alasan retur</label><input id="alasan" class="isian" x-model="d.alasan" maxlength="255"></div>@endif
        </div>
        <details class="border-t border-garis2" @if ($data['sales_id'] || $data['proyek_id'] || $data['departemen_id'] || $data['cabang_id'] || $data['mata_uang'] !== $usaha->mata_uang || $data['nomor_faktur_pajak']) open @endif>
            <summary class="cursor-pointer px-4 py-2.5 font-semibold text-tinta2">Rincian lain</summary>
            <div class="grid gap-4 px-4 pb-4 sm:grid-cols-2 lg:grid-cols-4">
                @if ($jual && $sales->isNotEmpty())<div><label class="label" for="sales">Tenaga penjual</label><select id="sales" class="isian" x-model="d.sales_id"><option value="">Tidak dipilih</option>@foreach ($sales as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>@endif
                @foreach (['proyek' => 'Proyek', 'departemen' => 'Departemen', 'cabang' => 'Cabang'] as $k => $l)@if ($dimensi[$k]->isNotEmpty())<div><label class="label" for="{{ $k }}">{{ $l }}</label><select id="{{ $k }}" class="isian" x-model="d.{{ $k }}_id"><option value="">Tidak dipilih</option>@foreach ($dimensi[$k] as $i => $v)<option value="{{ $i }}">{{ $v }}</option>@endforeach</select></div>@endif @endforeach
                <div><label class="label" for="mata">Mata uang</label><select id="mata" class="isian" x-model="d.mata_uang">@foreach ($mataUang as $m)<option>{{ $m }}</option>@endforeach</select></div>
                <div x-show="d.mata_uang !== '{{ $usaha->mata_uang }}'" x-cloak><label class="label" for="kurs">Kurs</label><input id="kurs" class="isian" x-angka.qty :value="tulisQty(d.kurs)" @input="d.kurs = Angka.baca($el.value)"></div>
                @if ($usaha->pkp && in_array($jenis, ['faktur_jual', 'faktur_beli']))
                    @if ($jual)<div><label class="label" for="kt">Kode transaksi pajak</label><select id="kt" class="isian" x-model="d.kode_transaksi"><option value="">Ikut jenis pajak</option>@foreach (\App\Akuntansi\Tarif::data('ppn.kode_transaksi') as $k => $v)<option value="{{ $k }}">{{ $k }} {{ \Illuminate\Support\Str::limit($v, 60) }}</option>@endforeach</select></div>@endif
                    <div><label class="label" for="nsfp">Nomor faktur pajak</label><input id="nsfp" class="isian" x-model="d.nomor_faktur_pajak" maxlength="30"></div>
                @endif
                @foreach ($kustom as $k)<div><label class="label" for="k-{{ $k->kunci }}">{{ $k->nama }}</label><input id="k-{{ $k->kunci }}" type="{{ ['angka' => 'number', 'tanggal' => 'date'][$k->tipe] ?? 'text' }}" class="isian" x-model="d.kustom['{{ $k->kunci }}']"></div>@endforeach
            </div>
        </details>
    </div>

    <div class="lembar mt-4">
        <div class="lembar-kepala"><span>{{ $akunBaris ? 'Rincian' : 'Barang dan jasa' }}</span>@if ($berharga && ! $akunBaris)<label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="centang" x-model="d.termasuk_pajak">Harga sudah termasuk pajak</label>@endif</div>
        <div class="divide-y divide-garis2">
            <template x-for="(b, i) in d.baris" :key="b.kunci">
                <div class="grid gap-x-3 gap-y-2 p-3 sm:p-4 lg:grid-cols-[minmax(0,2.4fr)_5.5rem_5.5rem_minmax(7rem,1fr)_5rem_minmax(8rem,1fr)_minmax(7rem,1fr)_2.4rem] max-lg:grid-cols-2">
                    <div class="max-lg:col-span-2" x-data="pilih({ nilai: b.produk_id || b.akun_id, label: b.label, url: '/cari/produk?sisi={{ $info['sisi'] }}{{ $akunBaris ? '&hanya=akun' : '&akun=1' }}' })" @terpilih="pilihBarang(b, $event.detail)">
                        <label class="label lg:sr-only" :for="'brg' + i">{{ $akunBaris ? 'Akun' : 'Barang' }}</label>
                        <div class="relative">
                            <input :id="'brg' + i" class="isian" x-model="teks" @focus="cari()" @input="cari()" @blur="tutup()" @keydown="tombol($event)" placeholder="{{ $akunBaris ? 'Pilih akun' : 'Cari barang, jasa, atau akun' }}" autocomplete="off" role="combobox" :aria-expanded="buka">
                            <ul x-show="buka" x-cloak class="lembar absolute z-20 mt-1 max-h-72 w-full min-w-72 overflow-auto py-1 shadow-lg" role="listbox">
                                <template x-for="(x, n) in hasil" :key="x.id"><li class="flex cursor-pointer justify-between gap-3 px-3 py-1.5" :class="n === sorot && 'bg-aksenmuda'" @mousedown.prevent="ambil(x)" role="option"><span x-text="x.label"></span><span class="angka text-sm text-tinta3" x-show="x.stok !== null && x.stok !== undefined" x-text="'stok ' + tulisQty(x.stok || 0)"></span></li></template>
                                <li x-show="!hasil.length && !muat" class="px-3 py-1.5 text-tinta3">Tidak ditemukan</li>
                            </ul>
                        </div>
                        <input class="isian mt-1.5 text-sm" x-model="b.deskripsi" placeholder="Keterangan" aria-label="Keterangan" maxlength="1000">
                    </div>
                    <div class="{{ $akunBaris ? 'hidden' : '' }}"><label class="label lg:sr-only">Jumlah</label><input class="isian" x-angka.qty :value="tulisQty(Angka.baca(b.qty))" @input="b.qty = Angka.baca($el.value)" @change="hargaBaris(b)" aria-label="Jumlah"><p class="mt-1 text-xs text-merah" x-show="b.stok !== null && Angka.baca(b.qty) > b.stok && '{{ $info['sisi'] }}' === 'jual'" x-text="'Stok ' + tulisQty(b.stok || 0)"></p></div>
                    <div class="{{ $akunBaris ? 'hidden' : '' }}"><label class="label lg:sr-only">Satuan</label><template x-if="b.satuanAda.length > 1"><select class="isian" x-model="b.satuan" @change="hargaBaris(b)" aria-label="Satuan"><template x-for="s in b.satuanAda" :key="s"><option x-text="s" :value="s" :selected="s === b.satuan"></option></template></select></template><template x-if="b.satuanAda.length <= 1"><input class="isian" x-model="b.satuan" placeholder="Satuan" aria-label="Satuan" maxlength="20" :readonly="!!b.produk_id"></template></div>
                    <div class="{{ $berharga ? '' : 'hidden' }} {{ $akunBaris ? 'lg:col-span-3' : '' }}"><label class="label lg:sr-only">{{ $akunBaris ? 'Jumlah' : 'Harga' }}</label><input class="isian" x-angka :value="tulis(Angka.baca(b.harga))" @input="b.harga = Angka.baca($el.value)" aria-label="{{ $akunBaris ? 'Jumlah uang' : 'Harga satuan' }}"></div>
                    <div class="{{ $berharga && ! $akunBaris ? '' : 'hidden' }}"><label class="label lg:sr-only">Diskon %</label><input class="isian" x-angka.persen :value="b.diskon_persen ? tulisQty(b.diskon_persen) : ''" @input="b.diskon_persen = Angka.baca($el.value)" placeholder="Disk %" aria-label="Diskon persen"></div>
                    <div class="{{ $berharga ? '' : 'hidden' }} space-y-1.5 {{ $akunBaris ? 'lg:col-span-2' : '' }}"><label class="label lg:sr-only">Pajak</label>
                        <select class="isian" x-model="b.pajak_id" aria-label="Pajak"><option value="">Tanpa pajak</option>@foreach ($pajak as $p)<option value="{{ $p->id }}">{{ $p->nama }}</option>@endforeach</select>
                        <select class="isian text-sm" x-model="b.potong_id" aria-label="Potongan PPh" x-show="b.potong_id || b.rinci || {{ $akunBaris ? 'true' : 'false' }}"><option value="">Tanpa potongan PPh</option>@foreach ($potong as $p)<option value="{{ $p->id }}">{{ $p->nama }}</option>@endforeach</select>
                    </div>
                    <div class="self-start pt-2 text-right {{ $berharga ? '' : 'invisible' }}"><span class="angka font-semibold" x-text="tulis(hitung.perBaris[i] || 0)"></span></div>
                    <div class="flex gap-1 max-lg:col-span-2 max-lg:justify-end lg:flex-col">
                        <button type="button" class="tbl tbl-ikon tbl-kecil" @click="hapus(i)" :aria-label="'Hapus baris ' + (i + 1)"><x-ikon n="x" /></button>
                        <button type="button" class="tbl tbl-ikon tbl-kecil" @click="b.rinci = !b.rinci" :aria-expanded="b.rinci" :aria-label="'Rincian baris ' + (i + 1)"><x-ikon n="ellipsis-vertical" /></button>
                    </div>
                    <div x-show="b.rinci" x-cloak class="grid gap-3 rounded bg-lembar2 p-3 sm:grid-cols-3 lg:col-span-8 lg:grid-cols-5 max-lg:col-span-2">
                        <div x-show="b.lacak === 'batch'"><label class="label">Batch<input class="isian" x-model="b.batch" maxlength="60"></label></div>
                        <div x-show="b.lacak === 'batch'"><label class="label">Kedaluwarsa<input type="date" class="isian" x-model="b.kedaluwarsa"></label></div>
                        <div x-show="b.lacak === 'seri'" class="sm:col-span-2"><label class="label">Nomor seri, satu per baris<textarea class="isian" x-model="b.seri" rows="2"></textarea></label></div>
                        @if ($gudang->count() > 1)<div><label class="label">Gudang<select class="isian" x-model="b.gudang_id"><option value="">Ikut dokumen</option>@foreach ($gudang as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label></div>@endif
                        @foreach (['proyek' => 'Proyek', 'departemen' => 'Departemen'] as $k => $l)@if ($dimensi[$k]->isNotEmpty())<div><label class="label">{{ $l }}<select class="isian" x-model="b.{{ $k }}_id"><option value="">Ikut dokumen</option>@foreach ($dimensi[$k] as $i => $v)<option value="{{ $i }}">{{ $v }}</option>@endforeach</select></label></div>@endif @endforeach
                        @if ($berharga)<div><label class="label">Diskon rupiah<input class="isian" x-angka :value="b.diskon ? tulis(b.diskon) : ''" @input="b.diskon = Angka.baca($el.value); if (b.diskon) b.diskon_persen = 0"></label></div>@endif
                    </div>
                </div>
            </template>
        </div>
        <div class="border-t border-garis2 p-3"><button type="button" class="tbl" @click="tambah()"><x-ikon n="plus" />Tambah baris</button></div>
    </div>

    <div class="mt-4 grid items-start gap-4 lg:grid-cols-2">
        <div class="lembar space-y-4 p-4">
            <div><label class="label" for="catatan">Catatan</label><textarea id="catatan" class="isian" x-model="d.catatan" rows="2"></textarea></div>
            @if ($jual)<div><label class="label" for="syarat">Syarat yang tercetak</label><textarea id="syarat" class="isian" x-model="d.syarat" rows="2"></textarea></div>@endif
        </div>
        @if ($berharga)
            <div class="lembar p-4">
                <dl class="space-y-2">
                    <div class="flex justify-between gap-3"><dt>Subtotal</dt><dd class="angka" x-text="tulis(hitung.subtotal)"></dd></div>
                    @unless ($akunBaris)
                        <div class="flex items-center justify-between gap-3"><dt>Diskon</dt><dd class="flex items-center gap-1.5"><input class="isian w-20" x-angka.persen :value="d.diskon_persen ? tulisQty(d.diskon_persen) : ''" @input="d.diskon_persen = Angka.baca($el.value)" aria-label="Diskon persen" placeholder="0"><span>%</span><input class="isian w-32" x-angka :value="d.diskon ? tulis(d.diskon) : ''" @input="d.diskon = Angka.baca($el.value); d.diskon_persen = 0" aria-label="Diskon rupiah" placeholder="atau Rp" :disabled="d.diskon_persen > 0"></dd></div>
                        <div class="flex items-center justify-between gap-3"><dt>Ongkos kirim</dt><dd><input class="isian w-36" x-angka :value="d.ongkir ? tulis(d.ongkir) : ''" @input="d.ongkir = Angka.baca($el.value)" aria-label="Ongkos kirim" placeholder="0"></dd></div>
                    @endunless
                    <template x-for="[n, v] in Object.entries(hitung.rinci)" :key="n"><div class="flex justify-between gap-3"><dt x-text="n"></dt><dd class="angka" x-text="tulis(v)"></dd></div></template>
                    <div class="flex justify-between gap-3" x-show="hitung.bulat"><dt>Pembulatan</dt><dd class="angka" x-text="tulis(hitung.bulat)"></dd></div>
                    <div class="flex justify-between gap-3 border-t border-tinta pt-2 text-xl font-bold"><dt>Total</dt><dd class="angka border-b-3 border-double border-tinta" x-text="(d.mata_uang === 'IDR' ? 'Rp' : d.mata_uang + ' ') + tulis(hitung.total)"></dd></div>
                </dl>
            </div>
        @endif
    </div>
    <div class="sticky bottom-0 z-10 -mx-4 mt-4 flex flex-wrap items-center gap-2 border-t border-garis bg-kertas/95 px-4 py-3 backdrop-blur lg:-mx-7 lg:px-7">
        <button type="button" class="tbl tbl-utama" @click="simpan(true)" :disabled="sibuk">Simpan dan catat</button>
        <button type="button" class="tbl" @click="simpan(false)" :disabled="sibuk">Simpan sebagai draf</button>
        <span class="text-sm text-tinta3 max-sm:hidden">Ctrl+S juga menyimpan</span>
    </div>
</div>
@endsection
