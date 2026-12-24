<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Kode sekali pakai menurut RFC 6238, cocok dengan Google Authenticator dan sejenisnya. */
final class Totp
{
    private const HURUF = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function rahasia(): string
    {
        return implode('', array_map(fn () => self::HURUF[random_int(0, 31)], range(1, 32)));
    }

    public static function kode(string $rahasia, ?int $waktu = null): string
    {
        $bit = '';
        foreach (str_split($rahasia) as $c) {
            $bit .= str_pad(decbin(strpos(self::HURUF, $c)), 5, '0', STR_PAD_LEFT);
        }
        $kunci = implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bit, 8), fn ($b) => strlen($b) === 8)));
        $h = hash_hmac('sha1', pack('J', intdiv($waktu ?? time(), 30)), $kunci, true);
        $o = ord($h[19]) & 15;
        $n = unpack('N', substr($h, $o, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function cocok(string $rahasia, string $kode): bool
    {
        $kode = preg_replace('/\D/', '', $kode);
        foreach ([-30, 0, 30] as $g) {
            if (hash_equals(self::kode($rahasia, time() + $g), $kode)) {
                return true;
            }
        }

        return false;
    }

    public static function alamat(string $rahasia, string $email): string
    {
        $n = rawurlencode(config('app.name'));

        return "otpauth://totp/{$n}:".rawurlencode($email)."?secret={$rahasia}&issuer={$n}";
    }

    public static function qr(string $isi, int $ukuran = 200): string
    {
        $s = (new Writer(new ImageRenderer(new RendererStyle($ukuran, 1), new SvgImageBackEnd)))->writeString($isi);

        return preg_replace('/^<\?xml.*?\?>\s*/', '', $s);
    }
}
