<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StokMutasi extends Dasar
{
    protected $table = 'stok_mutasi';

    public $timestamps = false;

    protected bool $audit = false;

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class, 'kedaluwarsa' => \App\Casts\Tanggal::class];

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }
}
