<?php

namespace App\Models;

class LaporanTersimpan extends Dasar
{
    protected $table = 'laporan_tersimpan';

    protected $casts = ['saringan' => 'array', 'berikutnya' => \App\Casts\Tanggal::class];
}
