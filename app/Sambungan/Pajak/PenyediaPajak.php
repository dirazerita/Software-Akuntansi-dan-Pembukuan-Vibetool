<?php

namespace App\Sambungan\Pajak;

use App\Akuntansi\GalatAkuntansi;
use App\Sambungan\Penyedia;

/**
 * Penyedia Jasa Aplikasi Perpajakan (PJAP) yang ditunjuk DJP. Aplikasi ini tidak tersambung langsung ke DJP.
 * Tiap panggilan mengembalikan [status, nomor, acuan, galat, hasil]; status memakai KirimanPajak::STATUS.
 */
abstract class PenyediaPajak extends Penyedia
{
    /** Benar bila memakai server percobaan: tidak ada yang sampai ke DJP. */
    public function percobaan(): bool
    {
        return (bool) ($this->s->meta['percobaan'] ?? true);
    }

    /** Susun isi kiriman dari data pembukuan, tanpa passphrase. */
    abstract public function susun(string $jenis, array $data): array;

    /** @return array{status:string,nomor:?string,acuan:?string,galat:?string,hasil:array} */
    abstract public function kirim(string $jenis, array $isi, string $sandiTtd): array;

    /** @return array{status:string,nomor:?string,acuan:?string,galat:?string,hasil:array} */
    abstract public function status(string $jenis, array $isi, ?string $nomor, ?string $acuan): array;

    abstract public function batalkan(string $jenis, array $isi, ?string $nomor, ?string $acuan, string $sandiTtd): array;

    protected static function jawab(string $status, ?string $nomor = null, ?string $acuan = null, ?string $galat = null, array $hasil = []): array
    {
        return compact('status', 'nomor', 'acuan', 'galat', 'hasil');
    }

    protected function tidakBisa(string $apa): never
    {
        throw new GalatAkuntansi(static::LABEL." belum melayani {$apa}.");
    }
}
