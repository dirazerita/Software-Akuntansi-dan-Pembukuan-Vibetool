<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class AnggaranBaris extends Model
{
    protected $table = 'anggaran_baris';

    protected $attributes = ['jumlah' => 0];

    protected $guarded = ['id'];

    public $timestamps = false;

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }
}
