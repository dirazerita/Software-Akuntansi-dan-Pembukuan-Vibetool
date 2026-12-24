<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Amortisasi extends Dasar
{
    protected $table = 'amortisasi';

    protected $casts = ['mulai' => \App\Casts\Tanggal::class];

    public function akunAsal(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_asal_id');
    }

    public function akunTujuan(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_tujuan_id');
    }
}
