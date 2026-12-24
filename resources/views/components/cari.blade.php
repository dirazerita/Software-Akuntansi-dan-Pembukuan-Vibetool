{{-- Pilihan yang bisa dicari. daftar: [[id, label], ...] atau url ke pencarian server. --}}
@props(['nama', 'label' => null, 'nilai' => '', 'teks' => '', 'daftar' => null, 'url' => null, 'petunjuk' => null, 'wajib' => false, 'lebar' => '', 'contoh' => 'Ketik untuk mencari'])
@php $id = 'c-'.str_replace(['[', ']', '.'], '-', $nama); @endphp
<div class="{{ $lebar }}" x-data="pilih({{ Js::from(['nilai' => old($nama, $nilai), 'label' => \App\Support\Bahasa::t($teks), 'daftar' => $daftar === null ? null : \App\Support\Bahasa::daftar(collect($daftar)->all()), 'url' => $url]) }})" {{ $attributes }}>
    @if ($label)<label class="label" for="{{ $id }}">{{ $label }}</label>@endif
    <div class="relative">
        <input id="{{ $id }}" class="isian pr-8" x-model="teks" @focus="cari()" @input="cari()" @blur="tutup()" @keydown="tombol($event)" placeholder="{{ $contoh }}" autocomplete="off" role="combobox" :aria-expanded="buka" @required($wajib)>
        <x-ikon n="chevron-down" class="pointer-events-none absolute top-1/2 right-2.5 h-4 w-4 -translate-y-1/2 text-tinta3" />
        <input type="hidden" name="{{ $nama }}" x-ref="nilai" :value="nilai">
        <ul x-show="buka" x-cloak class="lembar absolute z-30 mt-1 max-h-64 w-full min-w-64 overflow-auto py-1 shadow-lg" role="listbox">
            <template x-for="(x, i) in hasil" :key="x.id"><li class="cursor-pointer px-3 py-1.5" :class="i === sorot && 'bg-aksenmuda'" @mousedown.prevent="ambil(x)" x-text="x.label" role="option"></li></template>
            <li x-show="!hasil.length" class="px-3 py-1.5 text-tinta3" x-text="muat ? 'Mencari...' : 'Tidak ditemukan'"></li>
        </ul>
    </div>
    @error($nama)<p class="mt-1 text-sm font-semibold text-merah">{{ $message }}</p>@else @if ($petunjuk)<p class="petunjuk">{{ $petunjuk }}</p>@endif @enderror
</div>
