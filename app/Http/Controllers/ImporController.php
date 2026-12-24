<?php

namespace App\Http\Controllers;

use App\Akuntansi\Konteks;
use App\Support\Pengimpor;
use Illuminate\Http\Request;

class ImporController extends Dasar
{
    private function izin(string $j): void
    {
        abort_unless(isset(Pengimpor::JENIS[$j]), 404);
        abort_unless(Konteks::boleh(Pengimpor::JENIS[$j][1].'.buat'), 403);
    }

    public function form(Request $r)
    {
        return view('pengaturan.impor', ['jenis' => array_filter(Pengimpor::JENIS, fn ($j) => Konteks::boleh($j[1].'.buat')), 'pilih' => $r->query('jenis')]);
    }

    public function templat(string $jenis)
    {
        $this->izin($jenis);

        return response(Pengimpor::templat($jenis), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => "attachment; filename=\"templat-{$jenis}.xlsx\""]);
    }

    public function jalankan(Request $r)
    {
        $r->validate(['jenis' => 'required|string', 'berkas' => 'required|file|max:20480|extensions:xlsx,xls,csv,txt']);
        $this->izin($r->jenis);
        set_time_limit(300);
        $f = $r->file('berkas');
        $n = Pengimpor::jalankan($r->jenis, $f->getRealPath(), $f->getClientOriginalExtension());

        return back()->with('pesan', $n.' '.mb_strtolower(Pengimpor::JENIS[$r->jenis][0]).' diimpor.');
    }
}
