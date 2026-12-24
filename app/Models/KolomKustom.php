<?php

namespace App\Models;

class KolomKustom extends Dasar
{
    protected $table = 'kolom_kustom';

    protected $attributes = ['tipe' => 'teks', 'aktif' => true];

    protected $casts = ['pilihan' => 'array', 'aktif' => 'boolean'];
}
