<?php

namespace App\Models;

class StokLapis extends Dasar
{
    protected $table = 'stok_lapis';

    public $timestamps = false;

    protected bool $audit = false;

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class, 'kedaluwarsa' => \App\Casts\Tanggal::class];
}
