<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatatanWaktu extends Dasar
{
    protected $table = 'catatan_waktu';

    protected $attributes = ['tarif' => 0, 'dapat_ditagih' => true];

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class, 'dapat_ditagih' => 'boolean'];

    public function proyek(): BelongsTo
    {
        return $this->belongsTo(Proyek::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
