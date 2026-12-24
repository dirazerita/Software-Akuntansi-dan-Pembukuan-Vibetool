<?php

namespace App\Sambungan;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Models\Sambungan;

final class Daftar
{
    public const GOLONGAN = [
        'bank' => ['Mutasi bank', 'Mutasi rekening masuk sendiri, lalu dicocokkan dengan catatan Anda.', 'landmark'],
        'toko' => ['Toko daring', 'Pesanan masuk jadi faktur, dan uang yang cair dicatat beserta biaya marketplace-nya.', 'store'],
        'pajak' => ['Pajak lewat PJAP', 'Faktur pajak, bukti potong, kode billing, dan SPT dikirim ke DJP lewat penyedia yang ditunjuk DJP.', 'percent'],
    ];

    private const KELAS = [
        'bank' => ['moota' => Bank\Moota::class, 'mutasibank' => Bank\Mutasibank::class, 'snap' => Bank\Snap::class, 'simulasi' => Bank\Simulasi::class],
        'toko' => ['woocommerce' => Toko\Woocommerce::class, 'shopee' => Toko\Shopee::class, 'tiktok' => Toko\Tiktok::class, 'lazada' => Toko\Lazada::class, 'simulasi' => Toko\Simulasi::class],
        'pajak' => ['sipajak' => Pajak\Sipajak::class, 'simulasi' => Pajak\Simulasi::class],
    ];

    /** @return array<string,class-string<Penyedia>> Simulasi hanya ada di perusahaan contoh. */
    public static function penyedia(string $golongan): array
    {
        return array_filter(self::KELAS[$golongan] ?? [], fn ($k) => ! $k::SIMULASI || Konteks::perusahaan()->contoh);
    }

    /** @return class-string<Penyedia> */
    public static function kelas(string $golongan, string $penyedia): string
    {
        return self::KELAS[$golongan][$penyedia] ?? throw new GalatAkuntansi('Penyedia itu tidak dikenal.');
    }

    public static function buat(Sambungan $s): Penyedia
    {
        $k = self::kelas($s->golongan, $s->penyedia);
        if ($k::SIMULASI && ! Konteks::perusahaan()->contoh) {
            throw new GalatAkuntansi('Simulasi hanya bisa dipakai di perusahaan contoh.');
        }

        return new $k($s);
    }

    /** Sambungan siap dipakai bila semua isian wajibnya terisi. */
    public static function lengkap(Sambungan $s): ?string
    {
        foreach (self::kelas($s->golongan, $s->penyedia)::isian() as $x) {
            [$k, $label, $t] = $x;
            if ($t !== 'centang' && ! ($x[4] ?? false) && ($s->isi[$k] ?? '') === '') {
                return $label;
            }
        }

        return null;
    }
}
