@extends('layouts.app', ['judul' => 'Catat cepat'])
@php use App\Akuntansi\Uang; use App\Akuntansi\Konteks; $boleh = Konteks::boleh('kas.buat'); @endphp
@section('isi')
<x-kepala judul="Catat cepat" sub="Uang masuk dan keluar tanpa istilah akuntansi. Jurnalnya dibuat otomatis." />
<x-ringkas :isi="[['Masuk bulan ini', $masuk], ['Keluar bulan ini', $keluar], ['Uang sekarang', $saldo]]" />
@if ($boleh)
<div class="grid items-start gap-4 lg:grid-cols-2">
    <form method="post" action="/catat" class="lembar" x-data="{ arah: '{{ old('arah', 'masuk') }}' }">@csrf
        <div class="grid grid-cols-2 border-b border-garis2">@foreach (['masuk' => 'Uang masuk', 'keluar' => 'Uang keluar'] as $k => $v)<label class="cursor-pointer px-4 py-3 text-center font-bold" :class="arah === '{{ $k }}' ? 'bg-aksen text-white' : 'text-tinta2 hover:bg-lembar2'"><input type="radio" name="arah" value="{{ $k }}" x-model="arah" class="sr-only">{{ $v }}</label>@endforeach</div>
        <div class="space-y-4 p-4">
            <x-isian nama="jumlah" label="Jumlah" tipe="uang" wajib class="isian isian-angka text-2xl! min-h-13!" />
            @foreach (['masuk' => $kategoriMasuk, 'keluar' => $kategoriKeluar] as $k => $isi)<fieldset x-show="arah === '{{ $k }}'" :disabled="arah !== '{{ $k }}'"><legend class="label">Untuk apa</legend><div class="flex flex-wrap gap-2">@foreach ($isi as $p => $n)<label class="tbl cursor-pointer has-checked:border-aksen has-checked:bg-aksenmuda has-checked:text-aksen2"><input type="radio" name="kategori" value="{{ $p }}" class="sr-only" @checked($loop->first)>{{ $n }}</label>@endforeach</div></fieldset>@endforeach
            <div class="grid gap-4 sm:grid-cols-2"><x-pilihan nama="akun_kas_id" label="Uangnya di" :dari="$kas" wajib /><x-isian nama="tanggal" label="Tanggal" tipe="date" :nilai="today()->toDateString()" wajib /></div>
            <x-isian nama="keterangan" label="Keterangan" maxlength="300" />
            <button class="tbl tbl-utama w-full">Simpan</button>
        </div>
    </form>
    <form method="post" action="/catat/utang" class="lembar">@csrf<h2 class="lembar-kepala">Catatan utang pelanggan</h2>
        <div class="grid gap-4 p-4 sm:grid-cols-2">
            <x-pilihan nama="arah" label="Catat" :dari="['beri' => 'Memberi utang', 'terima' => 'Menerima pelunasan']" wajib /><x-isian nama="jumlah" label="Jumlah" tipe="uang" wajib />
            <x-pilihan nama="kontak_id" label="Siapa" :dari="$kontak" kosong="Orang baru" /><x-isian nama="nama_baru" label="Nama, bila orang baru" />
            <x-isian nama="tanggal" label="Tanggal" tipe="date" :nilai="today()->toDateString()" wajib /><x-isian nama="jatuh_tempo" label="Janji bayar" tipe="date" />
            <x-pilihan nama="akun_kas_id" label="Uang dari atau ke" :dari="$kas" wajib /><x-isian nama="keterangan" label="Keterangan" /><button class="tbl tbl-utama w-fit">Simpan catatan</button>
        </div>
        @if ($utang->isNotEmpty())<div class="border-t border-garis2">@foreach ($utang as $u)<div class="flex items-center justify-between gap-3 border-b border-garis2 px-4 py-2 last:border-0"><span><a href="/kontak/{{ $u->kontak_id }}" class="font-medium hover:text-aksen hover:underline">{{ $u->kontak?->nama }}</a>@if ($u->tempo)<span class="block text-sm text-tinta2">janji {{ \Illuminate\Support\Carbon::parse($u->tempo)->translatedFormat('j M Y') }}</span>@endif</span><span class="flex items-center gap-2"><x-uang :n="$u->s" />@if ($w = \App\Support\Penerima::nomorWa($u->kontak?->telepon))<a class="tbl tbl-kecil" target="_blank" rel="noopener" href="https://wa.me/{{ $w }}?text={{ rawurlencode('Halo '.$u->kontak->nama.', kami ingatkan catatan utang di '.$usaha->nama.' sebesar '.Uang::rp($u->s).'. Terima kasih.') }}">Ingatkan</a>@endif</span></div>@endforeach</div>@endif
    </form>
</div>
@endif
<section class="lembar mt-4 bungkus-lajur"><h2 class="lembar-kepala">Terakhir dicatat</h2><table class="lajur"><tbody>
    @forelse ($terakhir as $b)<tr><td class="w-28 whitespace-nowrap">{{ $b->tanggal->translatedFormat('j M Y') }}</td><td><a href="/jurnal/{{ $b->jurnal_id }}">{{ $b->jurnal->keterangan ?: $b->jurnal->nomor }}</a></td><td class="kanan {{ $b->kredit ? 'text-merah' : 'text-aksen2' }}">{{ $b->kredit ? '-'.Uang::tulis($b->kredit) : '+'.Uang::tulis($b->debit) }}</td></tr>
    @empty<tr><td class="p-6! text-center text-tinta2">Belum ada catatan.</td></tr>@endforelse
</tbody></table></section>
@endsection
