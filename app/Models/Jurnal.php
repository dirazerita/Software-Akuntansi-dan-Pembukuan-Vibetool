<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Jurnal extends Dasar
{
    protected $table = 'jurnal';

    protected $attributes = ['jenis' => 'umum', 'status' => 'posting', 'total' => 0];

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class, 'balik_pada' => \App\Casts\Tanggal::class];

    public const JENIS = [
        'umum' => 'Jurnal umum', 'saldo_awal' => 'Saldo awal', 'penyesuaian' => 'Penyesuaian', 'pembalik' => 'Pembalik', 'penutup' => 'Penutup',
        'penjualan' => 'Penjualan', 'pembelian' => 'Pembelian', 'hpp' => 'Harga pokok', 'kas' => 'Kas dan bank', 'persediaan' => 'Persediaan',
        'aset' => 'Aset tetap', 'gaji' => 'Gaji', 'pinjaman' => 'Pinjaman', 'amortisasi' => 'Amortisasi', 'kurs' => 'Selisih kurs', 'pajak' => 'Pajak',
    ];

    public function baris(): HasMany
    {
        return $this->hasMany(JurnalBaris::class)->withoutGlobalScopes();
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    protected function diaudit(): bool
    {
        // Jurnal otomatis sudah terwakili oleh catatan dokumen sumbernya.
        return ! $this->sumber_type;
    }

    public function manual(): bool
    {
        return in_array($this->jenis, ['umum', 'penyesuaian', 'pembalik'], true) && ! $this->sumber_type;
    }
}
