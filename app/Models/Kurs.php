<?php

namespace App\Models;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;

class Kurs extends Dasar
{
    protected $table = 'kurs';

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    /** Kurs terakhir pada atau sebelum tanggal; 10.000 = 1. */
    public static function pada(string $mataUang, string $tanggal): int
    {
        if ($mataUang === Konteks::perusahaan()->mata_uang) {
            return 10000;
        }

        return (int) (static::where('mata_uang', $mataUang)->where('tanggal', '<=', $tanggal)->orderByDesc('tanggal')->value('nilai')
            ?? throw new GalatAkuntansi("Kurs {$mataUang} untuk {$tanggal} belum diisi."));
    }
}
