<?php

namespace App\Models;

class KomponenGaji extends Dasar
{
    protected $table = 'komponen_gaji';

    protected $attributes = ['jenis' => 'tunjangan', 'dasar' => 'tetap', 'kena_pajak' => true, 'jumlah' => 0, 'semua_karyawan' => false, 'aktif' => true];

    protected $casts = ['kena_pajak' => 'boolean', 'semua_karyawan' => 'boolean', 'aktif' => 'boolean'];
}
