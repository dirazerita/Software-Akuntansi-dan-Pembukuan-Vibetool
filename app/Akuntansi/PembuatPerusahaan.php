<?php

namespace App\Akuntansi;

use App\Models\Akun;
use App\Models\Anggota;
use App\Models\Gudang;
use App\Models\Kontak;
use App\Models\LevelHarga;
use App\Models\Pajak;
use App\Models\Peran;
use App\Models\Perusahaan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PembuatPerusahaan
{
    public static function buat(array $data, ?User $pemilik = null): Perusahaan
    {
        return DB::transaction(function () use ($data, $pemilik) {
            $data['standar'] ??= ($data['bidang'] ?? '') === 'nonlaba' ? 'nonlaba' : 'emkm';
            $p = Perusahaan::create($data + ['setelan' => ['mode_sederhana' => false]]);

            return Konteks::untuk($p, function () use ($p, $pemilik) {
                self::akun($p);
                self::pajak();
                Gudang::create(['kode' => 'UTM', 'nama' => 'Gudang utama', 'utama' => true]);
                Gudang::create(['kode' => 'KSN', 'nama' => 'Titipan konsinyasi', 'jenis' => 'konsinyasi']);
                LevelHarga::create(['nama' => 'Grosir']);
                Kontak::create(['kode' => 'K-UMUM', 'nama' => 'Pelanggan umum', 'pelanggan' => true]);
                foreach (Peran::bawaan() as $r) {
                    $peran = Peran::create($r);
                    if ($r['pemilik'] && $pemilik) {
                        Anggota::create(['perusahaan_id' => $p->id, 'user_id' => $pemilik->id, 'peran_id' => $peran->id]);
                        $pemilik->update(['perusahaan_terakhir_id' => $p->id]);
                    }
                }

                return $p->fresh();
            });
        });
    }

    private static function akun(Perusahaan $p): void
    {
        $induk = null;
        foreach (TemplatAkun::untuk($p->bidang) as $x) {
            [$kode, $nama, $tipe, $peran] = $x;
            $lain = $x[4] ?? [];
            $rinci = str_starts_with($kode, '-');
            $a = Akun::create([
                'kode' => ltrim($kode, '-'), 'nama' => $nama, 'tipe' => $tipe, 'peran_sistem' => $peran, 'induk_id' => $rinci ? $induk : null,
                'koreksi_fiskal' => $lain['koreksi'] ?? 'tidak', 'kategori_118' => $lain['k118'] ?? null, 'arus_kas' => $lain['arus'] ?? null,
            ]);
            if (! $rinci) {
                $induk = $a->id;
            }
        }
    }

    private static function pajak(): void
    {
        foreach (TemplatAkun::pajak() as $t) {
            Pajak::create([
                'nama' => $t['nama'], 'jenis' => $t['jenis'], 'tarif' => $t['tarif'], 'dpp_pembilang' => $t['p'] ?? 1, 'dpp_penyebut' => $t['q'] ?? 1,
                'pemotongan' => $t['potong'] ?? false, 'akun_jual_id' => Peta::id($t['jual']), 'akun_beli_id' => Peta::id($t['beli']),
                'kode_transaksi' => $t['kt'] ?? null, 'kode_objek' => $t['ko'] ?? null, 'dasar_hukum' => $t['dasar'],
            ]);
        }
    }
}
