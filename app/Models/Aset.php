<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aset extends Dasar
{
    protected $table = 'aset';

    protected $attributes = ['residu' => 0, 'akumulasi_awal' => 0, 'akumulasi' => 0, 'metode' => 'garis_lurus', 'umur_bulan' => 48, 'unit_total' => 0, 'metode_fiskal' => 'garis_lurus', 'status' => 'aktif', 'harga_lepas' => 0];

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
