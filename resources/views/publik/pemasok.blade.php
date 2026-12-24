@extends('layouts.dasar', ['judul' => $d->nomor.' dari '.$u->nama])
@php use App\Akuntansi\Uang; $rfq = $d->jenis === 'permintaan_harga'; $t = $d->meta['tawaran'] ?? null; $j = $d->meta['jawaban'] ?? null; $buka = $d->status === 'terbuka'; $w = preg_match('/^#[0-9a-f]{6}$/i', (string) $u->setelan('faktur.warna')) ? $u->setelan('faktur.warna') : '#0c6b52'; @endphp
@section('badan')
<main class="mx-auto max-w-3xl px-4 py-6 sm:py-10">
    <x-pesan />
    <div class="tanpa-cetak mb-4 flex flex-wrap items-center justify-between gap-3"><p class="text-tinta2">{{ $d->info('label') }} dari <strong class="text-tinta">{{ $u->nama }}</strong></p><a class="tbl" href="/f/{{ $d->token }}/pdf" target="_blank"><x-ikon n="download" />Unduh PDF</a></div>
    @if (! $buka)<p class="mb-4 rounded-md bg-kuningmuda px-4 py-3 text-kuning">{{ $rfq ? 'Permintaan ini sudah ditutup.' : 'Pesanan ini sudah selesai.' }}</p>
    @elseif ($rfq && $t)<p class="mb-4 rounded-md bg-aksenmuda px-4 py-3 text-aksen2">Harga dari {{ $t['nama'] }} sudah kami terima. Anda masih bisa mengubahnya di bawah.</p>
    @elseif ($j)<p class="mb-4 rounded-md px-4 py-3 {{ $j === 'setuju' ? 'bg-aksenmuda text-aksen2' : 'bg-merahmuda text-merah' }}">{{ $j === 'setuju' ? 'Pesanan ini sudah disanggupi' : 'Pesanan ini sudah ditolak' }} oleh {{ $d->meta['dijawab_oleh'] }}.</p>@endif
    <article class="lembar overflow-hidden" style="border-top:5px solid {{ $w }}">
        <div class="flex flex-wrap justify-between gap-6 p-6"><div class="max-w-sm">@if ($u->logo)<img src="/f/{{ $d->token }}/gambar/logo" alt="{{ $u->nama }}" class="mb-3 max-h-16 max-w-48 rounded bg-white object-contain">@endif<p class="text-lg font-bold">{{ $u->nama }}</p><p class="text-sm text-tinta2">{{ implode(', ', array_filter([$u->alamat, $u->kota])) }}</p><p class="text-sm text-tinta2">{{ implode(', ', array_filter([$u->telepon, $u->email])) }}</p></div><div class="sm:text-right"><h1 class="text-2xl font-bold">{{ $d->info('label') }}</h1><p class="angka font-semibold">{{ $d->nomor }}</p><p class="text-sm text-tinta2">{{ $d->tanggal->translatedFormat('j F Y') }}</p></div></div>
        <div class="border-y border-garis2 px-6 py-3"><span class="text-sm text-tinta2">Pemasok</span><p class="font-semibold">{{ $d->namaKontak() }}</p></div>
        <form method="post" action="/f/{{ $d->token }}/pemasok">@csrf
            <div class="bungkus-lajur"><table class="lajur"><thead><tr><th>Barang atau jasa</th><th class="kanan">Jumlah</th><th class="kanan">Harga satuan</th>@unless ($rfq)<th class="kanan">Nilai</th>@endunless</tr></thead><tbody>
                @foreach ($d->baris as $b)<tr><td>{{ $b->deskripsi ?: $b->produk?->namaLengkap() }}</td><td class="kanan">{{ Uang::tulisQty($b->qty) }} {{ $b->satuan }}</td>@if ($rfq)<td class="kanan">@if ($buka)<input name="harga[{{ $b->id }}]" value="{{ old('harga.'.$b->id, isset($t['harga'][$b->id]) ? Uang::tulis($t['harga'][$b->id]) : '') }}" class="isian isian-angka w-36" inputmode="decimal" x-data x-angka aria-label="Harga {{ $b->deskripsi }}">@else{{ isset($t['harga'][$b->id]) ? Uang::tulis($t['harga'][$b->id]) : '-' }}@endif</td>@else<td class="kanan">{{ Uang::tulis($b->harga) }}</td><td class="kanan">{{ Uang::tulis($b->jumlah) }}</td>@endif</tr>@endforeach
            </tbody></table></div>
            @unless ($rfq)<dl class="ml-auto max-w-sm space-y-1.5 p-6">@foreach (array_filter(['Subtotal' => $d->subtotal, 'Diskon' => -$d->diskon, 'Ongkos kirim' => $d->ongkir, 'PPN' => $d->pajak]) as $l => $v)<div class="flex justify-between"><dt class="text-tinta2">{{ $l }}</dt><dd class="angka">{{ Uang::tulis($v) }}</dd></div>@endforeach<div class="flex justify-between border-t border-tinta pt-1.5 text-lg font-bold"><dt>Total</dt><dd class="angka">{{ Uang::rp($d->total, $d->mata_uang) }}</dd></div></dl>@endunless
            @if ($d->catatan || $d->syarat)<div class="space-y-2 border-t border-garis2 p-6 text-sm whitespace-pre-line">@if ($d->catatan)<p>{{ $d->catatan }}</p>@endif @if ($d->syarat)<p class="text-tinta2">{{ $d->syarat }}</p>@endif</div>@endif
            @if ($buka && ($rfq || ! $j))<div class="tanpa-cetak grid gap-4 border-t border-garis2 p-6 sm:grid-cols-2">
                <x-isian nama="nama" label="Nama Anda" :nilai="$t['nama'] ?? null" wajib />
                <x-isian nama="kirim_pada" label="Bisa dikirim pada" tipe="date" :nilai="$t['kirim_pada'] ?? null" />
                @if ($rfq)<x-isian nama="berlaku_sampai" label="Harga berlaku sampai" tipe="date" :nilai="$t['berlaku_sampai'] ?? null" />@endif
                <x-isian nama="catatan" label="Catatan" tipe="area" rows="2" :nilai="$t['catatan'] ?? null" lebar="sm:col-span-2" />
                <div class="flex flex-wrap gap-2 sm:col-span-2">@if ($rfq)<button class="tbl tbl-utama">{{ $t ? 'Perbarui harga' : 'Kirim harga' }}</button>@else<button class="tbl tbl-utama" name="jawab" value="setuju">Sanggupi pesanan</button><button class="tbl" name="jawab" value="tolak">Tolak</button>@endif</div>
            </div>@endif
        </form>
    </article>
    <x-merek class="mt-6 text-center text-tinta2" />
    <x-bahasa class="mt-3 justify-center text-tinta2" />
</main>
@endsection
