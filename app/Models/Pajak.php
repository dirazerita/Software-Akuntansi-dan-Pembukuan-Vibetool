<?php

namespace App\Models;

use App\Akuntansi\Uang;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pajak extends Dasar
{
    protected $table = 'pajak';

    protected $attributes = ['dpp_pembilang' => 1, 'dpp_penyebut' => 1, 'pemotongan' => false, 'aktif' => true];

    protected $casts = ['pemotongan' => 'boolean', 'aktif' => 'boolean'];

    public function akunJual(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_jual_id');
    }

    public function akunBeli(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_beli_id');
    }

    /** Tarif efektif x 10.000 persen, misalnya PPN 12% x 11/12 = 110000. */
    public function hitung(int $dasar): int
    {
        return Uang::kaliBagi($dasar, $this->tarif * $this->dpp_pembilang, 1000000 * $this->dpp_penyebut);
    }

    /** Pisahkan dasar pengenaan dari harga yang sudah termasuk pajak. */
    public function dasarDari(int $termasuk): int
    {
        $penyebut = 1000000 * $this->dpp_penyebut;

        return Uang::kaliBagi($termasuk, $penyebut, $penyebut + $this->tarif * $this->dpp_pembilang);
    }
}
