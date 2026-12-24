<?php

namespace Tests\Unit;

use App\Akuntansi\Uang;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UangTest extends TestCase
{
    public static function angka(): array
    {
        return [
            ['1.250.000', 125000000], ['1.250.000,50', 125000050], ['1250000.5', 125000050], ['Rp 15.000', 1500000], ['1,250,000.75', 125000075],
            ['-5.000', -500000], ['(5.000)', -500000], ['0,005', 1], ['12,5', 1250], [1250, 125000], [0.1 + 0.2, 30], ['', 0], [null, 0], ['1.5', 150], ['1.500', 150000],
        ];
    }

    #[DataProvider('angka')]
    public function test_membaca_angka(mixed $teks, int $sen): void
    {
        $this->assertSame($sen, Uang::urai($teks));
    }

    public function test_menolak_teks_bukan_angka(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Uang::urai('12abc');
    }

    public function test_pembulatan_simetris_dan_aman_dari_luapan(): void
    {
        $this->assertSame(3, Uang::kaliBagi(5, 1, 2));
        $this->assertSame(-3, Uang::kaliBagi(-5, 1, 2));
        $this->assertSame(2, Uang::kaliBagi(7, 1, 3));
        $this->assertSame(900_000_000_000_000_000, Uang::kaliBagi(900_000_000_000_000_000, 1_000_000_000, 1_000_000_000));
    }

    public function test_alokasi_selalu_habis(): void
    {
        mt_srand(7);
        for ($i = 0; $i < 300; $i++) {
            $bobot = array_map(fn () => mt_rand(0, 99999), range(1, mt_rand(1, 9)));
            $nilai = mt_rand(-10_000_000, 10_000_000);
            $this->assertSame($nilai, array_sum(Uang::alokasi($nilai, $bobot)));
        }
    }

    public function test_tulisan_dan_terbilang(): void
    {
        $this->assertSame('1.250.000,50', Uang::tulis(125000050));
        $this->assertSame('-Rp5.000', Uang::rp(-500000));
        $this->assertSame('1,5', Uang::tulisQty(15000));
        $this->assertSame('satu juta dua ratus lima puluh ribu rupiah', Uang::terbilang(125000000));
        $this->assertSame('seribu sebelas rupiah', Uang::terbilang(101100));
    }
}
