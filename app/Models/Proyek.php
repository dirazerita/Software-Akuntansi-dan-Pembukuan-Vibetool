<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Proyek extends Dasar
{
    protected $table = 'proyek';

    protected $attributes = ['nilai_kontrak' => 0, 'anggaran_biaya' => 0, 'retensi_persen' => 0, 'status' => 'berjalan', 'aktif' => true];

    protected $casts = ['mulai' => \App\Casts\Tanggal::class, 'selesai' => \App\Casts\Tanggal::class, 'aktif' => 'boolean'];

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }
}
