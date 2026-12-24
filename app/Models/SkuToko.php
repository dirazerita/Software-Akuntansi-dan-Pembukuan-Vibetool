<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pasangan SKU di toko daring dengan produk di sini. */
class SkuToko extends Dasar
{
    protected $table = 'sku_toko';

    protected bool $audit = false;

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }
}
