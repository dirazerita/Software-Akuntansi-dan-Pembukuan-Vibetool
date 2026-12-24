<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GerakStok extends Dasar
{
    protected $table = 'gerak_stok';

    protected $attributes = ['qty_hasil' => 0, 'biaya_tambahan' => 0, 'nilai' => 0, 'status' => 'posting'];

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public function baris(): HasMany
    {
        return $this->hasMany(GerakStokBaris::class, 'gerak_stok_id');
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    public function gudangTujuan(): BelongsTo
    {
        return $this->belongsTo(Gudang::class, 'gudang_tujuan_id');
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }
}
