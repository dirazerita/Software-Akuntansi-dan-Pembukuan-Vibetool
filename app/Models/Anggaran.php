<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Anggaran extends Dasar
{
    protected $table = 'anggaran';

    protected $attributes = ['aktif' => true];

    protected $casts = ['aktif' => 'boolean'];

    public function baris(): HasMany
    {
        return $this->hasMany(AnggaranBaris::class, 'anggaran_id');
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class);
    }

    public function proyek(): BelongsTo
    {
        return $this->belongsTo(Proyek::class);
    }
}
