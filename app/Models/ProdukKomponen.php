<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ProdukKomponen extends Model
{
    protected $table = 'produk_komponen';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function komponen(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'komponen_id');
    }
}
