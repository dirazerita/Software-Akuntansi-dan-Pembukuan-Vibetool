<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ProdukHarga extends Model
{
    protected $table = 'produk_harga';

    protected $attributes = ['min_qty' => 10000];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['mulai' => \App\Casts\Tanggal::class, 'sampai' => \App\Casts\Tanggal::class];

    public function level(): BelongsTo
    {
        return $this->belongsTo(LevelHarga::class, 'level_harga_id');
    }
}
