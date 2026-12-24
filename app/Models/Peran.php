<?php

namespace App\Models;

class Peran extends Dasar
{
    protected $table = 'peran';

    protected $attributes = ['pemilik' => false];

    protected $casts = ['izin' => 'array', 'pemilik' => 'boolean'];

    public const MODUL = [
        'penjualan' => 'Penjualan', 'pembelian' => 'Pembelian dan biaya', 'kas' => 'Kas dan bank', 'persediaan' => 'Persediaan',
        'akuntansi' => 'Akuntansi', 'aset' => 'Aset dan pinjaman', 'pajak' => 'Pajak', 'gaji' => 'Gaji', 'klaim' => 'Klaim biaya', 'proyek' => 'Proyek',
        'kontak' => 'Kontak dan CRM', 'laporan' => 'Laporan', 'pengaturan' => 'Pengaturan',
    ];

    public const AKSI = ['lihat' => 'Lihat', 'buat' => 'Buat dan ubah', 'hapus' => 'Batalkan dan hapus', 'setujui' => 'Setujui'];

    public function boleh(string $izin): bool
    {
        return $this->pemilik || in_array($izin, $this->izin ?? [], true);
    }

    public static function semuaIzin(array $modul, array $aksi = ['lihat', 'buat', 'hapus', 'setujui']): array
    {
        $hasil = [];
        foreach ($modul as $m) {
            foreach ($aksi as $a) {
                $hasil[] = "{$m}.{$a}";
            }
        }

        return $hasil;
    }

    /** Peran bawaan untuk perusahaan baru. */
    public static function bawaan(): array
    {
        return [
            ['nama' => 'Pemilik', 'pemilik' => true, 'izin' => []],
            ['nama' => 'Akuntan', 'pemilik' => false, 'izin' => self::semuaIzin(array_keys(array_diff_key(self::MODUL, ['pengaturan' => 1])))],
            ['nama' => 'Kasir', 'pemilik' => false, 'izin' => ['penjualan.lihat', 'penjualan.buat', 'kontak.lihat', 'kontak.buat', 'persediaan.lihat']],
            ['nama' => 'Admin penjualan', 'pemilik' => false, 'izin' => [...self::semuaIzin(['penjualan', 'kontak'], ['lihat', 'buat', 'hapus']), 'persediaan.lihat']],
            ['nama' => 'Admin pembelian dan gudang', 'pemilik' => false, 'izin' => [...self::semuaIzin(['pembelian', 'persediaan'], ['lihat', 'buat', 'hapus']), 'kontak.lihat', 'kontak.buat']],
            ['nama' => 'Karyawan', 'pemilik' => false, 'izin' => ['klaim.lihat', 'klaim.buat']],
            ['nama' => 'Hanya melihat', 'pemilik' => false, 'izin' => self::semuaIzin(array_keys(array_diff_key(self::MODUL, ['pengaturan' => 1, 'gaji' => 1, 'klaim' => 1])), ['lihat'])],
        ];
    }
}
