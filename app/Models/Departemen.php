<?php

namespace App\Models;

class Departemen extends Dasar
{
    protected $table = 'departemen';

    protected $casts = ['aktif' => 'boolean'];
}
