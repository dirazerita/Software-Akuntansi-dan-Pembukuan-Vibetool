<?php

namespace App\Models;

class KolomKustom extends Dasar
{
    protected $table = 'kolom_kustom';

    protected $casts = ['pilihan' => 'array', 'aktif' => 'boolean'];
}
