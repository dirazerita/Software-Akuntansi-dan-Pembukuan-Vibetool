<?php

namespace App\Sambungan\Bank;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Uang;
use App\Sambungan\Penyedia;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

abstract class PenyediaBank extends Penyedia
{
    /**
     * Mutasi satu rekening. Jumlah positif berarti uang masuk.
     *
     * @return array<int,array{id:?string,tanggal:string,keterangan:string,jumlah:int,saldo:?int}>
     */
    abstract public function mutasi(Carbon $dari, Carbon $sampai): array;

    protected function baris(?string $id, mixed $tanggal, mixed $ket, mixed $jumlah, bool $keluar, mixed $saldo = null): array
    {
        try {
            $n = abs(Uang::urai(is_numeric($jumlah) ? (float) $jumlah : (string) $jumlah));
            $s = $saldo === null || $saldo === '' ? null : Uang::urai(is_numeric($saldo) ? (float) $saldo : (string) $saldo);
            $t = Carbon::parse((string) $tanggal);
        } catch (InvalidArgumentException|\Carbon\Exceptions\InvalidFormatException) {
            throw new GalatAkuntansi(static::LABEL.' mengirim tanggal atau jumlah yang tidak terbaca.');
        }

        return ['id' => $id ?: null, 'tanggal' => $t->toDateString(), 'keterangan' => mb_substr(trim(preg_replace('/\s+/', ' ', (string) $ket)) ?: 'Mutasi bank', 0, 500), 'jumlah' => $keluar ? -$n : $n, 'saldo' => $s];
    }
}
