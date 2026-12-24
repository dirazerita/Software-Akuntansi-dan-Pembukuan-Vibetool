<?php

namespace App\Akuntansi;

use App\Models\Anggota;
use App\Models\Perusahaan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Perusahaan yang sedang dibuka. Semua kueri data usaha otomatis dibatasi ke sini. */
final class Konteks
{
    private static ?Perusahaan $perusahaan = null;

    private static ?Anggota $anggota = null;

    private static bool $lepas = false;

    public static function pakai(?Perusahaan $p, ?Anggota $a = null): void
    {
        self::$perusahaan = $p;
        self::$anggota = $a;
        Peta::lupakan();
    }

    public static function perusahaan(): Perusahaan
    {
        return self::$perusahaan ?? throw new LogicException('Belum ada perusahaan yang dibuka.');
    }

    public static function ada(): bool
    {
        return self::$perusahaan !== null;
    }

    public static function id(): int
    {
        return self::perusahaan()->id;
    }

    public static function anggota(): ?Anggota
    {
        return self::$anggota;
    }

    public static function dilepas(): bool
    {
        return self::$lepas;
    }

    /**
     * Antrekan pencatatan satu perusahaan sampai transaksi basis data selesai, supaya dua orang yang menyimpan
     * bersamaan tidak memakai stok atau sisa tagihan yang sama. Dipanggil di awal DB::transaction.
     */
    public static function kunci(?Model $m = null): void
    {
        DB::table('perusahaan')->where('id', self::id())->lockForUpdate()->value('id');
        if ($m?->exists && array_key_exists('status', $m->getAttributes())) {
            $kini = DB::table($m->getTable())->where('id', $m->getKey())->value('status');
            if ($kini !== $m->getRawOriginal('status')) {
                throw new GalatAkuntansi('Data ini baru saja diubah. Muat ulang halamannya, lalu coba lagi.');
            }
        }
    }

    /** Jalankan kode tanpa pembatas perusahaan. Hanya untuk proses sistem. */
    public static function tanpaBatas(callable $f): mixed
    {
        $dulu = self::$lepas;
        self::$lepas = true;
        try {
            return $f();
        } finally {
            self::$lepas = $dulu;
        }
    }

    public static function untuk(Perusahaan $p, callable $f): mixed
    {
        [$pp, $aa] = [self::$perusahaan, self::$anggota];
        self::pakai($p);
        try {
            return $f($p);
        } finally {
            self::pakai($pp, $aa);
        }
    }

    public static function boleh(string $izin): bool
    {
        if (! self::$anggota) {
            return app()->runningInConsole() && ! app()->runningUnitTests();
        }

        return self::$anggota->boleh($izin);
    }
}
