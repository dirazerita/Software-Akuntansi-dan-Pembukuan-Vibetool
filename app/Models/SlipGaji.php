<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class SlipGaji extends Model
{
    protected $table = 'slip_gaji';

    protected $attributes = ['bruto_pajak' => 0, 'pendapatan' => 0, 'potongan' => 0, 'pph21' => 0, 'bpjs_perusahaan' => 0, 'bpjs_karyawan' => 0, 'iuran_pensiun' => 0, 'kasbon' => 0, 'bersih' => 0];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['rincian' => 'array'];

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }

    public function penggajian(): BelongsTo
    {
        return $this->belongsTo(Penggajian::class);
    }
}
