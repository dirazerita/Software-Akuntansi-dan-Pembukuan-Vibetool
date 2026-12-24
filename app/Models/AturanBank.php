<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AturanBank extends Dasar
{
    protected $table = 'aturan_bank';

    protected $attributes = ['urutan' => 10, 'arah' => 'keduanya', 'otomatis' => false, 'aktif' => true];

    protected $casts = ['otomatis' => 'boolean', 'aktif' => 'boolean'];

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }
}
