<?php

namespace App\Akuntansi;

use App\Models\Akun;
use App\Models\Aset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class MesinAset
{
    public const METODE = ['garis_lurus' => 'Garis lurus', 'saldo_menurun' => 'Saldo menurun ganda', 'angka_tahun' => 'Jumlah angka tahun', 'unit_produksi' => 'Unit produksi', 'tidak' => 'Tidak disusutkan'];

    public const KELOMPOK = ['1' => 'Kelompok 1 (4 tahun)', '2' => 'Kelompok 2 (8 tahun)', '3' => 'Kelompok 3 (16 tahun)', '4' => 'Kelompok 4 (20 tahun)', 'bangunan_permanen' => 'Bangunan permanen (20 tahun)', 'bangunan_tidak_permanen' => 'Bangunan tidak permanen (10 tahun)'];

    public static function simpan(array $data): Aset
    {
        return DB::transaction(function () use ($data) {
            Konteks::kunci();
            $lawan = $data['akun_lawan_id'] ?? null;
            unset($data['akun_lawan_id']);
            $data['kode'] = ($data['kode'] ?? null) ?: Nomor::berikut('aset');
            $data['mulai_susut'] = ($data['mulai_susut'] ?? null) ?: $data['tanggal_beli'];
            $data['akumulasi'] = $data['akumulasi_awal'] ?? 0;
            $data['akun_akumulasi_id'] ??= Peta::id('akumulasi');
            $data['akun_beban_id'] ??= Peta::id('beban_penyusutan');
            if (($data['residu'] ?? 0) + $data['akumulasi'] > $data['harga']) {
                throw new GalatAkuntansi('Nilai residu ditambah akumulasi awal melebihi harga perolehan.');
            }
            $a = Aset::create($data);
            $a->riwayat()->create(['tanggal' => $a->tanggal_beli, 'jenis' => 'perolehan', 'jumlah' => $a->harga]);
            if ($lawan) {
                $akun = Akun::findOrFail($lawan);
                MesinJurnal::tulis(['tanggal' => $a->tanggal_beli, 'jenis' => 'aset', 'keterangan' => "Perolehan aset {$a->nama}"], [
                    ['akun_id' => $a->akun_aset_id, 'debit' => $a->harga, 'departemen_id' => $a->departemen_id],
                    ['akun_id' => $a->akun_akumulasi_id, 'kredit' => $a->akumulasi_awal],
                    ['akun_id' => $akun->id, 'kredit' => $a->harga - $a->akumulasi_awal],
                ], $a);
            }

            return $a;
        });
    }

    /** Jadwal penyusutan komersial per bulan: ['2026-01' => sen, ...] */
    public static function jadwal(Aset $a): array
    {
        $dasar = $a->harga - $a->residu;
        $n = (int) $a->umur_bulan;
        if ($n < 1 || $dasar <= 0 || in_array($a->metode, ['tidak', 'unit_produksi'], true)) {
            return [];
        }
        $bulan = $a->mulai_susut->copy()->startOfMonth();
        $hasil = [];
        $sudah = 0;
        $tahun = intdiv($n + 11, 12);
        $angka = intdiv($tahun * ($tahun + 1), 2);
        $bukuAwalTahun = $a->harga;
        for ($i = 0; $i < $n; $i++) {
            if ($i % 12 === 0) {
                $bukuAwalTahun = $a->harga - $sudah;
            }
            $x = match ($a->metode) {
                'saldo_menurun' => Uang::kaliBagi($bukuAwalTahun, 2, $n),
                'angka_tahun' => Uang::kaliBagi($dasar, $tahun - intdiv($i, 12), $angka * 12),
                default => Uang::kaliBagi($dasar, $i + 1, $n) - Uang::kaliBagi($dasar, $i, $n),
            };
            $x = $i === $n - 1 ? $dasar - $sudah : min($x, $dasar - $sudah);
            $sudah += $x;
            $hasil[$bulan->format('Y-m')] = $x;
            $bulan->addMonth();
        }

        return $hasil;
    }

    /** Catat penyusutan semua aset untuk satu bulan. Aman dijalankan berulang. */
    public static function susutkan(string $periode, ?Aset $hanya = null): int
    {
        return DB::transaction(function () use ($periode, $hanya) {
            Konteks::kunci($hanya);
            $akhir = Carbon::parse($periode.'-01')->endOfMonth()->toDateString();
            $jumlah = 0;
            foreach ($hanya ? [$hanya] : Aset::where('status', 'aktif')->where('mulai_susut', '<=', $akhir)->get() as $a) {
                foreach (self::jadwal($a) as $bulan => $nilai) {
                    if ($bulan > $periode) {
                        break;
                    }
                    $jumlah += self::catat($a, $bulan, $nilai);
                }
            }

            return $jumlah;
        });
    }

    private static function catat(Aset $a, string $bulan, int $nilai, int $unit = 0): int
    {
        if ($a->riwayat()->where('jenis', 'penyusutan')->where('periode', $bulan)->exists()) {
            return 0;
        }
        // Bulan yang sudah tercakup akumulasi awal dilewati.
        if ($a->akumulasi_awal > 0 && $a->metode !== 'unit_produksi') {
            $kumulatif = 0;
            foreach (self::jadwal($a) as $b => $x) {
                $kumulatif += $x;
                if ($b === $bulan) {
                    break;
                }
            }
            if ($kumulatif <= $a->akumulasi_awal) {
                return 0;
            }
            $nilai = min($nilai, $kumulatif - $a->akumulasi_awal);
        }
        $nilai = min($nilai, $a->harga - $a->residu - $a->akumulasi);
        if ($nilai <= 0) {
            return 0;
        }
        $tanggal = Carbon::parse($bulan.'-01')->endOfMonth()->toDateString();
        $r = $a->riwayat()->create(['tanggal' => $tanggal, 'jenis' => 'penyusutan', 'periode' => $bulan, 'jumlah' => $nilai, 'unit' => $unit]);
        MesinJurnal::tulis(['tanggal' => $tanggal, 'jenis' => 'aset', 'keterangan' => "Penyusutan {$a->nama} {$bulan}"], [
            ['akun_id' => $a->akun_beban_id, 'debit' => $nilai, 'departemen_id' => $a->departemen_id],
            ['akun_id' => $a->akun_akumulasi_id, 'kredit' => $nilai, 'departemen_id' => $a->departemen_id],
        ], $r);
        $a->update(['akumulasi' => $a->akumulasi + $nilai]);

        return 1;
    }

    public static function pakaiUnit(Aset $a, string $periode, int $unit): void
    {
        if ($a->metode !== 'unit_produksi' || $a->unit_total <= 0) {
            throw new GalatAkuntansi('Aset ini tidak memakai metode unit produksi.');
        }
        if (! self::catat($a, $periode, Uang::kaliBagi($a->harga - $a->residu, $unit, $a->unit_total), $unit)) {
            throw new GalatAkuntansi('Penyusutan bulan itu sudah dicatat atau nilainya nol.');
        }
    }

    public static function lepas(Aset $a, string $tanggal, int $harga, ?int $akunTerima): void
    {
        DB::transaction(function () use ($a, $tanggal, $harga, $akunTerima) {
            Konteks::kunci($a);
            if ($a->status !== 'aktif') {
                throw new GalatAkuntansi('Aset ini sudah dilepas.');
            }
            self::susutkan(Carbon::parse($tanggal)->startOfMonth()->subMonth()->format('Y-m'), $a);
            $a->refresh();
            $baris = [
                ['akun_id' => $a->akun_akumulasi_id, 'debit' => $a->akumulasi],
                ['akun_id' => $a->akun_aset_id, 'kredit' => $a->harga],
                ['akun_id' => Peta::id('laba_aset'), 'kredit' => $harga - $a->nilaiBuku()],
            ];
            if ($harga) {
                $baris[] = ['akun_id' => Akun::findOrFail($akunTerima ?? 0)->id, 'debit' => $harga];
            }
            $r = $a->riwayat()->create(['tanggal' => $tanggal, 'jenis' => 'pelepasan', 'jumlah' => $harga]);
            MesinJurnal::tulis(['tanggal' => $tanggal, 'jenis' => 'aset', 'keterangan' => "Pelepasan aset {$a->nama}"], $baris, $r);
            $a->update(['status' => 'dilepas', 'dilepas_pada' => $tanggal, 'harga_lepas' => $harga]);
        });
    }

    /** Nilai aset menjadi nilai wajar baru, disusutkan lagi selama sisa umur. */
    public static function revaluasi(Aset $a, string $tanggal, int $nilaiBaru, int $sisaBulan): void
    {
        DB::transaction(function () use ($a, $tanggal, $nilaiBaru, $sisaBulan) {
            Konteks::kunci($a);
            self::susutkan(Carbon::parse($tanggal)->startOfMonth()->subMonth()->format('Y-m'), $a);
            $a->refresh();
            $beda = $nilaiBaru - $a->nilaiBuku();
            $r = $a->riwayat()->create(['tanggal' => $tanggal, 'jenis' => 'revaluasi', 'jumlah' => $beda]);
            MesinJurnal::tulis(['tanggal' => $tanggal, 'jenis' => 'aset', 'keterangan' => "Revaluasi {$a->nama}"], [
                ['akun_id' => $a->akun_akumulasi_id, 'debit' => $a->akumulasi],
                ['akun_id' => $a->akun_aset_id, 'debit' => $nilaiBaru - $a->harga],
                ['akun_id' => $beda >= 0 ? Peta::id('surplus_revaluasi') : Peta::id('beban_lain_lain'), 'kredit' => $beda],
            ], $r);
            $a->update(['harga' => $nilaiBaru, 'akumulasi' => 0, 'akumulasi_awal' => 0, 'umur_bulan' => max(1, $sisaBulan), 'mulai_susut' => Carbon::parse($tanggal)->startOfMonth()->toDateString()]);
        });
    }

    /** Penyusutan fiskal satu tahun pajak menurut PMK 72/2023. */
    public static function fiskal(Aset $a, int $tahun): int
    {
        $k = Tarif::data('penyusutan_fiskal.kelompok')[$a->kelompok_fiskal] ?? null;
        $perolehan = $a->riwayat()->where('jenis', 'perolehan')->value('jumlah') ?? $a->harga;
        if (! $k || $a->tanggal_beli->year > $tahun || ($a->dilepas_pada && $a->dilepas_pada->year < $tahun)) {
            return 0;
        }
        $masa = $k['masa'] * 12;
        $bulanSampai = fn (int $th) => max(0, min($masa, ($th - $a->tanggal_beli->year) * 12 + 13 - $a->tanggal_beli->month));
        if ($a->metode_fiskal !== 'saldo_menurun' || ! $k['saldo_menurun']) {
            return Uang::kaliBagi($perolehan, $bulanSampai($tahun), $masa) - Uang::kaliBagi($perolehan, $bulanSampai($tahun - 1), $masa);
        }
        $sisa = $perolehan;
        $x = 0;
        for ($t = $a->tanggal_beli->year; $t <= $tahun; $t++) {
            $bulan = $bulanSampai($t) - $bulanSampai($t - 1);
            $x = $bulanSampai($t) >= $masa && $bulan > 0 ? $sisa : Uang::kaliBagi(Uang::persen($sisa, (int) round($k['saldo_menurun'] * 10000)), $bulan, 12);
            $sisa -= $x;
        }

        return $x;
    }
}
