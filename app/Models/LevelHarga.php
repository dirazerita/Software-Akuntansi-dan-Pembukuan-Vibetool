<?php

namespace App\Models;

class LevelHarga extends Dasar
{
    protected $table = 'level_harga';

    protected $attributes = ['diskon_persen' => 0, 'aktif' => true];

    protected $casts = ['aktif' => 'boolean'];
}
