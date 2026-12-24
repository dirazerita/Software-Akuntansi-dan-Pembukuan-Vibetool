<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class PinjamanAngsuran extends Model
{
    protected $table = 'pinjaman_angsuran';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['jatuh_tempo' => \App\Casts\Tanggal::class, 'dibayar_pada' => \App\Casts\Tanggal::class];

    public function pinjaman(): BelongsTo
    {
        return $this->belongsTo(Pinjaman::class);
    }
}
