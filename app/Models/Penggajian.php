<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Penggajian extends Dasar
{
    protected $table = 'penggajian';

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class, 'dibayar_pada' => \App\Casts\Tanggal::class];

    public function slip(): HasMany
    {
        return $this->hasMany(SlipGaji::class, 'penggajian_id');
    }
}
