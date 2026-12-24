<?php

namespace App\Models;

class Cabang extends Dasar
{
    protected $table = 'cabang';

    protected $attributes = ['aktif' => true];

    protected $casts = ['aktif' => 'boolean'];
}
