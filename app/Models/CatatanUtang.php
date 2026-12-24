<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatatanUtang extends Dasar
{
    protected $table = 'catatan_utang';

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class, 'jatuh_tempo' => \App\Casts\Tanggal::class];

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }
}
