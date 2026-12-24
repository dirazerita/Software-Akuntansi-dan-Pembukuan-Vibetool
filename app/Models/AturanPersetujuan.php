<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AturanPersetujuan extends Dasar
{
    protected $table = 'aturan_persetujuan';

    protected $attributes = ['minimal' => 0, 'tingkat' => 1, 'aktif' => true];

    protected $casts = ['aktif' => 'boolean'];

    public function peran(): BelongsTo
    {
        return $this->belongsTo(Peran::class);
    }
}
