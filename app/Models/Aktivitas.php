<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Aktivitas extends Dasar
{
    protected $table = 'aktivitas';

    protected $attributes = ['jenis' => 'catatan', 'selesai' => false];

    protected bool $audit = false;

    protected $casts = ['tindak_lanjut' => \App\Casts\Tanggal::class, 'selesai' => 'boolean'];

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
