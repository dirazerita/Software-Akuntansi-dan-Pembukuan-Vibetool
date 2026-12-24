<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Absensi extends Dasar
{
    protected $table = 'absensi';

    protected bool $audit = false;

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }
}
