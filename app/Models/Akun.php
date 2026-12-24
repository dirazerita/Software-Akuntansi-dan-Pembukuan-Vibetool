<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Akun extends Dasar
{
    protected $table = 'akun';

    protected $attributes = ['koreksi_fiskal' => 'tidak', 'koreksi_persen' => 1000000, 'aktif' => true];

    protected $casts = ['aktif' => 'boolean'];

    /** tipe => [label, kelompok, saldo normal debit?, arus kas, kategori PSAK 118] */
    public const TIPE = [
        'kas_bank' => ['Kas dan bank', 'aset', true, null, null],
        'piutang' => ['Piutang usaha', 'aset', true, 'operasi', null],
        'persediaan' => ['Persediaan', 'aset', true, 'operasi', null],
        'aset_lancar' => ['Aset lancar lain', 'aset', true, 'operasi', null],
        'aset_tetap' => ['Aset tetap', 'aset', true, 'investasi', null],
        'akumulasi' => ['Akumulasi penyusutan', 'aset', false, 'investasi', null],
        'aset_lain' => ['Aset tidak lancar lain', 'aset', true, 'investasi', null],
        'utang' => ['Utang usaha', 'kewajiban', false, 'operasi', null],
        'kewajiban_lancar' => ['Kewajiban lancar lain', 'kewajiban', false, 'operasi', null],
        'kewajiban_panjang' => ['Kewajiban jangka panjang', 'kewajiban', false, 'pendanaan', null],
        'ekuitas' => ['Ekuitas', 'ekuitas', false, 'pendanaan', null],
        'pendapatan' => ['Pendapatan', 'laba_rugi', false, 'operasi', 'operasi'],
        'hpp' => ['Beban pokok penjualan', 'laba_rugi', true, 'operasi', 'operasi'],
        'beban' => ['Beban usaha', 'laba_rugi', true, 'operasi', 'operasi'],
        'pendapatan_lain' => ['Pendapatan lain', 'laba_rugi', false, 'operasi', 'investasi'],
        'beban_lain' => ['Beban lain', 'laba_rugi', true, 'operasi', 'pendanaan'],
        'pajak_penghasilan' => ['Beban pajak penghasilan', 'laba_rugi', true, 'operasi', 'pajak'],
    ];

    public const KOREKSI = [
        'tidak' => 'Tidak dikoreksi', 'tidak_boleh' => 'Tidak boleh dibebankan (koreksi positif)', 'final' => 'Penghasilan final atau bukan objek (koreksi negatif)',
    ];

    public function induk(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'induk_id');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(Akun::class, 'induk_id');
    }

    public function normalDebit(): bool
    {
        return self::TIPE[$this->tipe][2];
    }

    public function kelompok(): string
    {
        return self::TIPE[$this->tipe][1];
    }

    public function arusKas(): ?string
    {
        return $this->arus_kas ?: self::TIPE[$this->tipe][3];
    }

    public function kategori118(): ?string
    {
        return $this->kategori_118 ?: self::TIPE[$this->tipe][4];
    }

    public function namaLengkap(): string
    {
        return $this->kode.' '.$this->nama;
    }

    public function scopeKas(Builder $q): void
    {
        $q->where('tipe', 'kas_bank');
    }

    public static function tipeKelompok(string $kelompok): array
    {
        return array_keys(array_filter(self::TIPE, fn ($t) => $t[1] === $kelompok));
    }
}
