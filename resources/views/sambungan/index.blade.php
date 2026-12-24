@extends('layouts.app', ['judul' => 'Sambungan'])
@php use App\Sambungan\Daftar; use App\Akuntansi\Konteks; $boleh = Konteks::boleh('pengaturan.buat'); @endphp
@section('isi')
<x-kepala judul="Sambungan" sub="Memakai akun dan kunci milik Anda sendiri. Semuanya mati sampai Anda mengaktifkannya." :kembali="['/pengaturan', 'Pengaturan']" />
@foreach (Daftar::GOLONGAN as $g => [$l, $ket, $ikon])
<section class="lembar mb-4"><h2 class="lembar-kepala"><span class="flex items-center gap-2"><x-ikon :n="$ikon" class="h-5 w-5 text-aksen" />{{ $l }}</span></h2><p class="px-4 pt-3 text-tinta2">{{ $ket }}</p>
    @foreach ($ada[$g] ?? [] as $s)<a href="/sambungan/{{ $s->id }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-garis2 px-4 py-3 hover:bg-lembar2"><span><span class="block font-semibold">{{ $s->nama }}</span><span class="text-sm {{ $s->galat ? 'text-merah' : 'text-tinta2' }}">{{ $s->label() }}{{ $s->akun ? ', ke '.$s->akun->nama : '' }}. {{ $s->galat ?: ($s->terakhir_pada ? 'Terakhir diambil '.$s->terakhir_pada->diffForHumans() : 'Belum pernah mengambil data') }}</span></span><span class="cap {{ $s->aktif ? ($s->galat ? 'cap-merah' : 'cap-hijau') : 'cap-abu' }}">{{ $s->aktif ? ($s->galat ? 'Gagal' : 'Aktif') : 'Belum aktif' }}</span></a>@endforeach
    @if ($boleh)<div class="grid gap-3 p-4 md:grid-cols-2 xl:grid-cols-3">@foreach (Daftar::penyedia($g) as $p => $k)<a href="/sambungan/baru/{{ $g }}/{{ $p }}" class="rounded-md border border-garis p-3 hover:border-aksen"><span class="flex items-center justify-between gap-2 font-semibold">{{ $k::LABEL }}@if ($k::SIMULASI)<span class="cap cap-kuning">Simulasi</span>@else<x-ikon n="plus" class="h-4 w-4 text-tinta3" />@endif</span><span class="mt-1 block text-sm text-tinta2">{{ $k::KET }}</span></a>@endforeach</div>@endif
</section>
@endforeach
@endsection
