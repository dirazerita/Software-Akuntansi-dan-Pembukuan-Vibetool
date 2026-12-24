@extends('layouts.app', ['judul' => 'Asisten'])
@section('isi')
<x-kepala judul="Asisten" sub="Tanya soal angka di pembukuan ini. Asisten hanya membaca laporan yang boleh Anda lihat dan tidak bisa mengubah data." />
@if (! $aktif)<div class="lembar"><x-kosong ikon="bot" judul="Asisten belum aktif">Asisten memakai kunci API Anthropic milik Anda sendiri. @if (\App\Akuntansi\Konteks::boleh('pengaturan.buat'))<a class="tautan" href="/pengaturan/integrasi">Isi kuncinya di Integrasi</a>@else Minta pemilik mengaktifkannya di Pengaturan.@endif</x-kosong></div>
@else
<div class="lembar flex max-w-4xl flex-col" x-data="{ pesan: [], teks: '', muat: false, galat: '', async kirim(t) { t = (t || this.teks).trim(); if (!t || this.muat) return; this.pesan.push({ dari: 'saya', teks: t }); this.teks = ''; this.muat = true; this.galat = ''; try { const r = await window.kirim('/asisten', { pesan: this.pesan }); this.pesan.push({ dari: 'asisten', teks: r.teks }) } catch (e) { this.galat = e.message; this.teks = this.pesan.pop().teks } this.muat = false; $nextTick(() => $refs.akhir.scrollIntoView({ block: 'nearest' })) } }">
    <div class="min-h-72 space-y-4 p-4" aria-live="polite">
        <div x-show="!pesan.length" class="flex flex-wrap gap-2">@foreach (['Berapa laba bulan lalu dibanding bulan sebelumnya?', 'Siapa pelanggan yang paling lama menunggak?', 'Biaya apa yang paling besar tahun ini?', 'Barang apa yang perlu dipesan sekarang?'] as $t)<button type="button" class="tbl" @click="kirim('{{ $t }}')">{{ $t }}</button>@endforeach</div>
        <template x-for="(p, i) in pesan" :key="i"><div :class="p.dari === 'saya' ? 'ml-auto max-w-[80%] rounded-md bg-aksenmuda px-4 py-2.5' : 'max-w-[75ch] whitespace-pre-line'" x-text="p.teks"></div></template>
        <p x-show="muat" x-cloak class="text-tinta2">Membaca laporan...</p><p x-show="galat" x-cloak class="font-semibold text-merah" x-text="galat"></p><span x-ref="akhir"></span>
    </div>
    <form class="flex gap-2 border-t border-garis2 p-3" @submit.prevent="kirim()"><input class="isian" x-model="teks" maxlength="2000" placeholder="Tulis pertanyaan" aria-label="Pertanyaan"><button class="tbl tbl-utama" :disabled="muat">Tanya</button></form>
</div>
<p class="mt-3 text-sm text-tinta2">Jawaban dibuat AI dan bisa keliru. Cek angkanya di laporan sebelum mengambil keputusan.</p>
@endif
@endsection
