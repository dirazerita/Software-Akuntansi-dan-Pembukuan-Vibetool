<?php

namespace App\Support;

use App\Akuntansi\GalatAkuntansi;
use Psr\Http\Message\RequestInterface;

/** Mencegah alamat yang diketik pengguna dipakai untuk memanggil jaringan internal server. */
final class AlamatAman
{
    /** @var array<string,string[]> alamat IP yang sudah diperiksa untuk tiap nama server */
    private static array $ip = [];

    public static function cek(string $url): void
    {
        $u = parse_url($url);
        $host = strtolower(trim($u['host'] ?? '', '[]'));
        if (($u['scheme'] ?? '') !== 'https' || $host === '') {
            throw new GalatAkuntansi('Alamat harus diawali https://');
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : [...(gethostbynamel($host) ?: []), ...array_filter(array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'))];
        if (! $ip) {
            throw new GalatAkuntansi('Alamat tidak ditemukan.');
        }
        foreach ($ip as $x) {
            if (! self::umum($x)) {
                throw new GalatAkuntansi('Alamat jaringan internal tidak boleh dipakai.');
            }
        }
        self::$ip[$host] = array_values(array_unique($ip));
    }

    /** Benar bila alamat IP itu ada di internet umum, bukan jaringan dalam, server sendiri, atau alamat khusus. */
    public static function umum(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $n = ip2long($ip);
            foreach ([['100.64.0.0', 10], ['192.0.0.0', 24], ['198.18.0.0', 15], ['224.0.0.0', 3]] as [$jaring, $bit]) {
                if ($n >> (32 - $bit) === ip2long($jaring) >> (32 - $bit)) {
                    return false;
                }
            }

            return true;
        }
        // IPv6 umum hanya 2000::/3; 6to4 dan Teredo bisa membungkus alamat jaringan dalam.
        $b = inet_pton($ip);

        return (ord($b[0]) & 0xE0) === 0x20 && ! str_starts_with($b, "\x20\x02") && ! str_starts_with($b, "\x20\x01\x00\x00");
    }

    /** Hubungi persis alamat IP yang sudah diperiksa, supaya jawaban DNS yang berubah tidak mengalihkannya. */
    public static function kunci(callable $lanjut): callable
    {
        return function (RequestInterface $r, array $o) use ($lanjut) {
            $h = strtolower(trim($r->getUri()->getHost(), '[]'));
            if (isset(self::$ip[$h]) && ! filter_var($h, FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
                $ip = array_map(fn ($x) => str_contains($x, ':') ? "[{$x}]" : $x, self::$ip[$h]);
                $o['curl'][CURLOPT_RESOLVE] = [$h.':'.($r->getUri()->getPort() ?: 443).':'.implode(',', $ip)];
            }

            return $lanjut($r, $o);
        };
    }
}
