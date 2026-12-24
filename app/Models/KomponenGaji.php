<?php

namespace App\Models;

class KomponenGaji extends Dasar
{
    protected $table = 'komponen_gaji';

    protected $casts = ['kena_pajak' => 'boolean', 'semua_karyawan' => 'boolean', 'aktif' => 'boolean'];
}
