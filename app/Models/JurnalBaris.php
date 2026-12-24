<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JurnalBaris extends Dasar
{
    protected $table = 'jurnal_baris';

    protected $attributes = ['posting' => true, 'debit' => 0, 'kredit' => 0];

    public $timestamps = false;

    protected bool $audit = false;

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class, 'posting' => 'boolean'];

    public function jurnal(): BelongsTo
    {
        return $this->belongsTo(Jurnal::class);
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }
}
