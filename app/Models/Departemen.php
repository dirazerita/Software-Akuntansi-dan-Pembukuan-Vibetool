<?php

namespace App\Models;

class Departemen extends Dasar
{
    protected $table = 'departemen';

    protected $attributes = ['aktif' => true];

    protected $casts = ['aktif' => 'boolean'];
}
