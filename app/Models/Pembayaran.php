<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pembayaran extends Dasar
{
    protected $table = 'pembayaran';

    protected $attributes = ['status' => 'posting', 'metode' => 'transfer', 'mata_uang' => 'IDR', 'kurs' => 10000, 'jumlah' => 0, 'biaya_admin' => 0, 'uang_muka' => 0];

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class];

    public const METODE = ['tunai' => 'Tunai', 'transfer' => 'Transfer bank', 'qris' => 'QRIS', 'kartu' => 'Kartu', 'giro' => 'Cek atau giro', 'uang_muka' => 'Potong uang muka', 'daring' => 'Bayar daring', 'lain' => 'Lainnya'];

    public function alokasi(): HasMany
    {
        return $this->hasMany(PembayaranAlokasi::class);
    }

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }

    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id');
    }

    public function giro(): HasOne
    {
        return $this->hasOne(Giro::class);
    }
}
