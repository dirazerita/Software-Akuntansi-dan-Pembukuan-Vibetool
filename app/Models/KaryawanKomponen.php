<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class KaryawanKomponen extends Model
{
    protected $table = 'karyawan_komponen';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function definisi(): BelongsTo
    {
        return $this->belongsTo(KomponenGaji::class, 'komponen_gaji_id');
    }
}
