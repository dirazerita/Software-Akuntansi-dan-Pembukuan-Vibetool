<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kontak extends Dasar
{
    protected $table = 'kontak';

    protected $attributes = ['pelanggan' => false, 'pemasok' => false, 'karyawan' => false, 'sales' => false, 'termin_hari' => 0, 'batas_kredit' => 0, 'diskon_persen' => 0, 'komisi_persen' => 0, 'poin' => 0, 'aktif' => true];

    protected $casts = ['kustom' => 'array', 'pelanggan' => 'boolean', 'pemasok' => 'boolean', 'karyawan' => 'boolean', 'sales' => 'boolean', 'aktif' => 'boolean'];

    protected $hidden = ['token'];

    public function levelHarga(): BelongsTo
    {
        return $this->belongsTo(LevelHarga::class);
    }

    public function salesRef(): BelongsTo
    {
        return $this->belongsTo(Kontak::class, 'sales_id');
    }

    public function dokumen(): HasMany
    {
        return $this->hasMany(Dokumen::class);
    }

    public function aktivitas(): HasMany
    {
        return $this->hasMany(Aktivitas::class);
    }

    /** Sisa tagihan terbuka dalam mata uang dasar. */
    public function sisa(string $arah = 'jual'): int
    {
        $faktur = $arah === 'jual' ? ['faktur_jual'] : ['faktur_beli', 'biaya'];
        $nota = $arah === 'jual' ? ['retur_jual'] : ['retur_beli'];
        $q = fn (array $j) => (int) $this->dokumen()->whereIn('jenis', $j)->whereIn('status', Dokumen::TERBUKA)->sum(\DB::raw('total_dasar - terbayar_dasar'));

        return $q($faktur) - $q($nota);
    }
}
