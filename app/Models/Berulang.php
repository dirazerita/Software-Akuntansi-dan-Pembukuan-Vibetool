<?php

namespace App\Models;

class Berulang extends Dasar
{
    protected $table = 'berulang';

    protected $attributes = ['frekuensi' => 'bulanan', 'setiap' => 1, 'langsung_posting' => false, 'aktif' => true, 'jumlah_dibuat' => 0];

    protected $casts = ['isi' => 'array', 'berikutnya' => \App\Casts\Tanggal::class, 'sampai' => \App\Casts\Tanggal::class, 'langsung_posting' => 'boolean', 'aktif' => 'boolean'];
}
