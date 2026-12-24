@extends('layouts.app', ['judul' => $d->nomor, 'jenisMenu' => $d->jenis])
@php
    use App\Akuntansi\Uang; use App\Akuntansi\Konteks; use App\Models\Dokumen;
    $m = Dokumen::modul($d->jenis); $ubah = Konteks::boleh($m.'.buat'); $sah = in_array($d->status, Dokumen::SAH); $jual = $d->info('sisi') === 'jual';
    $tagihan = in_array($d->jenis, ['faktur_jual', 'faktur_beli', 'biaya']); $terbuka = in_array($d->status, Dokumen::TERBUKA);
    $berbagi = $sah && ($jual || in_array($d->jenis, ['permintaan_harga', 'pesanan_beli'])); $pihak = $jual ? 'pelanggan' : 'pemasok';
    $berharga = ! in_array($d->jenis, ['surat_jalan', 'penerimaan', 'permintaan_beli']);
@endphp
@section('isi')
<x-kepala :judul="$d->info('label').' '.$d->nomor" :kembali="['/dokumen/daftar/'.$d->jenis, $d->info('label')]">
    @if ($ubah && $d->status === 'draf')<form method="post" action="/dokumen/{{ $d->id }}/sahkan">@csrf<button class="tbl tbl-utama"><x-ikon n="check" />Catat</button></form>@endif
    @if ($tagihan && $terbuka && $d->kontak_id && Konteks::boleh('kas.buat'))<a href="/bayar/{{ $jual ? 'terima' : 'bayar' }}?dokumen={{ $d->id }}" class="tbl tbl-utama"><x-ikon n="banknote" />{{ $jual ? 'Terima pembayaran' : 'Bayar' }}</a>@endif
    @if ($ubah && $sah)
        @foreach ($d->info('lanjut') as $l)@if ($l !== 'retur_jual' && $l !== 'retur_beli' && $d->status !== 'selesai')<a href="/dokumen/baru/{{ $l }}?asal={{ $d->id }}" class="tbl">Buat {{ mb_strtolower(Dokumen::JENIS[$l]['label']) }}</a>@endif @endforeach
    @endif
    <details class="relative" x-data @click.outside="$el.open = false">
        <summary class="tbl list-none [&::-webkit-details-marker]:hidden"><x-ikon n="send" />Kirim dan cetak<x-ikon n="chevron-down" /></summary>
        <div class="lembar absolute right-0 z-20 mt-1 w-64 py-1 shadow-lg max-sm:right-auto max-sm:left-0">
            @foreach (['a4' => 'Cetak A4', 'a5' => 'Cetak A5', '80' => 'Struk 80 mm', '58' => 'Struk 58 mm'] as $k => $v)<a href="/dokumen/{{ $d->id }}/cetak?ukuran={{ $k }}" target="_blank" class="flex items-center gap-2 px-3 py-2 hover:bg-lembar2"><x-ikon n="printer" class="h-4 w-4" />{{ $v }}</a>@endforeach
            @if ($berbagi)
                <a href="https://wa.me/{{ $nomorWa }}?text={{ rawurlencode($pesanWa) }}" target="_blank" rel="noopener" class="flex items-center gap-2 border-t border-garis2 px-3 py-2 hover:bg-lembar2"><x-ikon n="message-circle" class="h-4 w-4" />Buka di WhatsApp</a>
                @if (\App\Models\Integrasi::where('jenis', 'whatsapp')->where('aktif', true)->exists())<form method="post" action="/dokumen/{{ $d->id }}/wa">@csrf<button class="flex w-full items-center gap-2 px-3 py-2 hover:bg-lembar2"><x-ikon n="send" class="h-4 w-4" />Kirim WhatsApp otomatis</button></form>@endif
                <button type="button" class="flex w-full items-center gap-2 px-3 py-2 hover:bg-lembar2" @click="navigator.clipboard.writeText('{{ url('/f/'.$d->token) }}'); $el.lastElementChild.textContent = 'Tautan disalin'"><x-ikon n="copy" class="h-4 w-4" /><span>Salin tautan untuk {{ $pihak }}</span></button>
                <a href="/f/{{ $d->token }}" target="_blank" class="flex items-center gap-2 px-3 py-2 hover:bg-lembar2"><x-ikon n="eye" class="h-4 w-4" />Lihat seperti {{ $pihak }}</a>
            @endif
        </div>
    </details>
    <details class="relative" x-data @click.outside="$el.open = false">
        <summary class="tbl tbl-ikon list-none [&::-webkit-details-marker]:hidden" aria-label="Tindakan lain"><x-ikon n="ellipsis-vertical" /></summary>
        <div class="lembar absolute right-0 z-20 mt-1 w-60 py-1 shadow-lg">
            @if ($ubah && $d->status !== 'batal')<a href="/dokumen/{{ $d->id }}/ubah" class="flex items-center gap-2 px-3 py-2 hover:bg-lembar2"><x-ikon n="pencil" class="h-4 w-4" />Ubah</a>@endif
            @if ($ubah)<a href="/dokumen/baru/{{ $d->jenis }}?salin={{ $d->id }}" class="flex items-center gap-2 px-3 py-2 hover:bg-lembar2"><x-ikon n="copy" class="h-4 w-4" />Salin menjadi baru</a>@endif
            @if ($ubah && $sah && array_intersect($d->info('lanjut'), ['retur_jual', 'retur_beli']))<a href="/dokumen/baru/{{ $jual ? 'retur_jual' : 'retur_beli' }}?asal={{ $d->id }}" class="flex items-center gap-2 px-3 py-2 hover:bg-lembar2"><x-ikon n="undo-2" class="h-4 w-4" />Buat retur</a>@endif
            @if (Konteks::boleh('akuntansi.buat') && $d->info('jurnal'))<a href="/berulang?dokumen={{ $d->id }}" class="flex items-center gap-2 px-3 py-2 hover:bg-lembar2"><x-ikon n="repeat" class="h-4 w-4" />Jadikan berulang</a>@endif
            @if (Konteks::boleh($m.'.hapus') && $sah)<form method="post" action="/dokumen/{{ $d->id }}/batal" data-tanya="Batalkan {{ $d->nomor }}? Jurnal dan stoknya ikut dibatalkan.">@csrf<button class="flex w-full items-center gap-2 border-t border-garis2 px-3 py-2 text-merah hover:bg-merahmuda"><x-ikon n="x" class="h-4 w-4" />Batalkan</button></form>@endif
            @if (Konteks::boleh($m.'.hapus') && in_array($d->status, ['draf', 'ditolak']))<form method="post" action="/dokumen/{{ $d->id }}/hapus" data-tanya="Hapus draf ini?">@csrf<button class="flex w-full items-center gap-2 border-t border-garis2 px-3 py-2 text-merah hover:bg-merahmuda"><x-ikon n="trash-2" class="h-4 w-4" />Hapus draf</button></form>@endif
        </div>
    </details>
</x-kepala>

@if ($d->status === 'menunggu')
    <div class="mb-4 rounded-md border border-sorot bg-kuningmuda p-4 text-kuning">
        <p class="font-semibold">Menunggu persetujuan {{ $giliran?->peran?->nama }}.</p>
        @if ($bolehPutus)<div class="mt-3 flex flex-wrap items-end gap-2"><form method="post" action="/dokumen/{{ $d->id }}/setujui" class="flex flex-wrap items-end gap-2" x-data>@csrf<input name="catatan" class="isian w-64" placeholder="Catatan, boleh kosong" aria-label="Catatan persetujuan"><button class="tbl tbl-utama">Setujui</button><button class="tbl tbl-bahaya" formaction="/dokumen/{{ $d->id }}/tolak">Tolak</button></form></div>@endif
    </div>
@endif
@if ($d->meta['jawaban'] ?? null)<p class="mb-4 rounded-md border border-garis px-4 py-2.5 {{ $d->meta['jawaban'] === 'setuju' ? 'bg-aksenmuda text-aksen2' : 'bg-merahmuda text-merah' }}">{{ $jual ? ($d->meta['jawaban'] === 'setuju' ? 'Pelanggan menyetujui penawaran ini.' : 'Pelanggan menolak penawaran ini.') : ($d->meta['jawaban'] === 'setuju' ? 'Pemasok menyanggupi pesanan ini.' : 'Pemasok menolak pesanan ini.') }} @if ($d->meta['kirim_pada'] ?? null)Barang dikirim {{ \Illuminate\Support\Carbon::parse($d->meta['kirim_pada'])->translatedFormat('j M Y') }}. @endif @if ($d->meta['catatan_pemasok'] ?? null){{ $d->meta['catatan_pemasok'] }} @endif Dijawab oleh {{ $d->meta['dijawab_oleh'] }}, {{ \Illuminate\Support\Carbon::parse($d->meta['dijawab_pada'])->translatedFormat('j M Y H.i') }}.</p>@endif

@if ($d->meta['dari_portal'] ?? null)<p class="mb-4 rounded-md border border-sorot bg-kuningmuda px-4 py-2.5 text-kuning">Tagihan ini dikirim pemasok lewat portal sebesar {{ Uang::rp($d->meta['jumlah_pemasok']) }}. Cocokkan dengan lampirannya, dan periksa akun atau barangnya sebelum dicatat.</p>@endif
@include('dokumen.tawaran')
<div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
    <div class="lembar">
        <div class="grid gap-x-6 gap-y-3 border-b border-garis2 p-4 sm:grid-cols-3">
            <div class="sm:col-span-2"><p class="text-sm text-tinta2">{{ $jual ? 'Pelanggan' : 'Pemasok' }}</p><p class="text-lg font-bold">@if ($d->kontak_id && Konteks::boleh('kontak.lihat'))<a href="/kontak/{{ $d->kontak_id }}" class="hover:text-aksen hover:underline">{{ $d->namaKontak() }}</a>@else{{ $d->namaKontak() }}@endif</p>@if ($d->kontak?->alamat)<p class="text-tinta2">{{ $d->kontak->alamat }}{{ $d->kontak->kota ? ', '.$d->kontak->kota : '' }}</p>@endif</div>
            <div><p class="text-sm text-tinta2">Status</p><span class="cap cap-{{ $d->warnaStatus() }} mt-1">{{ $d->labelStatus() }}</span></div>
            @foreach (array_filter(['Tanggal' => $d->tanggal->translatedFormat('j F Y'), ($d->jenis === 'penawaran' ? 'Berlaku sampai' : 'Jatuh tempo') => $tagihan || $d->jenis === 'penawaran' ? $d->jatuh_tempo?->translatedFormat('j F Y') : null, 'Referensi' => $d->referensi, 'Gudang' => $d->gudang && ! in_array($d->jenis, ['biaya', 'kas_masuk']) ? $d->gudang->nama : null, 'Tenaga penjual' => $d->sales?->nama, 'Proyek' => $d->proyek?->nama, 'Departemen' => $d->departemen?->nama, 'Cabang' => $d->cabang?->nama, 'Kurs' => $d->mata_uang !== $usaha->mata_uang ? $d->mata_uang.' '.Uang::tulisQty($d->kurs) : null, 'Kas' => $d->akunKas?->nama, 'Nomor faktur pajak' => $d->nomor_faktur_pajak, 'Alasan' => $d->alasan]) as $l => $v)<div><p class="text-sm text-tinta2">{{ $l }}</p><p class="font-medium">{{ $v }}</p></div>@endforeach
            @foreach ((array) $d->kustom as $k => $v)@if ($v)<div><p class="text-sm text-tinta2">{{ \App\Models\KolomKustom::where('kunci', $k)->value('nama') ?? $k }}</p><p class="font-medium">{{ $v }}</p></div>@endif @endforeach
        </div>
        <div class="bungkus-lajur"><table class="lajur">
            <thead><tr><th class="min-w-40">Keterangan</th>@unless (in_array($d->jenis, ['biaya', 'kas_masuk']))<th class="kanan">Jumlah</th>@endunless @if ($berharga)@unless (in_array($d->jenis, ['biaya', 'kas_masuk']))<th class="kanan">Harga</th>@endunless<th>Pajak</th><th class="kanan">Nilai</th>@endif</tr></thead>
            <tbody>
                @foreach ($d->baris as $b)
                    <tr>
                        <td>@if ($b->produk)<a href="/produk/{{ $b->produk_id }}" class="font-medium">{{ $b->deskripsi ?: $b->produk->namaLengkap() }}</a><span class="block text-sm text-tinta3">{{ $b->produk->kode }}{{ $b->batch ? ', batch '.$b->batch : '' }}{{ $b->kedaluwarsa ? ', kedaluwarsa '.$b->kedaluwarsa->translatedFormat('j M Y') : '' }}{{ $b->seri ? ', seri '.str_replace(["\r\n", "\n"], ', ', $b->seri) : '' }}</span>@else<span class="font-medium">{{ $b->deskripsi ?: $b->akun?->nama }}</span>@if ($b->akun)<span class="block text-sm text-tinta3">{{ $b->akun->namaLengkap() }}</span>@endif @endif</td>
                        @unless (in_array($d->jenis, ['biaya', 'kas_masuk']))<td class="kanan">{{ Uang::tulisQty($b->qty) }} {{ $b->satuan }}@if ($sah && in_array($d->jenis, ['pesanan_jual', 'pesanan_beli', 'surat_jalan', 'penerimaan']) && ($b->qty_terpenuhi || $b->qty_ditagih))<span class="block text-sm text-tinta3">{{ $b->qty_terpenuhi ? ($jual ? 'dikirim ' : 'diterima ').Uang::tulisQty($b->qty_terpenuhi) : '' }} {{ $b->qty_ditagih ? 'ditagih '.Uang::tulisQty($b->qty_ditagih) : '' }}</span>@endif</td>@endunless
                        @if ($berharga)
                            @unless (in_array($d->jenis, ['biaya', 'kas_masuk']))<td class="kanan">{{ Uang::tulis($b->harga) }}@if ($b->diskon)<span class="block text-sm text-tinta3">diskon {{ $b->diskon_persen ? Uang::tulisQty($b->diskon_persen).'%' : Uang::tulis($b->diskon) }}</span>@endif</td>@endunless
                            <td class="text-sm">{{ $b->pajakRef?->nama }}@if ($b->potongRef)<span class="block">{{ $b->potongRef->nama }}</span>@endif</td><td class="kanan">{{ Uang::tulis($b->jumlah) }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        @if ($berharga)
            <dl class="ml-auto max-w-sm space-y-1.5 p-4">
                @foreach (array_filter(['Subtotal' => $d->subtotal, 'Diskon' => -$d->diskon, 'Ongkos kirim' => $d->ongkir, 'PPN' => $d->pajak, 'Pembulatan' => $d->pembulatan, 'Potongan PPh' => -$d->potongan_pajak]) as $l => $v)<div class="flex justify-between gap-4"><dt class="text-tinta2">{{ $l }}</dt><dd class="angka">{{ Uang::tulis($v) }}</dd></div>@endforeach
                <div class="flex justify-between gap-4 border-t border-tinta pt-1.5 text-lg font-bold"><dt>Total</dt><dd class="angka border-b-3 border-double border-tinta">{{ Uang::rp($d->total, $d->mata_uang) }}</dd></div>
                @if ($tagihan && $d->terbayar)<div class="flex justify-between gap-4"><dt class="text-tinta2">Sudah dibayar</dt><dd class="angka">{{ Uang::tulis($d->terbayar) }}</dd></div><div class="flex justify-between gap-4 font-bold"><dt>Sisa</dt><dd class="angka">{{ Uang::tulis($d->sisa()) }}</dd></div>@endif
            </dl>
        @endif
        @if ($d->catatan || $d->syarat)<div class="space-y-2 border-t border-garis2 p-4 whitespace-pre-line">@if ($d->catatan)<p>{{ $d->catatan }}</p>@endif @if ($d->syarat)<p class="text-tinta2">{{ $d->syarat }}</p>@endif</div>@endif
    </div>
    <div class="space-y-4 tanpa-cetak">
        @if ($d->asal || $d->lanjutan->isNotEmpty())
            <section class="lembar"><h2 class="lembar-kepala">Alur dokumen</h2>
                @foreach (collect([$d->asal])->filter()->concat($d->lanjutan) as $x)<a href="/dokumen/{{ $x->id }}" class="flex items-center justify-between gap-2 border-b border-garis2 px-4 py-2 last:border-0 hover:bg-lembar2"><span><span class="block text-sm text-tinta2">{{ $d->asal && $x->is($d->asal) ? 'Dari ' : 'Menjadi ' }}{{ mb_strtolower($x->info('label')) }}</span>{{ $x->nomor }}</span><span class="cap cap-{{ $x->warnaStatus() }}">{{ $x->labelStatus() }}</span></a>@endforeach
            </section>
        @endif
        @if ($d->alokasi->isNotEmpty())
            <section class="lembar"><h2 class="lembar-kepala">Pembayaran</h2>
                @foreach ($d->alokasi as $a)<a href="/pembayaran/{{ $a->pembayaran_id }}" class="flex justify-between gap-2 border-b border-garis2 px-4 py-2 last:border-0 hover:bg-lembar2"><span><span class="block text-sm text-tinta2">{{ $a->pembayaran->tanggal->translatedFormat('j M Y') }}</span>{{ $a->pembayaran->nomor }}</span><x-uang :n="$a->jumlah" :mata="$d->mata_uang" /></a>@endforeach
            </section>
        @endif
        @if ($berbagi && $surel)
            <section class="lembar"><h2 class="lembar-kepala">Kirim email</h2><form method="post" action="/dokumen/{{ $d->id }}/surel" class="flex gap-2 p-4">@csrf<input type="email" name="ke" value="{{ $d->kontak?->email }}" class="isian" required aria-label="Alamat email"><button class="tbl">Kirim</button></form></section>
        @endif
        @if ($usaha->pkp && $d->pajak && $ubah && in_array($d->jenis, ['faktur_jual', 'faktur_beli', 'biaya']))
            <section class="lembar"><h2 class="lembar-kepala">Nomor faktur pajak</h2><form method="post" action="/dokumen/{{ $d->id }}/nsfp" class="flex gap-2 p-4">@csrf<input name="nomor_faktur_pajak" value="{{ $d->nomor_faktur_pajak }}" class="isian" maxlength="30" aria-label="Nomor faktur pajak dari Coretax" placeholder="Dari Coretax"><button class="tbl">Simpan</button></form></section>
        @endif
        <section class="lembar"><h2 class="lembar-kepala">Riwayat</h2>
            <ul class="p-4 text-sm">
                @if ($d->dilihat_pada)<li class="pb-1.5">Dibuka {{ $pihak }} {{ $d->dilihat_pada->translatedFormat('j M Y H.i') }}</li>@endif
                @if ($d->dikirim_pada)<li class="pb-1.5">Dikirim {{ $d->dikirim_pada->translatedFormat('j M Y H.i') }}</li>@endif
                @foreach ($jejak as $j)<li class="pb-1.5 text-tinta2">{{ ['buat' => 'Dibuat', 'ubah' => 'Diubah', 'hapus' => 'Dihapus'][$j->aksi] ?? $j->aksi }} {{ $j->nama_user }}, {{ $j->created_at->translatedFormat('j M Y H.i') }}{{ $j->alasan ? '. '.$j->alasan : '' }}</li>@endforeach
            </ul>
        </section>
    </div>
</div>
<x-jurnal :jurnal="$jurnal" />
<x-lampiran jenis="Dokumen" :id="$d->id" :data="$lampiran" :boleh="$ubah" />
@endsection
