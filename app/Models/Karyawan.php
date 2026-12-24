<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Karyawan extends Dasar
{
    protected $table = 'karyawan';

    protected $attributes = ['status_kerja' => 'tetap', 'ptkp' => 'TK/0', 'metode_pajak' => 'gross', 'gaji_pokok' => 0, 'upah_bpjs' => 0, 'bpjs_kesehatan' => true, 'bpjs_ketenagakerjaan' => true, 'jaminan_pensiun' => true, 'risiko_jkk' => 'sangat_rendah', 'aktif' => true];

    protected $casts = ['masuk' => \App\Casts\Tanggal::class, 'keluar' => \App\Casts\Tanggal::class, 'bpjs_kesehatan' => 'boolean', 'bpjs_ketenagakerjaan' => 'boolean', 'jaminan_pensiun' => 'boolean', 'aktif' => 'boolean'];

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class);
    }

    public function komponen(): HasMany
    {
        return $this->hasMany(KaryawanKomponen::class, 'karyawan_id');
    }

    public function kasbon(): HasMany
    {
        return $this->hasMany(Kasbon::class, 'karyawan_id');
    }
}
