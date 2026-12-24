@extends('layouts.app', ['judul' => 'Kalkulator pajak'])
@php $j = request('jenis', 'pph21'); @endphp
@section('isi')
<x-kepala judul="Kalkulator pajak" sub="Hitungan cepat tanpa mencatat apa pun ke buku." />
<div class="grid items-start gap-4 lg:grid-cols-2" x-data="{ j: '{{ $j }}' }">
    <div class="lembar"><div class="flex border-b border-garis2">@foreach (['pph21' => 'PPh 21', 'ppn' => 'PPN', 'badan' => 'PPh badan'] as $k => $v)<button type="button" class="flex-1 px-3 py-3 font-semibold" :class="j === '{{ $k }}' ? 'bg-aksen text-white' : 'text-tinta2 hover:bg-lembar2'" @click="j = '{{ $k }}'">{{ $v }}</button>@endforeach</div>
        <form class="space-y-4 p-4" x-show="j === 'pph21'"><input type="hidden" name="jenis" value="pph21"><x-isian nama="bruto" label="Penghasilan bruto sebulan" tipe="uang" :nilai="request('bruto')" wajib /><x-pilihan nama="ptkp" label="Status PTKP" :dari="collect(\App\Akuntansi\Tarif::data('ptkp.status'))->keys()->mapWithKeys(fn ($x) => [$x => $x])" :nilai="request('ptkp', 'TK/0')" wajib /><button class="tbl tbl-utama">Hitung PPh 21</button></form>
        <form class="space-y-4 p-4" x-show="j === 'ppn'" x-cloak><input type="hidden" name="jenis" value="ppn"><x-isian nama="harga" label="Harga" tipe="uang" :nilai="request('harga')" wajib /><x-centang nama="termasuk" label="Harga sudah termasuk PPN" :nilai="request()->boolean('termasuk')" /><button class="tbl tbl-utama">Hitung PPN</button></form>
        <form class="space-y-4 p-4" x-show="j === 'badan'" x-cloak><input type="hidden" name="jenis" value="badan"><x-isian nama="laba" label="Laba kena pajak setahun" tipe="uang" :nilai="request('laba')" wajib /><x-isian nama="omzet" label="Peredaran bruto setahun" tipe="uang" :nilai="request('omzet')" wajib /><button class="tbl tbl-utama">Hitung PPh badan</button></form>
    </div>
    @if ($h)<section class="lembar"><h2 class="lembar-kepala">Hasil</h2><dl>@foreach ($h as $l => $v)<div class="flex justify-between gap-4 border-b border-garis2 px-4 py-2.5 last:border-0"><dt>{{ $l }}</dt><dd class="angka text-right font-semibold">{{ $v }}</dd></div>@endforeach</dl></section>@endif
</div>
@endsection
