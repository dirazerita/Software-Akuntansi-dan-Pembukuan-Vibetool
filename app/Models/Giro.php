<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Giro extends Dasar
{
    protected $table = 'giro';

    protected $attributes = ['status' => 'dipegang'];

    protected $casts = ['jatuh_tempo' => \App\Casts\Tanggal::class, 'tanggal_status' => \App\Casts\Tanggal::class];

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }
}
