<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rekonsiliasi extends Dasar
{
    protected $table = 'rekonsiliasi';

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }
}
