@extends('layouts.app', ['judul' => 'Kasbon'])
@php use App\Akuntansi\Uang; @endphp
@section('isi')
<x-kepala judul="Kasbon" sub="Cicilannya dipotong otomatis saat gaji dihitung." />
@if (\App\Akuntansi\Konteks::boleh('gaji.buat'))<form method="post" action="/kasbon" class="lembar mb-4 grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">@csrf<x-pilihan nama="karyawan_id" label="Karyawan" :dari="$karyawan" wajib /><x-isian nama="jumlah" label="Jumlah" tipe="uang" wajib /><x-isian nama="cicilan" label="Dipotong per bulan" tipe="uang" petunjuk="Kosongkan untuk dipotong sekaligus" /><x-isian nama="tanggal" label="Tanggal" tipe="date" :nilai="today()->toDateString()" wajib /><x-pilihan nama="akun_kas_id" label="Uang dari" :dari="$kas" wajib /><x-isian nama="keterangan" label="Keterangan" /><button class="tbl tbl-utama w-fit">Simpan kasbon</button></form>@endif
<div class="lembar">@if ($data->isEmpty())<x-kosong ikon="hand-coins" judul="Belum ada kasbon">Pinjaman karyawan yang dicatat akan muncul di sini.</x-kosong>
    @else<div class="bungkus-lajur"><table class="lajur"><thead><tr><th>Tanggal</th><th>Karyawan</th><th>Keterangan</th><th class="kanan">Jumlah</th><th class="kanan">Cicilan</th><th class="kanan">Sisa</th></tr></thead><tbody>@foreach ($data as $c)<tr><td>{{ $c->tanggal->translatedFormat('j M Y') }}</td><td><a class="font-medium" href="/karyawan/{{ $c->karyawan_id }}">{{ $c->karyawan->nama }}</a></td><td>{{ $c->keterangan }}</td><td class="kanan">{{ Uang::tulis($c->jumlah) }}</td><td class="kanan">{{ Uang::tulis($c->cicilan) }}</td><td class="kanan">@if ($c->jumlah > $c->terbayar){{ Uang::tulis($c->jumlah - $c->terbayar) }}@else<span class="cap cap-hijau">Lunas</span>@endif</td></tr>@endforeach</tbody></table></div>@endif
</div><x-halaman :data="$data" />
@endsection
