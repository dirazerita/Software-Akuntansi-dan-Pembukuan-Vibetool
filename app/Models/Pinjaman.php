<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pinjaman extends Dasar
{
    protected $table = 'pinjaman';

    protected $attributes = ['arah' => 'utang', 'metode' => 'anuitas', 'status' => 'berjalan'];

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public function angsuran(): HasMany
    {
        return $this->hasMany(PinjamanAngsuran::class, 'pinjaman_id');
    }

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }
}
