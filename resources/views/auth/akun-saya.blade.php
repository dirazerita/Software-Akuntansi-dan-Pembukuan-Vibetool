@extends('layouts.app', ['judul' => 'Akun saya'])
@section('isi')
<x-kepala judul="Akun dan keamanan" :sub="$u->email" />
<section class="lembar mb-4 flex flex-wrap items-center justify-between gap-3 p-4"><span><span class="block font-semibold">Bahasa tampilan</span><span class="text-sm text-tinta2">Berlaku untuk Anda saja. Angka tetap ditulis 1.250.000,50.</span></span><x-bahasa /></section>
<div x-data><template x-if="$store.hp.ada"><section class="lembar mb-4 flex flex-wrap items-center justify-between gap-3 p-4"><span><span class="block font-semibold">Aplikasi di HP ini</span><span class="text-sm text-tinta2">Alamat server, kunci layar, dan pemberitahuan.</span></span><button type="button" class="tbl" @click="$store.hp.atur()">Atur aplikasi HP</button></section></template></div>
<div class="grid items-start gap-4 lg:grid-cols-2">
    <form method="post" action="/akun-saya" class="lembar">
        @csrf
        <h2 class="lembar-kepala">Nama dan kata sandi</h2>
        <div class="space-y-4 p-4">
            <x-isian nama="name" label="Nama" :nilai="$u->name" wajib />
            <x-isian nama="sandi_lama" label="Kata sandi sekarang" tipe="password" autocomplete="current-password" petunjuk="Isi hanya bila ingin mengganti sandi" />
            <x-isian nama="password" label="Kata sandi baru" tipe="password" autocomplete="new-password" />
            <x-isian nama="password_confirmation" label="Ulangi kata sandi baru" tipe="password" autocomplete="new-password" />
            <button class="tbl tbl-utama">Simpan</button>
        </div>
    </form>
    <form method="post" action="/akun-saya/dua-langkah" class="lembar">
        @csrf
        <h2 class="lembar-kepala">Verifikasi dua langkah <span class="cap {{ $u->pakai_2fa ? 'cap-hijau' : 'cap-abu' }}">{{ $u->pakai_2fa ? 'Aktif' : 'Tidak aktif' }}</span></h2>
        <div class="space-y-4 p-4">
            @if ($u->pakai_2fa)
                <p>Setiap masuk, Anda diminta kode dari aplikasi autentikator.</p>
                <x-isian nama="sandi" label="Kata sandi, untuk mematikan" tipe="password" wajib autocomplete="current-password" />
                <button class="tbl tbl-bahaya">Matikan</button>
            @else
                <p>Pindai kode ini dengan Google Authenticator atau aplikasi sejenis, lalu ketik kode yang tampil.</p>
                <div class="w-fit rounded bg-white p-2">{!! $qr !!}</div>
                <p class="text-sm text-tinta2">Tidak bisa memindai? Ketik kunci ini: <code class="angka break-all whitespace-normal">{{ chunk_split($rahasia, 4, ' ') }}</code></p>
                <x-isian nama="kode" label="Kode 6 angka" wajib inputmode="numeric" autocomplete="one-time-code" />
                <button class="tbl tbl-utama">Aktifkan</button>
            @endif
        </div>
    </form>
</div>
@endsection
