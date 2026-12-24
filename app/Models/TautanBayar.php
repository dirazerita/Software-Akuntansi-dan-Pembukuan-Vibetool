<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TautanBayar extends Dasar
{
    protected $table = 'tautan_bayar';

    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(Dokumen::class);
    }
}
