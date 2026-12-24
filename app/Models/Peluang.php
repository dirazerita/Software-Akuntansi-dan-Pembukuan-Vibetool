<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Peluang extends Dasar
{
    protected $table = 'peluang';

    protected $attributes = ['tahap' => 'baru', 'nilai' => 0];

    protected $casts = ['perkiraan_tutup' => \App\Casts\Tanggal::class];

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }

    public function aktivitas(): HasMany
    {
        return $this->hasMany(Aktivitas::class, 'peluang_id');
    }
}
