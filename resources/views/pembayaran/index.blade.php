@extends('layouts.app', ['judul' => 'Pembayaran'])
@php use App\Akuntansi\Uang; use App\Akuntansi\Konteks; @endphp
@section('isi')
<x-kepala judul="Pembayaran">
    @if (Konteks::boleh('kas.buat'))<a href="/bayar/massal" class="tbl">Bayar banyak faktur</a><a href="/bayar/bayar" class="tbl"><x-ikon n="banknote-arrow-up" />Bayar pemasok</a><a href="/bayar/terima" class="tbl tbl-utama"><x-ikon n="banknote-arrow-down" />Terima dari pelanggan</a>@endif
</x-kepala>
<div class="lembar">
    <form class="tanpa-cetak flex flex-wrap gap-2 border-b border-garis2 p-3"><input name="q" value="{{ request('q') }}" class="isian max-w-xs" placeholder="Nomor, kontak, atau referensi" aria-label="Cari"><select name="arah" class="isian w-auto" aria-label="Arah" onchange="this.form.submit()">@foreach (['' => 'Masuk dan keluar', 'terima' => 'Uang masuk', 'bayar' => 'Uang keluar'] as $k => $v)<option value="{{ $k }}" @selected(request('arah') === $k)>{{ $v }}</option>@endforeach</select><button class="tbl">Cari</button></form>
    @if ($data->isEmpty())<x-kosong ikon="banknote" judul="Belum ada pembayaran">Buka faktur yang belum lunas, lalu catat pembayarannya.</x-kosong>
    @else<div class="bungkus-lajur"><table class="lajur"><thead><tr><th>Tanggal</th><th>Nomor</th><th>Kontak</th><th>Cara</th><th>Kas</th><th class="kanan">Jumlah</th></tr></thead><tbody>
        @foreach ($data as $b)<tr><td class="whitespace-nowrap">{{ $b->tanggal->translatedFormat('j M Y') }}</td><td><a class="font-semibold" href="/pembayaran/{{ $b->id }}">{{ $b->nomor }}</a> @if ($b->status === 'batal')<span class="cap cap-abu">Batal</span>@endif</td><td>{{ $b->kontak?->nama ?? 'Umum' }}</td><td>{{ \App\Models\Pembayaran::METODE[$b->metode] ?? ucfirst($b->metode) }}</td><td>{{ $b->akunKas?->nama }}</td><td class="kanan {{ $b->status === 'batal' ? 'line-through text-tinta3' : '' }}">{{ $b->arah === 'bayar' ? '-' : '' }}{{ Uang::rp($b->jumlah, $b->mata_uang) }}</td></tr>@endforeach
    </tbody></table></div>@endif
</div>
<x-halaman :data="$data" />
@endsection
