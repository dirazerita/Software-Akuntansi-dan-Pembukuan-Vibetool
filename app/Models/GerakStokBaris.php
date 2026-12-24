<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class GerakStokBaris extends Model
{
    protected $table = 'gerak_stok_baris';

    protected $attributes = ['qty_buku' => 0];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['kedaluwarsa' => \App\Casts\Tanggal::class];

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }
}
