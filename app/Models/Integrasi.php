<?php

namespace App\Models;

class Integrasi extends Dasar
{
    protected $table = 'integrasi';

    protected $attributes = ['aktif' => false];

    protected bool $audit = false;

    protected $casts = ['isi' => 'encrypted:array', 'aktif' => 'boolean'];
}
