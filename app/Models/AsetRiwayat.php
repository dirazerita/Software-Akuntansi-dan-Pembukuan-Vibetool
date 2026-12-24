<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsetRiwayat extends Dasar
{
    protected $table = 'aset_riwayat';

    protected $attributes = ['jumlah' => 0, 'unit' => 0];

    protected bool $audit = false;

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public function aset(): BelongsTo
    {
        return $this->belongsTo(Aset::class);
    }
}
