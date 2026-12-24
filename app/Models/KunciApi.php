<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KunciApi extends Dasar
{
    protected $table = 'kunci_api';

    protected $attributes = ['hanya_baca' => true];

    protected $casts = ['hanya_baca' => 'boolean', 'dipakai_pada' => 'datetime', 'berlaku_sampai' => \App\Casts\Tanggal::class];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
