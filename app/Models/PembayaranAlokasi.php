<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class PembayaranAlokasi extends Model
{
    protected $table = 'pembayaran_alokasi';

    protected $attributes = ['diskon' => 0, 'potongan' => 0, 'nilai_dasar' => 0];

    protected $guarded = ['id'];

    public $timestamps = false;

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }

    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(Dokumen::class);
    }

    public function potongRef(): BelongsTo
    {
        return $this->belongsTo(Pajak::class, 'potong_id');
    }
}
