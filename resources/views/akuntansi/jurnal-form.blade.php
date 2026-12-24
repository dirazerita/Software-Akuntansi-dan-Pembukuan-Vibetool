@extends('layouts.app', ['judul' => $j ? 'Ubah '.$j->nomor : 'Jurnal umum'])
@section('isi')
<x-kepala :judul="$j ? 'Ubah '.$j->nomor : 'Jurnal umum'" :kembali="$j ? ['/jurnal/'.$j->id, $j->nomor] : ['/jurnal', 'Jurnal']" />
<div x-data="jurnal({{ Js::from(['jurnal' => $data, 'url' => $j ? '/jurnal/'.$j->id : '/jurnal', 'ubah' => (bool) $j, 'akun' => $akun]) }})">
    <div class="lembar grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <label class="label mb-0">Tanggal<input type="date" class="isian" x-model="j.tanggal" required></label>
        <label class="label mb-0">Jenis<select class="isian" x-model="j.jenis"><option value="umum">Jurnal umum</option><option value="penyesuaian">Penyesuaian</option></select></label>
        <label class="label mb-0 sm:col-span-2">Keterangan<input class="isian" x-model="j.keterangan" maxlength="2000"></label>
        <label class="label mb-0">Balik otomatis pada<input type="date" class="isian" x-model="j.balik_pada"><span class="petunjuk">Kosongkan bila tidak perlu jurnal pembalik</span></label>
    </div>
    <div class="lembar mt-4"><div class="bungkus-lajur overflow-visible!"><table class="lajur max-md:block">
        <thead class="max-md:hidden"><tr><th class="min-w-56">Akun</th><th class="kanan w-44">Debit</th><th class="kanan w-44">Kredit</th><th class="min-w-40">Keterangan</th><th class="w-10"></th></tr></thead>
        <tbody class="max-md:block">
            <template x-for="(b, i) in j.baris" :key="b.kunci"><tr class="align-top max-md:grid max-md:grid-cols-2 max-md:border-b max-md:border-garis max-md:[&>td]:border-0">
                <td class="max-md:col-span-2"><div class="relative" x-data="pilih({ nilai: b.akun_id, label: b.akun_label, daftar: akun })" @terpilih="b.akun_id = $event.detail.id; b.akun_label = $event.detail.label"><input class="isian" x-model="teks" @focus="cari()" @input="cari()" @blur="tutup()" @keydown="tombol($event)" placeholder="Pilih akun" autocomplete="off" aria-label="Akun"><ul x-show="buka" x-cloak class="lembar absolute z-30 mt-1 max-h-64 w-full min-w-72 overflow-auto py-1 shadow-lg"><template x-for="(x, n) in hasil" :key="x.id"><li class="cursor-pointer px-3 py-1.5" :class="n === sorot && 'bg-aksenmuda'" @mousedown.prevent="ambil(x)" x-text="x.label"></li></template></ul></div>
                    <details class="mt-1 text-sm"><summary class="cursor-pointer text-tinta2">Kontak dan bagian</summary><div class="mt-1 grid gap-2"><select class="isian" x-model="b.kontak_id" aria-label="Kontak"><option value="">Tanpa kontak</option>@foreach ($kontak as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>@foreach (['departemen' => 'departemen', 'proyek' => 'proyek'] as $d => $n) @if ($dimensi[$d]->isNotEmpty())<select class="isian" x-model="b.{{ $d }}_id" aria-label="{{ ucfirst($n) }}"><option value="">Tanpa {{ $n }}</option>@foreach ($dimensi[$d] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>@endif @endforeach</div></details></td>
                <td><input class="isian" x-angka x-model="b.debit" @input="if (b.debit) b.kredit = ''" placeholder="Debit" aria-label="Debit"></td><td><input class="isian" x-angka x-model="b.kredit" @input="if (b.kredit) b.debit = ''" placeholder="Kredit" aria-label="Kredit"></td><td><input class="isian" x-model="b.keterangan" placeholder="Keterangan" aria-label="Keterangan baris"></td>
                <td><button type="button" class="tbl tbl-ikon" @click="hapus(i)" :disabled="j.baris.length < 3" aria-label="Hapus baris"><x-ikon n="x" /></button></td>
            </tr></template>
            <tr class="baris-total max-md:grid max-md:grid-cols-2 max-md:[&>td]:border-0"><td class="max-md:col-span-2"><button type="button" class="tbl" @click="tambah()"><x-ikon n="plus" />Tambah baris</button></td><td class="kanan" x-text="tulis(debit)"></td><td class="kanan" x-text="tulis(kredit)"></td><td colspan="2"><span x-show="beda" class="font-semibold text-merah" x-text="'Selisih ' + tulis(Math.abs(beda))"></span><span x-show="!beda && debit" class="font-semibold text-aksen2">Seimbang</span></td></tr>
        </tbody>
    </table></div></div>
    <p x-show="galat" x-cloak x-text="galat" class="mt-4 rounded bg-merahmuda px-4 py-3 font-semibold text-merah" role="alert"></p>
    <div class="mt-4 flex flex-wrap gap-2"><button type="button" class="tbl tbl-utama" @click="simpan(true)" :disabled="sibuk || beda !== 0 || !debit">Catat jurnal</button><button type="button" class="tbl" @click="simpan(false)" :disabled="sibuk">Simpan draf</button></div>
</div>
@endsection
