<?php

namespace App\Models;

class Berulang extends Dasar
{
    protected $table = 'berulang';

    protected $casts = ['isi' => 'array', 'berikutnya' => \App\Casts\Tanggal::class, 'sampai' => \App\Casts\Tanggal::class, 'langsung_posting' => 'boolean', 'aktif' => 'boolean'];
}
