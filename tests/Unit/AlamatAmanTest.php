<?php

namespace Tests\Unit;

use App\Akuntansi\GalatAkuntansi;
use App\Support\AlamatAman;
use GuzzleHttp\Psr7\Request;
use Tests\TestCase;

class AlamatAmanTest extends TestCase
{
    public function test_jaringan_dalam_ditolak(): void
    {
        foreach (['127.0.0.1', '10.1.2.3', '192.168.1.1', '169.254.169.254', '100.64.0.1', '100.127.255.254', '198.18.0.1', '224.0.0.1', '0.0.0.0', '::1', '::ffff:127.0.0.1', 'fd00::1', 'fe80::1', '64:ff9b::7f00:1', '2002:7f00:1::1'] as $ip) {
            $this->assertFalse(AlamatAman::umum($ip), $ip);
        }
        foreach (['93.184.216.34', '100.63.255.255', '100.128.0.1', '2606:4700:4700::1111'] as $ip) {
            $this->assertTrue(AlamatAman::umum($ip), $ip);
        }
        foreach (['http://93.184.216.34', 'https://[::1]/x', 'https://localhost/', 'https://100.64.1.1'] as $u) {
            try {
                AlamatAman::cek($u);
                $this->fail($u);
            } catch (GalatAkuntansi) {
            }
        }
    }

    public function test_panggilan_dikunci_ke_alamat_yang_diperiksa(): void
    {
        $x = new \ReflectionProperty(AlamatAman::class, 'ip');
        $x->setValue(null, ['toko.contoh' => ['93.184.216.34', '2606:4700::1']]);
        $o = null;
        $f = AlamatAman::kunci(function ($r, $opsi) use (&$o) {
            $o = $opsi;
        });
        $f(new Request('GET', 'https://toko.contoh/a'), []);
        $this->assertSame(['toko.contoh:443:93.184.216.34,[2606:4700::1]'], $o['curl'][CURLOPT_RESOLVE]);
        $f(new Request('GET', 'https://lain.contoh/a'), []);
        $this->assertSame([], $o);
        $x->setValue(null, []);
    }
}
