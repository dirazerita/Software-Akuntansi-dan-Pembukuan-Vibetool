<?php

namespace App\Models;

class LevelHarga extends Dasar
{
    protected $table = 'level_harga';

    protected $casts = ['aktif' => 'boolean'];
}
