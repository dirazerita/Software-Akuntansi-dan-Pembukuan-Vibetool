<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class DokumenBaris extends Model
{
    protected $table = 'dokumen_baris';

    protected $attributes = ['urutan' => 0, 'qty' => 10000, 'konversi' => 10000, 'harga' => 0, 'diskon_persen' => 0, 'diskon' => 0, 'diskon_global' => 0, 'jumlah' => 0, 'dpp' => 0, 'pajak' => 0, 'potongan' => 0, 'qty_terpenuhi' => 0, 'qty_ditagih' => 0];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['kedaluwarsa' => \App\Casts\Tanggal::class];

    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(Dokumen::class);
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }

    public function pajakRef(): BelongsTo
    {
        return $this->belongsTo(Pajak::class, 'pajak_id');
    }

    public function potongRef(): BelongsTo
    {
        return $this->belongsTo(Pajak::class, 'potong_id');
    }

    public function asalBaris(): BelongsTo
    {
        return $this->belongsTo(DokumenBaris::class, 'asal_baris_id');
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }
}
