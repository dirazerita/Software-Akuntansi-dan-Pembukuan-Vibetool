<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aset extends Dasar
{
    protected $table = 'aset';

    protected $casts = ['tanggal_beli' => \App\Casts\Tanggal::class, 'mulai_susut' => \App\Casts\Tanggal::class, 'dilepas_pada' => \App\Casts\Tanggal::class, 'garansi_sampai' => \App\Casts\Tanggal::class, 'asuransi_sampai' => \App\Casts\Tanggal::class];

    public function akunAset(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_aset_id');
    }

    public function akunAkumulasi(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_akumulasi_id');
    }

    public function akunBeban(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_beban_id');
    }

    public function riwayat(): HasMany
    {
        return $this->hasMany(AsetRiwayat::class, 'aset_id');
    }

    public function nilaiBuku(): int
    {
        return $this->harga - $this->akumulasi;
    }
}
