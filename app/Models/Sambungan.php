<?php

namespace App\Models;

use App\Sambungan\Daftar;
use App\Sambungan\Penyedia;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sambungan ke layanan luar dengan akun milik pengguna sendiri: bank, toko daring, atau pajak. */
class Sambungan extends Dasar
{
    protected $table = 'sambungan';

    protected $attributes = ['aktif' => false];

    protected bool $audit = false;

    protected $hidden = ['isi'];

    protected $casts = ['isi' => 'encrypted:array', 'meta' => 'array', 'aktif' => 'boolean', 'terakhir_pada' => 'datetime', 'dicoba_pada' => 'datetime'];

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class);
    }

    public function penyedia(): Penyedia
    {
        return Daftar::buat($this);
    }

    public function label(): string
    {
        return Daftar::kelas($this->golongan, $this->penyedia)::LABEL;
    }

    /** Alamat yang dipasang di layanan luar supaya data baru segera diambil. */
    public function alamatKabar(): string
    {
        return url('/api/sambungan/'.$this->kode);
    }

    public function simpanMeta(array $x): void
    {
        $this->update(['meta' => $x + ($this->meta ?? [])]);
    }

    /** Token yang diganti berkala, seperti token masuk marketplace. */
    public function simpanIsi(array $x): void
    {
        $this->update(['isi' => $x + ($this->isi ?? [])]);
    }
}
