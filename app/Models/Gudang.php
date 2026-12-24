<?php

namespace App\Models;

use App\Akuntansi\GalatAkuntansi;

class Gudang extends Dasar
{
    protected $table = 'gudang';

    protected $attributes = ['jenis' => 'biasa', 'utama' => false, 'aktif' => true];

    protected $casts = ['utama' => 'boolean', 'aktif' => 'boolean'];

    public static function utama(): self
    {
        return static::where('aktif', true)->orderByDesc('utama')->orderBy('id')->first()
            ?? throw new GalatAkuntansi('Belum ada gudang.');
    }
}
