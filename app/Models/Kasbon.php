<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kasbon extends Dasar
{
    protected $table = 'kasbon';

    protected $attributes = ['terbayar' => 0, 'status' => 'berjalan'];

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }
}
