<?php

namespace App\Support;

use App\Akuntansi\GalatAkuntansi;

/** Mencegah webhook dipakai untuk memanggil jaringan internal server. */
final class AlamatAman
{
    public static function cek(string $url): void
    {
        $u = parse_url($url);
        $host = $u['host'] ?? '';
        if (($u['scheme'] ?? '') !== 'https' || $host === '') {
            throw new GalatAkuntansi('Alamat harus diawali https://');
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (! $ip) {
            throw new GalatAkuntansi('Alamat tidak ditemukan.');
        }
        foreach ($ip as $x) {
            if (! filter_var($x, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new GalatAkuntansi('Alamat jaringan internal tidak boleh dipakai.');
            }
        }
    }
}
