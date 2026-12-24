<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lampiran extends Dasar
{
    protected $table = 'lampiran';

    protected $attributes = ['ukuran' => 0];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
