<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AturanPersetujuan extends Dasar
{
    protected $table = 'aturan_persetujuan';

    protected $casts = ['aktif' => 'boolean'];

    public function peran(): BelongsTo
    {
        return $this->belongsTo(Peran::class);
    }
}
