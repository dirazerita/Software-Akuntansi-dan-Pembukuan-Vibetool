@php use App\Akuntansi\Uang; use App\Support\Cetak; @endphp
<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>{{ count($semua) === 1 ? collect($semua)->first()->nomor : 'Dokumen' }}</title><style>
@page { margin: 14mm 15mm 16mm }
body { font-family: Helvetica, sans-serif; font-size: 9.5pt; color: #1b2420; line-height: 1.4 }
table { width: 100%; border-collapse: collapse } td, th { vertical-align: top; text-align: left; padding: 0 } .k { text-align: right } .a { white-space: nowrap }
h1 { font-size: 17pt; margin: 0 } .redup { color: #56635d } .kecil { font-size: 8.5pt } .tebal { font-weight: bold }
.isi { margin-top: 7mm } .isi th { font-size: 8.5pt; padding: 5pt 6pt; border-bottom: 1.2pt solid #1b2420 } .isi td { padding: 5pt 6pt; border-bottom: .4pt solid #cfd8d2 } .isi tr { page-break-inside: avoid }
.klasik .isi th { background: var(--w); color: #fff; border: 0 } .ringkas .isi td { padding: 2.5pt 6pt; border-bottom: 0 }
.jumlah { width: 78mm; margin-left: auto; margin-top: 3mm } .jumlah td { padding: 2pt 6pt } .total td { border-top: .8pt solid #1b2420; border-bottom: 2.4pt double #1b2420; font-weight: bold; font-size: 11.5pt; padding: 4pt 6pt }
.pisah { page-break-after: always }
</style></head><body>
@foreach ($semua as $d)
@php
    $u = $d->perusahaan; $w = preg_match('/^#[0-9a-f]{6}$/i', (string) $u->setelan('faktur.warna')) ? $u->setelan('faktur.warna') : '#0c6b52'; $gaya = $u->setelan('faktur.gaya', 'ledger');
    $harga = ! in_array($d->jenis, ['surat_jalan', 'penerimaan', 'permintaan_beli', 'permintaan_harga']); $jual = $d->info('sisi') === 'jual'; $logo = Cetak::gambar($u->logo); $qris = $d->jenis === 'faktur_jual' ? Cetak::gambar($u->setelan('faktur.qris')) : null; $bank = $d->jenis === 'faktur_jual' ? Cetak::rekening() : collect(); $adaDiskon = $d->baris->contains(fn ($b) => $b->diskon > 0);
@endphp
<div class="{{ $gaya }} {{ $loop->last ? '' : 'pisah' }}">
    <table style="border-bottom: 2.5pt solid {{ $w }}"><tr>
        <td style="width:58%; padding-bottom: 5mm">@if ($logo)<img src="{{ $logo }}" style="max-height: 17mm; max-width: 60mm; margin-bottom: 2mm"><br>@endif<span class="tebal" style="font-size: 12.5pt">{{ $u->nama }}</span><br><span class="redup kecil">{{ implode(', ', array_filter([$u->alamat, $u->kota])) }}@if ($u->telepon || $u->email)<br>{{ implode(', ', array_filter([$u->telepon, $u->email, $u->situs])) }}@endif @if ($u->npwp)<br>NPWP {{ $u->npwp }}@endif</span></td>
        <td class="k"><h1 style="color: {{ $w }}">{{ $d->info('label') }}</h1><span class="tebal" style="font-size: 11pt">{{ $d->nomor }}</span></td>
    </tr></table>
    <table style="margin-top: 5mm"><tr>
        <td style="width:55%"><span class="redup kecil">{{ $jual ? 'Kepada' : 'Pemasok' }}</span><br><span class="tebal">{{ $d->namaKontak() }}</span><br><span class="kecil">{!! nl2br(e(implode("\n", array_filter([$d->kontak?->alamat, $d->kontak?->kota, $d->kontak?->telepon, $d->kontak?->npwp ? 'NPWP '.$d->kontak->npwp : null])))) !!}</span></td>
        <td><table>@foreach (array_filter(['Tanggal' => $d->tanggal->translatedFormat('j F Y'), $d->jenis === 'penawaran' ? 'Berlaku sampai' : 'Jatuh tempo' => in_array($d->jenis, ['faktur_jual', 'faktur_beli', 'biaya', 'penawaran']) ? $d->jatuh_tempo?->translatedFormat('j F Y') : null, 'Referensi' => $d->referensi, 'Tenaga penjual' => $d->sales?->nama, 'Faktur pajak' => $d->nomor_faktur_pajak]) as $l => $v)<tr><td class="redup" style="width:32mm">{{ $l }}</td><td>{{ $v }}</td></tr>@endforeach</table></td>
    </tr></table>
    <table class="isi"><thead><tr @if ($gaya === 'klasik') style="background: {{ $w }}" @endif>
        @php $th = $gaya === 'klasik' ? "background: {$w}; color: #fff" : ''; @endphp
        <th style="width: 6mm; {{ $th }}">No</th><th style="{{ $th }}">Keterangan</th><th class="k" style="{{ $th }}">Jumlah</th>@if ($harga)<th class="k" style="{{ $th }}">Harga</th>@if ($adaDiskon)<th class="k" style="{{ $th }}">Diskon</th>@endif<th class="k" style="{{ $th }}">Nilai</th>@endif
    </tr></thead><tbody>
        @foreach ($d->baris as $n => $b)<tr><td>{{ $n + 1 }}</td><td>{{ $b->deskripsi ?: $b->produk?->namaLengkap() }}@if ($b->seri)<br><span class="redup kecil">Seri {{ str_replace(["\r\n", "\n"], ', ', $b->seri) }}</span>@endif @if ($b->batch)<br><span class="redup kecil">Batch {{ $b->batch }}</span>@endif</td><td class="k a">{{ Uang::tulisQty($b->qty) }} {{ $b->satuan }}</td>@if ($harga)<td class="k a">{{ Uang::tulis($b->harga) }}</td>@if ($adaDiskon)<td class="k a">{{ $b->diskon ? ($b->diskon_persen ? Uang::tulisQty($b->diskon_persen).'%' : Uang::tulis($b->diskon)) : '' }}</td>@endif<td class="k a">{{ Uang::tulis($b->jumlah) }}</td>@endif</tr>@endforeach
    </tbody></table>
    @if ($harga)
        <table class="jumlah">@foreach (array_filter(['Subtotal' => $d->subtotal, 'Diskon' => -$d->diskon, 'Ongkos kirim' => $d->ongkir, 'PPN' => $d->pajak, 'Pembulatan' => $d->pembulatan, 'Potongan PPh' => -$d->potongan_pajak]) as $l => $v)<tr><td class="redup">{{ $l }}</td><td class="k a">{{ Uang::tulis($v) }}</td></tr>@endforeach
            <tr class="total"><td>Total</td><td class="k a">{{ Uang::rp($d->total, $d->mata_uang) }}</td></tr>
            @if (in_array($d->jenis, ['faktur_jual', 'faktur_beli', 'biaya']) && $d->terbayar)<tr><td class="redup">Sudah dibayar</td><td class="k a">{{ Uang::tulis($d->terbayar) }}</td></tr><tr class="tebal"><td>Sisa</td><td class="k a">{{ Uang::tulis($d->sisa()) }}</td></tr>@endif</table>
        @if ($d->mata_uang === 'IDR' && $jual)<p class="kecil" style="margin: 3mm 0 0"><span class="redup">Terbilang:</span> <em>{{ ucfirst(Uang::terbilang($d->total)) }}</em></p>@endif
    @endif
    <table style="margin-top: 7mm; page-break-inside: avoid"><tr>
        <td style="width: 62%; padding-right: 8mm" class="kecil">
            @if ($bank->isNotEmpty() && $d->status !== 'lunas')<span class="tebal">Pembayaran ke</span><br>@foreach ($bank as $x){{ $x->nama }}: <span class="tebal">{{ $x->nomor_rekening }}</span><br>@endforeach<br>@endif
            @if ($d->catatan){!! nl2br(e($d->catatan)) !!}<br><br>@endif @if ($d->syarat)<span class="redup">{!! nl2br(e($d->syarat)) !!}</span>@endif
        </td>
        <td style="text-align: center">@if ($qris && $d->status !== 'lunas')<img src="{{ $qris }}" style="width: 30mm"><br><span class="kecil redup">Pindai QRIS</span>@elseif ($d->status === 'lunas')<span style="border: 1.6pt solid {{ $w }}; color: {{ $w }}; padding: 3pt 12pt; font-weight: bold; font-size: 13pt">LUNAS</span>@else<span class="kecil">{{ $u->kota ? $u->kota.', ' : '' }}{{ $d->tanggal->translatedFormat('j F Y') }}</span><br><br><br><br><span style="border-top: .6pt solid #1b2420; padding: 0 12mm" class="kecil">{{ $d->jenis === 'surat_jalan' ? 'Penerima' : $u->nama }}</span>@endif</td>
    </tr></table>
    @if ($k = $u->setelan('faktur.catatan_kaki'))<p class="kecil redup" style="margin-top: 5mm; text-align: center">{{ $k }}</p>@endif
</div>
@endforeach
</body></html>
