@extends('layouts.app', ['judul' => $b->nomor])
@php use App\Akuntansi\Uang; use App\Akuntansi\Konteks; $terima = $b->arah === 'terima'; @endphp
@section('isi')
<x-kepala :judul="($terima ? 'Penerimaan ' : 'Pembayaran ').$b->nomor" :kembali="['/pembayaran', 'Pembayaran']">
    <a href="/pembayaran/{{ $b->id }}/kuitansi" target="_blank" class="tbl"><x-ikon n="printer" />Kuitansi</a>
    @if ($b->status !== 'batal' && Konteks::boleh('kas.hapus'))<form method="post" action="/pembayaran/{{ $b->id }}/batal" data-tanya="Batalkan pembayaran ini? Fakturnya kembali terbuka.">@csrf<button class="tbl tbl-bahaya">Batalkan</button></form>@endif
</x-kepala>
<div class="lembar max-w-4xl">
    <dl class="grid gap-3 p-4 sm:grid-cols-3">
        @foreach (array_filter(['Kontak' => $b->kontak?->nama ?? 'Umum', 'Tanggal' => $b->tanggal->translatedFormat('j F Y'), 'Status' => $b->status === 'batal' ? 'Batal' : 'Tercatat', 'Cara bayar' => \App\Models\Pembayaran::METODE[$b->metode] ?? ucfirst($b->metode), 'Akun' => $b->akunKas?->namaLengkap(), 'Referensi' => $b->referensi, 'Giro' => $b->giro ? $b->giro->nomor.', jatuh tempo '.$b->giro->jatuh_tempo->translatedFormat('j M Y') : null, 'Catatan' => $b->catatan]) as $l => $v)<div><dt class="text-sm text-tinta2">{{ $l }}</dt><dd class="font-medium">{{ $v }}</dd></div>@endforeach
    </dl>
    <div class="bungkus-lajur border-t border-garis2"><table class="lajur"><thead><tr><th>Dokumen</th><th class="kanan">Dilunasi</th><th class="kanan">Diskon</th><th class="kanan">PPh dipotong</th></tr></thead><tbody>
        @foreach ($b->alokasi as $a)<tr><td><a class="font-medium" href="/dokumen/{{ $a->dokumen_id }}">{{ $a->dokumen->nomor }}</a></td><td class="kanan">{{ Uang::tulis($a->jumlah) }}</td><td class="kanan">{{ $a->diskon ? Uang::tulis($a->diskon) : '' }}</td><td class="kanan">{{ $a->potongan ? Uang::tulis($a->potongan) : '' }}</td></tr>@endforeach
        @if ($b->uang_muka)<tr><td>Uang muka</td><td class="kanan">{{ Uang::tulis($b->uang_muka) }}</td><td></td><td></td></tr>@endif
        @if ($b->biaya_admin)<tr><td>Biaya admin</td><td class="kanan">{{ Uang::tulis($b->biaya_admin) }}</td><td></td><td></td></tr>@endif
        <tr class="baris-total"><td>{{ $terima ? 'Uang masuk' : 'Uang keluar' }}</td><td class="kanan">{{ Uang::rp($b->jumlah, $b->mata_uang) }}</td><td></td><td></td></tr>
    </tbody></table></div>
</div>
<x-jurnal :jurnal="$jurnal" />
@endsection
