<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Persetujuan extends Dasar
{
    protected $table = 'persetujuan';

    protected $attributes = ['status' => 'menunggu'];

    public function peran(): BelongsTo
    {
        return $this->belongsTo(Peran::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
