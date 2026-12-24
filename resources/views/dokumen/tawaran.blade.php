{{-- Perbandingan harga pemasok untuk permintaan pembelian yang sama. --}}
@php
    use App\Akuntansi\Uang; use App\Models\Dokumen;
    $rfq = match ($d->jenis) {
        'permintaan_harga' => $d->asal_id ? Dokumen::with('baris', 'kontak')->where('jenis', 'permintaan_harga')->where('asal_id', $d->asal_id)->whereIn('status', Dokumen::SAH)->orderBy('id')->get() : collect([$d]),
        'permintaan_beli' => $d->lanjutan->where('jenis', 'permintaan_harga')->whereIn('status', Dokumen::SAH)->values()->each->load('baris', 'kontak'), default => collect(),
    };
    $rfq = $rfq->filter(fn ($x) => isset($x->meta['tawaran']))->values();
    $kunci = fn ($b) => $b->asal_baris_id ?: 'x'.$b->urutan;
    $lajur = $rfq->flatMap(fn ($x) => $x->baris)->unique($kunci);
    $nilai = fn ($x, $k) => ($b = $x->baris->first(fn ($y) => $kunci($y) === $k)) ? ($x->meta['tawaran']['harga'][$b->id] ?? null) : null;
    $total = fn ($x) => $x->baris->sum(fn ($b) => Uang::kaliBagi($x->meta['tawaran']['harga'][$b->id] ?? 0, $b->qty, 10000));
    $lengkap = fn ($x) => $x->baris->every(fn ($b) => isset($x->meta['tawaran']['harga'][$b->id]));
@endphp
@if ($rfq->isNotEmpty())
<section class="lembar mb-4"><h2 class="lembar-kepala">Harga dari pemasok</h2><div class="bungkus-lajur"><table class="lajur">
    <thead><tr><th>Barang</th><th class="kanan">Jumlah</th>@foreach ($rfq as $x)<th class="kanan">@if ($x->is($d)){{ $x->namaKontak() }}@else<a href="/dokumen/{{ $x->id }}">{{ $x->namaKontak() }}</a>@endif</th>@endforeach</tr></thead>
    <tbody>@foreach ($lajur as $b)@php $k = $kunci($b); $murah = $rfq->map(fn ($x) => $nilai($x, $k))->filter()->min(); @endphp<tr><td>{{ $b->deskripsi }}</td><td class="kanan">{{ Uang::tulisQty($b->qty) }} {{ $b->satuan }}</td>@foreach ($rfq as $x)@php $n = $nilai($x, $k); @endphp<td class="kanan {{ $n && $n === $murah && $rfq->count() > 1 ? 'font-bold text-aksen' : '' }}">{{ $n ? Uang::tulis($n) : '-' }}</td>@endforeach</tr>@endforeach
        <tr class="baris-total"><td>Total</td><td></td>@foreach ($rfq as $x)<td class="kanan">{{ Uang::tulis($total($x)) }}@unless ($lengkap($x))<span class="block text-sm font-normal text-tinta3">belum semua</span>@endunless</td>@endforeach</tr>
        <tr><td class="text-tinta2">Dikirim dan berlaku</td><td></td>@foreach ($rfq as $x)@php $w = $x->meta['tawaran']; @endphp<td class="kanan text-sm whitespace-normal!">{{ $w['kirim_pada'] ? 'Kirim '.\Illuminate\Support\Carbon::parse($w['kirim_pada'])->translatedFormat('j M') : '' }}@if ($w['berlaku_sampai'])<span class="block">Berlaku sampai {{ \Illuminate\Support\Carbon::parse($w['berlaku_sampai'])->translatedFormat('j M') }}</span>@endif @if ($w['catatan'])<span class="block text-tinta2">{{ $w['catatan'] }}</span>@endif</td>@endforeach</tr>
        @if ($ubah)<tr class="tanpa-cetak"><td></td><td></td>@foreach ($rfq as $x)<td class="kanan">@if (in_array($x->status, Dokumen::TERBUKA))<form method="post" action="/dokumen/{{ $x->id }}/pakai_harga">@csrf<button class="tbl tbl-kecil">Pakai harga ini</button></form>@endif</td>@endforeach</tr>@endif
    </tbody></table></div></section>
@endif
