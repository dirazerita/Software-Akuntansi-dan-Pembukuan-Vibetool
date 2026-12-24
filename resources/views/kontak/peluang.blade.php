@extends('layouts.app', ['judul' => 'Peluang penjualan'])
@php use App\Akuntansi\Uang; use App\Http\Controllers\RelasiController as R; $boleh = \App\Akuntansi\Konteks::boleh('kontak.buat'); @endphp
@section('isi')
<x-kepala judul="Peluang penjualan" sub="Calon transaksi dari kenalan pertama sampai jadi." />
@if ($tindak->isNotEmpty())<section class="lembar mb-4"><h2 class="lembar-kepala">Tindak lanjut</h2>@foreach ($tindak as $a)<div class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-2 last:border-0"><span><a class="font-medium hover:text-aksen hover:underline" href="/kontak/{{ $a->kontak_id }}">{{ $a->kontak?->nama }}</a><span class="block text-sm text-tinta2">{{ Str::limit($a->isi, 90) }}</span></span><span class="flex items-center gap-2"><span class="cap {{ $a->tindak_lanjut->lt(today()) ? 'cap-merah' : 'cap-kuning' }}">{{ $a->tindak_lanjut->translatedFormat('j M') }}</span>@if ($boleh)<form method="post" action="/aktivitas/{{ $a->id }}/selesai">@csrf<button class="tbl tbl-kecil">Selesai</button></form>@endif</span></div>@endforeach</section>@endif
<div class="grid grid-flow-col gap-3 overflow-x-auto pb-2 auto-cols-[minmax(15rem,1fr)]">
    @foreach (R::TAHAP as $t => $n)@php $isi = $data[$t] ?? collect(); @endphp
        <section class="lembar self-start"><div class="lembar-kepala"><h2>{{ $n }} <span class="font-normal text-tinta3">{{ $isi->count() ?: '' }}</span></h2><span class="angka text-sm text-tinta2">{{ $isi->sum('nilai') ? Uang::tulis($isi->sum('nilai')) : '' }}</span></div>
            @forelse ($isi as $p)<details class="border-b border-garis2 last:border-0"><summary class="cursor-pointer list-none px-3 py-2.5 hover:bg-lembar2"><span class="block font-semibold">{{ $p->nama }}</span><span class="flex justify-between text-sm text-tinta2"><span>{{ $p->kontak?->nama }}</span><span class="angka">{{ Uang::tulis($p->nilai) }}</span></span></summary>
                <div class="space-y-2 px-3 pb-3 text-sm">@if ($p->perkiraan_tutup)<p>Perkiraan jadi {{ $p->perkiraan_tutup->translatedFormat('j M Y') }}</p>@endif @if ($p->catatan)<p class="whitespace-pre-line text-tinta2">{{ $p->catatan }}</p>@endif
                    @if ($boleh)<form method="post" action="/peluang/{{ $p->id }}/tahap" class="flex gap-2">@csrf<select name="tahap" class="isian" aria-label="Pindah tahap">@foreach (R::TAHAP as $a => $v)<option value="{{ $a }}" @selected($a === $t)>{{ $v }}</option>@endforeach</select><button class="tbl tbl-kecil">Pindah</button></form>@endif
                    @if ($p->kontak_id && \App\Akuntansi\Konteks::boleh('penjualan.buat'))<a class="tautan" href="/dokumen/baru/penawaran?kontak={{ $p->kontak_id }}">Buat penawaran</a>@endif</div></details>
            @empty<p class="px-3 py-4 text-sm text-tinta3">Kosong</p>@endforelse
        </section>
    @endforeach
</div>
@if ($boleh)<form method="post" action="/peluang" class="lembar mt-4"><h2 class="lembar-kepala">Tambah peluang</h2><div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">@csrf<x-isian nama="nama" label="Nama peluang" wajib /><x-pilihan nama="kontak_id" label="Kontak" :dari="$kontak" /><x-isian nama="nilai" label="Perkiraan nilai" tipe="uang" /><x-pilihan nama="tahap" label="Tahap" :dari="R::TAHAP" wajib /><x-pilihan nama="sales_id" label="Tenaga penjual" :dari="$sales" /><x-isian nama="perkiraan_tutup" label="Perkiraan jadi" tipe="date" /><x-isian nama="catatan" label="Catatan" lebar="sm:col-span-2" /><button class="tbl tbl-utama w-fit self-end">Simpan peluang</button></div></form>@endif
@endsection
