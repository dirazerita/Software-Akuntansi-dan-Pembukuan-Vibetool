@extends('layouts.app', ['judul' => 'Mutasi '.$a->nama])
@php use App\Akuntansi\Uang; use App\Akuntansi\Konteks; $boleh = Konteks::boleh('kas.buat'); @endphp
@section('isi')
<x-kepala :judul="'Mutasi '.$a->nama" :sub="'Saldo buku '.Uang::rp($saldo)" :kembali="['/kas', 'Kas dan bank']"><a href="/data/aturan-bank" class="tbl">Aturan otomatis</a><a href="/kas/{{ $a->id }}/rekonsiliasi" class="tbl">Rekonsiliasi</a></x-kepala>
@if ($boleh)<form method="post" action="/kas/{{ $a->id }}/mutasi" enctype="multipart/form-data" class="lembar mb-4 flex flex-wrap items-end gap-3 p-4">@csrf<x-isian nama="berkas" label="Berkas mutasi dari internet banking (CSV atau Excel)" tipe="file" wajib accept=".csv,.txt,.xls,.xlsx" lebar="min-w-64 flex-1 max-w-md" /><button class="tbl tbl-utama"><x-ikon n="upload" />Impor mutasi</button><p class="basis-full text-sm text-tinta2">Baris yang sudah pernah diimpor dilewati, jadi aman mengunggah periode yang sama lagi.</p></form>@endif
@php $sambung = \App\Models\Sambungan::where('golongan', 'bank')->where('akun_id', $a->id)->where('aktif', true)->get(); @endphp
@foreach ($sambung as $s)<div class="lembar mb-4 flex flex-wrap items-center justify-between gap-3 p-4"><p class="{{ $s->galat ? 'text-merah' : 'text-tinta2' }}"><span class="font-semibold text-tinta">{{ $s->nama }}</span> {{ $s->galat ?: ($s->terakhir_pada ? 'terakhir diambil '.$s->terakhir_pada->diffForHumans().'.' : 'belum pernah mengambil mutasi.') }}</p>@if ($boleh)<form method="post" action="/sambungan/{{ $s->id }}/tarik">@csrf<button class="tbl"><x-ikon n="refresh-cw" />Ambil sekarang</button></form>@endif</div>@endforeach
@if ($sambung->isEmpty() && Konteks::boleh('pengaturan.buat'))<p class="mb-4 text-sm text-tinta2">Tidak ingin mengunggah berkas? <a class="tautan" href="/sambungan">Sambungkan rekening</a> supaya mutasinya masuk sendiri.</p>@endif
<div class="lembar">
    <div class="flex flex-wrap gap-2 border-b border-garis2 p-3">@foreach (['baru' => 'Belum dicocokkan', 'cocok' => 'Sudah cocok', 'abaikan' => 'Diabaikan', 'semua' => 'Semua'] as $k => $v)<a href="?status={{ $k }}" class="tbl tbl-kecil {{ (request('status') ?: 'baru') === $k ? 'tbl-utama' : '' }}">{{ $v }}</a>@endforeach</div>
    @forelse ($data as $m)
        <div class="grid gap-3 border-b border-garis2 p-4 last:border-0 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
            <div class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="block text-sm text-tinta2">{{ $m->tanggal->translatedFormat('j M Y') }}</span><span class="block break-words">{{ $m->keterangan }}</span>@if ($m->sumber)<span class="text-xs text-tinta3">{{ $m->sumber === 'simulasi' ? 'Simulasi' : 'Otomatis' }}</span>@endif</span><span class="angka text-lg font-semibold {{ $m->jumlah < 0 ? 'text-merah' : 'text-aksen2' }}">{{ $m->jumlah > 0 ? '+' : '' }}{{ Uang::tulis($m->jumlah) }}</span></div>
            <div class="space-y-2">
                @if ($m->status !== 'baru')<div class="flex items-center gap-2"><span class="cap {{ $m->status === 'cocok' ? 'cap-hijau' : 'cap-abu' }}">{{ $m->status === 'cocok' ? 'Sudah cocok' : 'Diabaikan' }}</span>@if ($boleh)<form method="post" action="/mutasi/{{ $m->id }}/lepas">@csrf<button class="tbl tbl-kecil">Lepas</button></form>@endif</div>
                @elseif ($boleh)
                    @foreach ($calon[$m->id]['buku'] as $b)<form method="post" action="/mutasi/{{ $m->id }}/cocok" class="flex items-center justify-between gap-2 rounded border border-aksen/40 bg-aksenmuda px-3 py-1.5">@csrf<input type="hidden" name="jurnal_baris_id" value="{{ $b->id }}"><span class="truncate text-sm">{{ $b->jurnal->nomor }}, {{ $b->tanggal->translatedFormat('j M') }}, {{ $b->jurnal->keterangan }}</span><button class="tbl tbl-kecil tbl-utama">Cocok</button></form>@endforeach
                    @foreach ($calon[$m->id]['faktur'] as $f)<form method="post" action="/mutasi/{{ $m->id }}/faktur" class="flex items-center justify-between gap-2 rounded border border-garis px-3 py-1.5">@csrf<input type="hidden" name="dokumen_id" value="{{ $f->id }}"><span class="truncate text-sm">{{ $f->nomor }}, {{ $f->namaKontak() }}</span><button class="tbl tbl-kecil">Lunasi faktur ini</button></form>@endforeach
                    <form method="post" action="/mutasi/{{ $m->id }}/catat" class="flex items-end gap-2">@csrf<x-cari nama="akun_id" :daftar="$akun" :nilai="$calon[$m->id]['aturan']?->akun_id" lebar="min-w-0 flex-1" contoh="Catat ke akun" /><button class="tbl">Catat</button><button class="tbl" formaction="/mutasi/{{ $m->id }}/abaikan">Abaikan</button></form>
                @endif
            </div>
        </div>
    @empty<x-kosong ikon="landmark" judul="Tidak ada mutasi di sini">{{ (request('status') ?: 'baru') === 'baru' ? 'Impor berkas mutasi dari bank untuk mulai mencocokkan.' : '' }}</x-kosong>@endforelse
</div>
<x-halaman :data="$data" />
@if ($rekon->isNotEmpty())
    <section class="lembar mt-4"><h2 class="lembar-kepala">Rekonsiliasi</h2>@foreach ($rekon as $i => $k)<div class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-2 last:border-0"><span>{{ $k->tanggal->translatedFormat('j F Y') }}</span><span class="flex items-center gap-3"><x-uang :n="$k->saldo_bank" />@if (! $i && Konteks::boleh('kas.hapus'))<form method="post" action="/rekonsiliasi/{{ $k->id }}" data-tanya="Batalkan rekonsiliasi ini?">@csrf @method('delete')<button class="tbl tbl-kecil tbl-bahaya">Batalkan</button></form>@endif</span></div>@endforeach</section>
@endif
@endsection
