@extends('layouts.app', ['judul' => 'Peran'])
@php use App\Models\Peran; @endphp
@section('isi')
<x-kepala :judul="$p->exists ? 'Izin '.$p->nama : 'Peran baru'" :kembali="['/pengaturan/pengguna', 'Pengguna dan peran']" />
<form method="post" action="/pengaturan/peran{{ $p->exists ? '/'.$p->id : '' }}" class="max-w-4xl">@csrf<div class="lembar mb-4 p-4"><x-isian nama="nama" label="Nama peran" :nilai="$p->nama" wajib lebar="max-w-md" /></div>
<div class="lembar bungkus-lajur"><table class="lajur"><thead><tr><th>Bagian</th>@foreach (Peran::AKSI as $v)<th class="text-center!">{{ $v }}</th>@endforeach</tr></thead><tbody>@foreach (Peran::MODUL as $m => $n)<tr><td class="font-medium">{{ $n }}</td>@foreach (Peran::AKSI as $a => $v)<td class="text-center"><input type="checkbox" class="centang" name="izin[]" value="{{ $m }}.{{ $a }}" @checked(in_array("{$m}.{$a}", $p->izin ?? [])) aria-label="{{ $n }}: {{ $v }}"></td>@endforeach</tr>@endforeach</tbody></table></div><button class="tbl tbl-utama mt-4">Simpan peran</button></form>
@endsection
