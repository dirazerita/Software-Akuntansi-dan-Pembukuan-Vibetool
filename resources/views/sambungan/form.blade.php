@extends('layouts.app', ['judul' => $s->exists ? $s->nama : 'Sambungan '.$k::LABEL])
@php use App\Akuntansi\Konteks; $boleh = Konteks::boleh('pengaturan.buat'); $isi = $s->isi ?? []; $m = $s->meta ?? []; @endphp
@section('isi')
<x-kepala :judul="$s->exists ? $s->nama : 'Sambungan '.$k::LABEL" :sub="$k::KET" :kembali="['/sambungan', 'Sambungan']">
    <span class="cap {{ $s->aktif ? ($s->galat ? 'cap-merah' : 'cap-hijau') : 'cap-abu' }}">{{ $s->aktif ? ($s->galat ? 'Gagal' : 'Aktif') : 'Belum aktif' }}</span>
    @if ($s->exists && $boleh)<form method="post" action="/sambungan/{{ $s->id }}/uji">@csrf<button class="tbl">Coba sambungan</button></form>@endif
    @if ($s->aktif && $s->golongan !== 'pajak')<form method="post" action="/sambungan/{{ $s->id }}/tarik">@csrf<button class="tbl tbl-utama"><x-ikon n="refresh-cw" />Ambil sekarang</button></form>@endif
</x-kepala>
@if ($k::SIMULASI)<p class="mb-4 rounded-md border border-sorot bg-kuningmuda p-3 text-kuning"><strong>Ini simulasi.</strong> Datanya karangan dan tidak ada pihak luar yang dihubungi.</p>@endif
@if ($s->galat)<p class="mb-4 rounded-md border border-merah/40 bg-merahmuda p-3 text-merah">Pengambilan terakhir gagal: {{ $s->galat }}</p>@endif
<div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
<form method="post" action="{{ $s->exists ? "/sambungan/{$s->id}" : "/sambungan/baru/{$s->golongan}/{$s->penyedia}" }}" class="lembar" autocomplete="off">@csrf<h2 class="lembar-kepala">Isian</h2><div class="space-y-4 p-4">
    <x-isian nama="nama" label="Nama sambungan" :nilai="$s->nama ?? $k::LABEL" wajib maxlength="120" />
    @foreach ($k::isian() as $x)@php [$n, $l, $t] = $x; $p = $x[3] ?? null; $v = $isi[$n] ?? null; $id = 'f-'.$n; @endphp
        @if ($t === 'rahasia')<div><label class="label" for="{{ $id }}">{{ $l }}</label><input id="{{ $id }}" type="password" name="{{ $n }}" class="isian" autocomplete="new-password" placeholder="{{ $v ? 'Tersimpan, isi untuk mengganti' : 'Belum diisi' }}">@if ($p)<p class="petunjuk">{{ $p }}</p>@endif</div>
        @elseif ($t === 'centang')<x-centang :nama="$n" :label="$l" :nilai="$v ?? false" :petunjuk="$p" />
        @elseif ($t === 'daftar')@php $pilih = $pilihan ?: ($v ? [$v => ($m['label'][$n] ?? $v)] : []); @endphp
            <div><label class="label" for="{{ $id }}">{{ $l }}</label><div class="flex gap-2"><select id="{{ $id }}" name="{{ $n }}" class="isian">@if (! $pilih)<option value="">{{ $s->exists ? 'Klik Ambil daftar' : 'Simpan dulu, lalu ambil daftarnya' }}</option>@endif @foreach ($pilih as $a => $b)<option value="{{ $a }}" @selected((string) $v === (string) $a)>{{ $b }}</option>@endforeach</select>@if ($s->exists && $boleh)<button class="tbl flex-none" form="ambil-daftar">Ambil daftar</button>@endif</div></div>
        @elseif ($t === 'kunci')<div><label class="label" for="{{ $id }}">{{ $l }}</label><textarea id="{{ $id }}" name="{{ $n }}" rows="3" class="isian font-mono text-sm" placeholder="{{ $v ? 'Tersimpan, isi untuk mengganti' : 'Tempel kunci PEM, atau simpan dulu lalu buat pasangan kunci baru' }}"></textarea>@if ($s->exists && $boleh)<button class="tbl tbl-kecil mt-2" form="buat-kunci">Buat pasangan kunci baru</button>@endif
            @if ($publik)<p class="label mt-3">Kunci publik untuk didaftarkan ke bank</p><pre class="overflow-x-auto rounded border border-garis bg-lembar2 p-2 text-xs select-all">{{ $publik }}</pre>@endif</div>
        @elseif (is_array($t))<x-pilihan :nama="$n" :label="$l" :dari="$t" :nilai="$v ?? array_key_first($t)" wajib :petunjuk="$p" />
        @else<x-isian :nama="$n" :label="$l" :nilai="$v" :petunjuk="$p" />@endif
    @endforeach
    @includeIf('sambungan.'.$s->golongan)
    @if ($boleh)<div class="flex flex-wrap items-center justify-between gap-3 border-t border-garis2 pt-4"><label class="flex items-center gap-2 font-medium"><input type="checkbox" class="centang" name="aktif" value="1" @checked($s->aktif)>Aktifkan</label><button class="tbl tbl-utama">Simpan</button></div>@endif
</div></form>
<div class="space-y-4">
    <section class="lembar"><h2 class="lembar-kepala">Yang perlu disiapkan</h2><p class="p-4 text-tinta2">{{ $k::SYARAT }}</p></section>
    @if ($s->golongan === 'toko' && $k::MASUK && $s->exists)@php $masuk = $s->penyedia()->sudahMasuk(); @endphp<section class="lembar"><h2 class="lembar-kepala"><span>Izin toko</span><span class="cap {{ $masuk ? 'cap-hijau' : 'cap-abu' }}">{{ $masuk ? 'Sudah masuk' : 'Belum masuk' }}</span></h2><div class="space-y-3 p-4 text-sm text-tinta2"><p>Daftarkan alamat kembali ini di aplikasi {{ $k::LABEL }} Anda:<span class="mt-1 block font-mono break-all text-tinta select-all">{{ url("/sambungan/{$s->id}/kembali") }}</span></p>
        @if ($boleh)<a href="/sambungan/{{ $s->id }}/masuk" class="tbl tbl-utama" rel="noreferrer">Masuk ke {{ $k::LABEL }}</a><details><summary class="cursor-pointer font-semibold">Halaman kembalinya tidak terbuka?</summary><form method="post" action="/sambungan/{{ $s->id }}/kembali" class="mt-2 flex items-end gap-2">@csrf<x-isian nama="alamat" label="Tempel alamat dari peramban setelah memberi izin" lebar="flex-1" /><button class="tbl">Pakai</button></form></details>@endif</div></section>@endif
    @if ($s->exists && ($s->golongan === 'toko' && $k::MASUK && $k::KANAL !== 'lazada' || collect($k::isian())->contains(fn ($x) => $x[0] === 'rahasia_kabar')))<section class="lembar"><h2 class="lembar-kepala">Alamat webhook</h2><p class="p-4 text-sm text-tinta2">Pasang alamat ini di layanannya supaya data baru langsung diambil. Aplikasi harus bisa dibuka dari internet.<span class="mt-2 block font-mono break-all text-tinta select-all">{{ $s->alamatKabar() }}</span></p></section>@endif
    @if ($s->exists)<section class="lembar"><h2 class="lembar-kepala">Riwayat</h2><dl class="grid grid-cols-2 gap-2 p-4 text-sm"><dt class="text-tinta2">Terakhir berhasil</dt><dd>{{ $s->terakhir_pada?->translatedFormat('j M Y H.i') ?? 'Belum pernah' }}</dd><dt class="text-tinta2">Terakhir dicoba</dt><dd>{{ $s->dicoba_pada?->translatedFormat('j M Y H.i') ?? 'Belum pernah' }}</dd></dl></section>
        @if ($boleh)<form method="post" action="/sambungan/{{ $s->id }}/hapus" data-tanya="Hapus sambungan ini? Kuncinya ikut terhapus, data yang sudah masuk tetap ada.">@csrf<button class="tbl tbl-bahaya">Hapus sambungan</button></form>@endif @endif
</div></div>
@if ($s->exists)<form id="ambil-daftar" method="post" action="/sambungan/{{ $s->id }}/daftar" hidden>@csrf</form><form id="buat-kunci" method="post" action="/sambungan/{{ $s->id }}/kunci" data-tanya="Kunci lama diganti dan harus didaftarkan ulang ke bank. Lanjutkan?" hidden>@csrf</form>@endif
@endsection
