<?php

namespace App\Sambungan\Pajak;

/** PJAP tiruan untuk mencoba alur di perusahaan contoh. Tidak ada yang sampai ke DJP. */
class Simulasi extends Sipajak
{
    public const LABEL = 'Simulasi pajak';

    public const KET = 'Jawaban karangan untuk mencoba alurnya. Tidak ada yang sampai ke DJP.';

    public const SYARAT = 'Tidak perlu akun. Hanya ada di perusahaan contoh. Passphrase apa pun diterima, kecuali kata "salah" untuk mencoba penolakan.';

    public const SIMULASI = true;

    public static function isian(): array
    {
        return [];
    }

    public function percobaan(): bool
    {
        return true;
    }

    public function uji(): string
    {
        return 'Simulasi siap. Tidak ada yang sampai ke DJP.';
    }

    public function kirim(string $jenis, array $isi, string $sandiTtd): array
    {
        if ($sandiTtd === 'salah') {
            return self::jawab('ditolak', galat: 'Simulasi: passphrase salah.');
        }
        $n = 'SIMULASI-'.strtoupper(substr(hash('sha256', json_encode($isi)), 0, 10));

        return $jenis === 'spt' ? self::jawab('menunggu', null, $n) : self::jawab('disetujui', $n, $n);
    }

    public function status(string $jenis, array $isi, ?string $nomor, ?string $acuan): array
    {
        return self::jawab('disetujui', $nomor ?? $acuan, $acuan);
    }

    public function batalkan(string $jenis, array $isi, ?string $nomor, ?string $acuan, string $sandiTtd): array
    {
        return self::jawab('batal', $nomor, $acuan);
    }
}
