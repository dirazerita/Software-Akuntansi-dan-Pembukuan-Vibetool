<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lampiran extends Dasar
{
    protected $table = 'lampiran';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
