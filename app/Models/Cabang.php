<?php

namespace App\Models;

class Cabang extends Dasar
{
    protected $table = 'cabang';

    protected $casts = ['aktif' => 'boolean'];
}
