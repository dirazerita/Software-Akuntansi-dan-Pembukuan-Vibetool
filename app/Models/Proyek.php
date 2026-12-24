<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Proyek extends Dasar
{
    protected $table = 'proyek';

    protected $casts = ['mulai' => \App\Casts\Tanggal::class, 'selesai' => \App\Casts\Tanggal::class, 'aktif' => 'boolean'];

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }
}
