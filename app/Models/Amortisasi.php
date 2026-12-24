<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Amortisasi extends Dasar
{
    protected $table = 'amortisasi';

    protected $attributes = ['jenis' => 'beban', 'diakui' => 0, 'sudah' => 0, 'status' => 'berjalan'];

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
