<?php

namespace App\Http\Controllers;

use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\Cabang;
use App\Models\Departemen;
use App\Models\Gudang;
use App\Models\Kontak;
use App\Models\Pajak;
use App\Models\Proyek;
use App\Support\Bahasa;
use Illuminate\Http\Request;

abstract class Dasar
{
    protected function uang(Request $r, string ...$k): array
    {
        return array_combine($k, array_map(fn ($x) => Uang::urai($r->input($x)), $k));
    }

    /** Pilihan akun rinci (tanpa akun induk). */
    public static function akun(?array $tipe = null): array
    {
        return Akun::where('aktif', true)->when($tipe, fn ($q) => $q->whereIn('tipe', $tipe))->whereDoesntHave('anak')->orderBy('kode')->get()
            ->map(fn ($a) => ['id' => $a->id, 'label' => Bahasa::t($a->namaLengkap())])->all();
    }

    public static function dimensi(): array
    {
        return [
            'departemen' => Departemen::where('aktif', true)->orderBy('nama')->pluck('nama', 'id'), 'proyek' => Proyek::where('aktif', true)->orderBy('nama')->pluck('nama', 'id'),
            'cabang' => Cabang::where('aktif', true)->orderBy('nama')->pluck('nama', 'id'),
        ];
    }

    public static function gudang()
    {
        return Gudang::where('aktif', true)->orderByDesc('utama')->orderBy('nama')->pluck('nama', 'id');
    }

    public static function sales()
    {
        return Kontak::where('sales', true)->where('aktif', true)->orderBy('nama')->pluck('nama', 'id');
    }

    public static function pajak(bool $potong = false)
    {
        return Pajak::where('aktif', true)->where('pemotongan', $potong)->orderBy('id')->get();
    }

    protected function selesai(string $ke, string $pesan)
    {
        return redirect($ke)->with('pesan', $pesan);
    }
}
