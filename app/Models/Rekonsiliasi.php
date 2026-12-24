<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rekonsiliasi extends Dasar
{
    protected $table = 'rekonsiliasi';

    protected $attributes = ['saldo_buku' => 0, 'status' => 'selesai'];

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }
}
