@extends('layouts.app', ['judul' => 'Impor data'])
@section('isi')
<x-kepala judul="Impor data" sub="Unduh templat, isi di Excel, lalu unggah. Kalau ada baris yang salah, tidak ada yang disimpan." />
<div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]" x-data="{ j: '{{ old('jenis', $pilih && isset($jenis[$pilih]) ? $pilih : array_key_first($jenis)) }}' }">
    <form method="post" action="/impor" enctype="multipart/form-data" class="lembar space-y-4 p-4">@csrf<x-pilihan nama="jenis" label="Yang diimpor" :dari="collect($jenis)->map(fn ($x) => $x[0])" wajib x-model="j" /><a class="tbl" :href="'/impor/templat/' + j"><x-ikon n="download" />Unduh templat Excel</a><x-isian nama="berkas" label="Berkas yang sudah diisi" tipe="file" accept=".xlsx,.xls,.csv" wajib petunjuk="Excel atau CSV, maks 20 MB" /><button class="tbl tbl-utama">Impor</button></form>
    @foreach ($jenis as $k => $x)<section class="lembar bungkus-lajur" x-show="j === '{{ $k }}'" x-cloak><h2 class="lembar-kepala">Kolom {{ mb_strtolower($x[0]) }}</h2><table class="lajur"><thead><tr><th>Kolom</th><th>Contoh</th><th></th></tr></thead><tbody>@foreach ($x[2] as $c)<tr><td class="font-medium">{{ $c[0] }}</td><td class="text-tinta2">{{ $c[2] }}</td><td>{{ $c[1] ? 'Wajib' : '' }}</td></tr>@endforeach</tbody></table></section>@endforeach
</div>
@endsection
