<?php

namespace App\Akuntansi;

use App\Models\Akun;

/** Mencari akun menurut peran sistemnya (piutang, ppn_keluaran, dan seterusnya). */
final class Peta
{
    private static array $isi = [];

    public static function akun(string $peran): Akun
    {
        return self::$isi[$peran] ??= Akun::where('peran_sistem', $peran)->first()
            ?? throw new GalatAkuntansi("Akun untuk \"{$peran}\" belum diatur. Buka Pengaturan, Akun bawaan.");
    }

    public static function id(string $peran): int
    {
        return self::akun($peran)->id;
    }

    public static function lupakan(): void
    {
        self::$isi = [];
    }
}
