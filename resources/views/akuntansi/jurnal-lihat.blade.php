@extends('layouts.app', ['judul' => $j->nomor])
@php use App\Models\Jurnal; use App\Akuntansi\Uang; $boleh = \App\Akuntansi\Konteks::boleh('akuntansi.buat'); @endphp
@section('isi')
<x-kepala :judul="$j->nomor" :sub="(Jurnal::JENIS[$j->jenis] ?? $j->jenis).', '.$j->tanggal->translatedFormat('j F Y')" :kembali="['/jurnal', 'Jurnal']">
    @if ($url)<a href="{{ $url }}" class="tbl">Buka transaksinya</a>@endif
    @if ($boleh)
        @if ($j->status === 'draf')<form method="post" action="/jurnal/{{ $j->id }}/posting">@csrf<button class="tbl tbl-utama">Catat jurnal</button></form>@endif
        @if ($j->manual())
            @if ($j->status !== 'batal')<a href="/jurnal/{{ $j->id }}/ubah" class="tbl"><x-ikon n="pencil" />Ubah</a>@endif
            <a href="/jurnal/baru?salin={{ $j->id }}" class="tbl"><x-ikon n="copy" />Salin</a><a href="/berulang?jurnal={{ $j->id }}" class="tbl"><x-ikon n="repeat" />Jadikan berulang</a>
        @endif
        @if ($j->status !== 'batal' && ($j->manual() || ! $j->sumber_type))<form method="post" action="/jurnal/{{ $j->id }}/batal" data-tanya="{{ $j->status === 'draf' ? 'Hapus draf ini?' : 'Batalkan jurnal ini?' }}">@csrf<button class="tbl tbl-bahaya">{{ $j->status === 'draf' ? 'Hapus draf' : 'Batalkan' }}</button></form>@endif
    @endif
</x-kepala>
@if ($j->status !== 'posting')<p class="mb-3"><span class="cap {{ $j->status === 'draf' ? 'cap-kuning' : 'cap-abu' }}">{{ $j->status === 'draf' ? 'Draf, belum masuk buku' : 'Dibatalkan' }}</span></p>@endif
@if ($j->keterangan)<p class="mb-4">{{ $j->keterangan }}</p>@endif
<div class="lembar bungkus-lajur"><table class="lajur"><thead><tr><th>Akun</th><th>Kontak</th><th>Keterangan</th><th class="kanan">Debit</th><th class="kanan">Kredit</th></tr></thead><tbody>
    @foreach ($j->baris as $b)<tr><td class="{{ $b->kredit ? 'pl-10!' : '' }}"><a href="/laporan/buku_besar?akun_id={{ $b->akun_id }}">{{ $b->akun->namaLengkap() }}</a></td><td>{{ $b->kontak?->nama }}</td><td>{{ $b->keterangan }}</td><td class="kanan">{{ $b->debit ? Uang::tulis($b->debit, true) : '' }}</td><td class="kanan">{{ $b->kredit ? Uang::tulis($b->kredit, true) : '' }}</td></tr>@endforeach
    <tr class="baris-total"><td colspan="3">Jumlah</td><td class="kanan">{{ Uang::tulis($j->baris->sum('debit'), true) }}</td><td class="kanan">{{ Uang::tulis($j->baris->sum('kredit'), true) }}</td></tr>
</tbody></table></div>
<p class="mt-3 text-sm text-tinta2">Dicatat {{ $j->created_at->translatedFormat('j F Y H:i') }}{{ $j->pembuat ? ' oleh '.$j->pembuat->name : '' }}.{{ $j->balik_pada ? ' Dibalik otomatis '.$j->balik_pada->translatedFormat('j F Y').'.' : '' }}</p>
<x-lampiran jenis="Jurnal" :id="$j->id" :data="$lampiran" :boleh="$boleh" />
@endsection
