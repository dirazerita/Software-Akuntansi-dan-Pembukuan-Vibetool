@extends('layouts.dasar', ['judul' => 'Portal '.$k->nama])
@php use App\Akuntansi\Uang; use App\Models\Dokumen; $pelanggan = $k->pelanggan || ! $k->pemasok; @endphp
@section('badan')
<main class="mx-auto max-w-3xl space-y-6 px-4 py-6 sm:py-10">
    <div><p class="text-tinta2">{{ $u->nama }}</p><h1 class="text-2xl font-bold">{{ $k->nama }}</h1></div>
    <x-pesan />
    @if ($pelanggan)<section><h2 class="mb-2 text-lg font-bold">Tagihan untuk Anda</h2>
        <div class="lembar mb-3 p-5"><p class="text-tinta2">Belum dibayar</p><p class="angka text-3xl font-bold">{{ Uang::rp(max(0, $piutang)) }}</p></div>
        <div class="lembar">@forelse ($data as $d)<a href="/f/{{ $d->token }}" class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-3 last:border-0 hover:bg-lembar2"><span><span class="font-semibold">{{ $d->nomor }}</span> <span class="cap cap-{{ $d->warnaStatus() }}">{{ $d->labelStatus() }}</span><span class="block text-sm text-tinta2">{{ $d->info('label') }}, {{ $d->tanggal->translatedFormat('j F Y') }}@if ($d->jenis === 'faktur_jual' && $d->jatuh_tempo && in_array($d->status, Dokumen::TERBUKA)), jatuh tempo {{ $d->jatuh_tempo->translatedFormat('j F Y') }}@endif</span></span><span class="angka font-semibold whitespace-nowrap">{{ Uang::rp($d->total, $d->mata_uang) }}</span></a>@empty<p class="p-6 text-center text-tinta2">Belum ada tagihan.</p>@endforelse</div>
    </section>@endif
    @if ($k->pemasok)
    <section><h2 class="mb-2 text-lg font-bold">Pesanan dan permintaan harga</h2>
        <div class="lembar">@forelse ($pesanan as $d)<a href="/f/{{ $d->token }}" class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-3 last:border-0 hover:bg-lembar2"><span><span class="font-semibold">{{ $d->nomor }}</span>
            @if ($d->status !== 'terbuka')<span class="cap cap-abu">Selesai</span>@elseif ($d->jenis === 'permintaan_harga')<span class="cap cap-{{ isset($d->meta['tawaran']) ? 'hijau' : 'kuning' }}">{{ isset($d->meta['tawaran']) ? 'Harga sudah dikirim' : 'Menunggu harga Anda' }}</span>@else<span class="cap cap-{{ ['setuju' => 'hijau', 'tolak' => 'merah'][$d->meta['jawaban'] ?? ''] ?? 'kuning' }}">{{ ['setuju' => 'Disanggupi', 'tolak' => 'Ditolak'][$d->meta['jawaban'] ?? ''] ?? 'Menunggu jawaban Anda' }}</span>@endif
            <span class="block text-sm text-tinta2">{{ $d->info('label') }}, {{ $d->tanggal->translatedFormat('j F Y') }}</span></span>@if ($d->jenis === 'pesanan_beli')<span class="angka font-semibold whitespace-nowrap">{{ Uang::rp($d->total, $d->mata_uang) }}</span>@endif</a>@empty<p class="p-6 text-center text-tinta2">Belum ada pesanan.</p>@endforelse</div>
    </section>
    <section><h2 class="mb-2 text-lg font-bold">Tagihan dari Anda</h2>
        <div class="lembar mb-3 p-5"><p class="text-tinta2">Belum kami bayar</p><p class="angka text-3xl font-bold">{{ Uang::rp(max(0, $utang)) }}</p></div>
        <div class="lembar mb-3">@forelse ($tagihan as $d)<div class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-3 last:border-0"><span><span class="font-semibold">{{ $d->referensi ?: $d->nomor }}</span> <span class="cap cap-{{ $d->warnaStatus() }}">{{ in_array($d->status, ['draf', 'menunggu']) ? 'Sedang diperiksa' : $d->labelStatus() }}</span><span class="block text-sm text-tinta2">{{ $d->tanggal->translatedFormat('j F Y') }}@if ($d->jatuh_tempo && in_array($d->status, Dokumen::TERBUKA)), jatuh tempo {{ $d->jatuh_tempo->translatedFormat('j F Y') }}@endif</span></span><span class="angka text-right font-semibold whitespace-nowrap">{{ Uang::rp($d->status === 'draf' ? ($d->meta['jumlah_pemasok'] ?? $d->total) : $d->total, $d->mata_uang) }}@if ($d->terbayar && $d->sisa() > 0)<span class="block text-sm font-normal text-tinta2">sisa {{ Uang::tulis($d->sisa()) }}</span>@endif</span></div>@empty<p class="p-6 text-center text-tinta2">Belum ada tagihan.</p>@endforelse</div>
        <form method="post" action="/p/{{ $k->token }}/tagihan" enctype="multipart/form-data" class="lembar grid gap-4 p-4 sm:grid-cols-2">@csrf
            <h3 class="font-bold sm:col-span-2">Kirim tagihan</h3>
            <x-isian nama="nomor" label="Nomor tagihan Anda" wajib /><x-isian nama="jumlah" label="Jumlah" tipe="uang" wajib />
            <x-isian nama="tanggal" label="Tanggal" tipe="date" :nilai="today()->toDateString()" wajib /><x-isian nama="jatuh_tempo" label="Jatuh tempo" tipe="date" />
            <x-pilihan nama="pesanan_id" label="Untuk pesanan" :dari="$pesanan->where('jenis', 'pesanan_beli')->where('status', 'terbuka')->pluck('nomor', 'id')" kosong="Tanpa pesanan" /><x-isian nama="berkas" label="PDF atau foto tagihan" tipe="file" accept="image/*,application/pdf" wajib />
            <button class="tbl tbl-utama w-fit">Kirim tagihan</button>
        </form>
    </section>@endif
    <x-merek class="text-center text-tinta2" />
    <x-bahasa class="mt-3 justify-center text-tinta2" />
</main>
@endsection
