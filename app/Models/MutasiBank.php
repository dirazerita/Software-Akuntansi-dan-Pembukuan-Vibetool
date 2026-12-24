<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MutasiBank extends Dasar
{
    protected $table = 'mutasi_bank';

    protected $attributes = ['status' => 'baru'];

    protected bool $audit = false;

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }

    public function jurnalBaris(): BelongsTo
    {
        return $this->belongsTo(JurnalBaris::class);
    }
}
