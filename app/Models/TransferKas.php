<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferKas extends Dasar
{
    protected $table = 'transfer_kas';

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public function dari(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'dari_akun_id');
    }

    public function ke(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'ke_akun_id');
    }
}
