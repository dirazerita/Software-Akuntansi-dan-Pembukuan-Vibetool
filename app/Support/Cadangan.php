<?php

namespace App\Support;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Models\Anggota;
use App\Models\Peran;
use App\Models\Perusahaan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Cadangan satu perusahaan dalam satu berkas ZIP: satu berkas JSON per tabel ditambah lampiran.
 * Pemulihan selalu membuat perusahaan baru, jadi tidak pernah menimpa buku yang sedang dipakai.
 */
final class Cadangan
{
    public const VERSI = 1;

    /** Urut dari induk ke anak supaya kunci asing sudah ada saat baris dibuat. */
    private const TABEL = [
        'cabang', 'departemen', 'akun', 'kurs', 'level_harga', 'peran', 'kontak', 'proyek', 'pajak', 'nomor_urut', 'gudang', 'kategori_produk', 'produk', 'produk_satuan', 'produk_harga', 'produk_komponen',
        'jurnal', 'jurnal_baris', 'dokumen', 'dokumen_baris', 'pembayaran', 'pembayaran_alokasi', 'giro', 'transfer_kas', 'rekonsiliasi', 'aturan_bank', 'mutasi_bank', 'gerak_stok', 'gerak_stok_baris', 'stok_lapis', 'stok_mutasi',
        'aset', 'aset_riwayat', 'pinjaman', 'pinjaman_angsuran', 'amortisasi', 'berulang', 'anggaran', 'anggaran_baris', 'catatan_waktu', 'karyawan', 'komponen_gaji', 'karyawan_komponen', 'penggajian', 'slip_gaji', 'absensi', 'kasbon',
        'aturan_persetujuan', 'persetujuan', 'jejak_audit', 'lampiran', 'peluang', 'aktivitas', 'kolom_kustom', 'laporan_tersimpan', 'target_penjualan', 'catatan_utang', 'sku_toko', 'pesanan_toko', 'kiriman_pajak',
    ];

    /** Kolom rujukan yang tidak punya kunci asing di basis data. */
    private const RUJUKAN = [
        'sales_id' => 'kontak', 'gudang_id' => 'gudang', 'rekonsiliasi_id' => 'rekonsiliasi', 'balik_dari_id' => 'jurnal', 'asal_baris_id' => 'dokumen_baris', 'departemen_id' => 'departemen', 'proyek_id' => 'proyek', 'cabang_id' => 'cabang',
        'akun_id' => 'akun', 'akun_kas_id' => 'akun', 'kontak_id' => 'kontak', 'produk_id' => 'produk', 'pajak_id' => 'pajak', 'potong_id' => 'pajak', 'jurnal_id' => 'jurnal', 'dokumen_id' => 'dokumen', 'pembayaran_id' => 'pembayaran',
    ];

    private const KELAS = ['Dokumen' => 'dokumen', 'Pembayaran' => 'pembayaran', 'TransferKas' => 'transfer_kas', 'GerakStok' => 'gerak_stok', 'Aset' => 'aset', 'Pinjaman' => 'pinjaman', 'PinjamanAngsuran' => 'pinjaman_angsuran', 'Penggajian' => 'penggajian', 'Kasbon' => 'kasbon', 'Kontak' => 'kontak', 'Proyek' => 'proyek', 'Produk' => 'produk', 'Karyawan' => 'karyawan', 'Amortisasi' => 'amortisasi', 'Giro' => 'giro', 'MutasiBank' => 'mutasi_bank', 'Jurnal' => 'jurnal', 'Akun' => 'akun', 'AsetRiwayat' => 'aset_riwayat', 'Pajak' => 'pajak', 'Gudang' => 'gudang', 'CatatanUtang' => 'catatan_utang'];

    /** @return array<string,array{0:string,1:string}> tabel anak => [kolom, tabel induk] */
    private static function anak(): array
    {
        $h = [];
        foreach (self::TABEL as $t) {
            if (! Schema::hasColumn($t, 'perusahaan_id')) {
                foreach (Schema::getForeignKeys($t) as $f) {
                    if (in_array($f['foreign_table'], self::TABEL, true) && $f['columns'][0] === ['anggaran_baris' => 'anggaran_id', 'dokumen_baris' => 'dokumen_id', 'gerak_stok_baris' => 'gerak_stok_id', 'karyawan_komponen' => 'karyawan_id', 'pembayaran_alokasi' => 'pembayaran_id', 'pinjaman_angsuran' => 'pinjaman_id', 'produk_harga' => 'produk_id', 'produk_komponen' => 'produk_id', 'produk_satuan' => 'produk_id', 'slip_gaji' => 'penggajian_id'][$t]) {
                        $h[$t] = [$f['columns'][0], $f['foreign_table']];
                    }
                }
            }
        }

        return $h;
    }

    private static function kueri(string $t, int $id, array $anak)
    {
        return isset($anak[$t]) ? DB::table($t)->whereIn($anak[$t][0], fn ($q) => $q->select('id')->from($anak[$t][1])->where('perusahaan_id', $id)) : DB::table($t)->where('perusahaan_id', $id);
    }

    public static function buat(string $tujuan): void
    {
        $p = Konteks::perusahaan();
        $z = new ZipArchive;
        if ($z->open($tujuan, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new GalatAkuntansi('Berkas cadangan tidak bisa dibuat.');
        }
        $anak = self::anak();
        $jumlah = [];
        DB::transaction(function () use ($z, $p, $anak, &$jumlah) {
            foreach (self::TABEL as $t) {
                $baris = self::kueri($t, $p->id, $anak)->orderBy('id')->get();
                $jumlah[$t] = $baris->count();
                if ($jumlah[$t]) {
                    $z->addFromString("data/{$t}.json", json_encode($baris, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                }
            }
        });
        foreach (DB::table('lampiran')->where('perusahaan_id', $p->id)->pluck('berkas') as $b) {
            if (Storage::exists($b)) {
                $z->addFile(Storage::path($b), 'lampiran/'.basename($b));
            }
        }
        $usaha = collect($p->getAttributes())->except(['id', 'induk_id', 'logo', 'created_at', 'updated_at'])->all();
        $z->addFromString('cadangan.json', json_encode(['aplikasi' => 'akuntansi-vibetool', 'versi' => self::VERSI, 'dibuat' => now()->toIso8601String(), 'perusahaan' => $usaha, 'jumlah' => $jumlah], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $z->close();
    }

    public static function pulihkan(string $berkas, User $pemilik): Perusahaan
    {
        $z = new ZipArchive;
        $kepala = $z->open($berkas) === true ? json_decode((string) $z->getFromName('cadangan.json'), true) : null;
        if (($kepala['aplikasi'] ?? '') !== 'akuntansi-vibetool') {
            throw new GalatAkuntansi('Ini bukan berkas cadangan aplikasi ini.');
        }
        if ($kepala['versi'] > self::VERSI) {
            throw new GalatAkuntansi('Cadangan ini dibuat dengan versi aplikasi yang lebih baru. Perbarui aplikasinya dulu.');
        }
        try {
            return DB::transaction(function () use ($z, $kepala, $pemilik) {
                $kolomUsaha = array_flip(Schema::getColumnListing('perusahaan'));
                $usaha = array_intersect_key($kepala['perusahaan'], $kolomUsaha);
                $usaha['nama'] = mb_substr($usaha['nama'], 0, 170).' (pulihan '.now()->format('d-m-Y H.i').')';
                $pid = DB::table('perusahaan')->insertGetId($usaha + ['created_at' => now(), 'updated_at' => now()]);
                $peta = [];
                $tunda = [];
                foreach (self::TABEL as $t) {
                    $isi = json_decode((string) $z->getFromName("data/{$t}.json"), true) ?: [];
                    if (! $isi) {
                        continue;
                    }
                    $kolom = array_flip(Schema::getColumnListing($t));
                    $rujuk = [];
                    foreach (Schema::getForeignKeys($t) as $f) {
                        $rujuk[$f['columns'][0]] = $f['foreign_table'];
                    }
                    foreach (array_keys($kolom) as $k) {
                        if (! isset($rujuk[$k]) && isset(self::RUJUKAN[$k])) {
                            $rujuk[$k] = self::RUJUKAN[$k];
                        }
                    }
                    unset($rujuk['perusahaan_id']);
                    foreach ($isi as $b) {
                        $lama = $b['id'];
                        $b = array_intersect_key($b, $kolom);
                        unset($b['id']);
                        if (isset($kolom['perusahaan_id'])) {
                            $b['perusahaan_id'] = $pid;
                        }
                        $susul = [];
                        foreach ($rujuk as $k => $ke) {
                            if (($b[$k] ?? null) === null) {
                                continue;
                            }
                            if ($ke === 'users') {
                                $b[$k] = null;
                            } elseif (isset($peta[$ke][$b[$k]])) {
                                $b[$k] = $peta[$ke][$b[$k]];
                            } else {
                                $susul[$k] = [$ke, $b[$k]];
                                $b[$k] = null;
                            }
                        }
                        foreach (['sumber' => 'sumber', 'rujuk' => 'rujuk'] as $m) {
                            if (isset($b["{$m}_type"], $b["{$m}_id"])) {
                                $susul["{$m}_id"] = [self::KELAS[$b["{$m}_type"]] ?? null, $b["{$m}_id"]];
                            }
                        }
                        if ($t === 'stok_mutasi') {
                            foreach (['rujuk_id' => 'stok_mutasi', 'baris_id' => ($b['sumber_type'] ?? '') === 'GerakStok' ? 'gerak_stok_baris' : 'dokumen_baris'] as $k => $ke) {
                                if (isset($b[$k])) {
                                    $susul[$k] = [$ke, $b[$k]];
                                }
                            }
                        }
                        if ($t === 'jejak_audit' && isset($b['objek_id'])) {
                            $susul['objek_id'] = [self::KELAS[$b['objek']] ?? null, $b['objek_id']];
                        }
                        // Alamat publik lama tetap milik buku aslinya.
                        if (isset($b['token'])) {
                            $b['token'] = Str::random(40);
                        }
                        if ($t === 'berulang') {
                            $b['aktif'] = false;
                        }
                        if ($t === 'laporan_tersimpan') {
                            $b['jadwal'] = null;
                        }
                        if ($t === 'lampiran') {
                            $f = 'lampiran/'.$pid.'/'.basename($b['berkas']);
                            if (($data = $z->getFromName('lampiran/'.basename($b['berkas']))) !== false) {
                                Storage::put($f, $data);
                            }
                            $b['berkas'] = $f;
                        }
                        $baru = DB::table($t)->insertGetId($b);
                        $peta[$t][$lama] = $baru;
                        if ($susul) {
                            $tunda[] = [$t, $baru, $susul];
                        }
                    }
                }
                foreach ($tunda as [$t, $id, $susul]) {
                    DB::table($t)->where('id', $id)->update(array_map(fn ($x) => $x[0] ? ($peta[$x[0]][$x[1]] ?? null) : null, $susul));
                }
                self::sesuaikanJson($pid, $peta);
                $p = Perusahaan::findOrFail($pid);
                $peran = Peran::withoutGlobalScopes()->where('perusahaan_id', $pid)->where('pemilik', true)->firstOrFail();
                Anggota::create(['perusahaan_id' => $pid, 'user_id' => $pemilik->id, 'peran_id' => $peran->id]);
                $pemilik->update(['perusahaan_terakhir_id' => $pid]);

                return $p;
            });
        } catch (GalatAkuntansi $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new GalatAkuntansi('Cadangan ini tidak bisa dipulihkan karena isinya tidak lengkap. Buku yang sekarang tidak berubah.');
        }
    }

    /** Isi transaksi berulang menyimpan nomor kontak, produk, dan akun di dalam JSON. */
    private static function sesuaikanJson(int $pid, array $peta): void
    {
        $ganti = function ($x) use (&$ganti, $peta) {
            foreach ($x as $k => $v) {
                if (is_array($v)) {
                    $x[$k] = $ganti($v);
                } elseif ($v && isset(self::RUJUKAN[$k])) {
                    $x[$k] = $peta[self::RUJUKAN[$k]][$v] ?? null;
                }
            }

            return $x;
        };
        foreach (DB::table('berulang')->where('perusahaan_id', $pid)->get() as $b) {
            DB::table('berulang')->where('id', $b->id)->update(['isi' => json_encode($ganti(json_decode($b->isi, true)))]);
        }
        // Tanda "sudah dikirim ke DJP" ikut menunjuk ke faktur dan pembayaran di buku pulihan.
        foreach (DB::table('kiriman_pajak')->where('perusahaan_id', $pid)->whereIn('jenis', ['faktur', 'bupot'])->get(['id', 'jenis', 'kunci']) as $k) {
            $x = explode('|', $k->kunci);
            if ($k->jenis === 'faktur') {
                $x[0] = $peta['dokumen'][(int) $x[0]] ?? 0;
            } elseif (preg_match('#^/(dokumen|pembayaran)/(\d+)$#', $x[0], $m)) {
                $x[0] = "/{$m[1]}/".($peta[$m[1]][(int) $m[2]] ?? 0);
                isset($x[1]) && $x[1] = $peta['pajak'][(int) $x[1]] ?? 0;
            }
            DB::table('kiriman_pajak')->where('id', $k->id)->update(['kunci' => implode('|', $x)]);
        }
        $u = json_decode((string) DB::table('perusahaan')->where('id', $pid)->value('setelan'), true) ?: [];
        foreach ($u['toko'] ?? [] as $kanal => $a) {
            foreach (['akun_id' => 'akun', 'biaya_id' => 'akun', 'gudang_id' => 'gudang', 'pajak_id' => 'pajak'] as $k => $t) {
                if (is_int($a[$k] ?? null)) {
                    $u['toko'][$kanal][$k] = $peta[$t][$a[$k]] ?? null;
                }
            }
        }
        if (isset($u['toko'])) {
            DB::table('perusahaan')->where('id', $pid)->update(['setelan' => json_encode($u)]);
        }
    }

    /** Hapus semua data satu perusahaan, dari anak ke induk. */
    public static function kosongkan(Perusahaan $p): void
    {
        $anak = self::anak();
        foreach (DB::table('lampiran')->where('perusahaan_id', $p->id)->pluck('berkas') as $b) {
            Storage::delete($b);
        }
        $jalan = DB::getDriverName() === 'sqlite'
            ? function (callable $f) {
                DB::statement('PRAGMA defer_foreign_keys = ON');
                $f();
            }
        : fn (callable $f) => Schema::withoutForeignKeyConstraints($f);
        $jalan(function () use ($p, $anak) {
            foreach (['tautan_bayar', 'pemberitahuan', 'kunci_api', 'webhook', 'integrasi', 'sambungan'] as $t) {
                DB::table($t)->where('perusahaan_id', $p->id)->delete();
            }
            foreach (array_keys($anak) as $t) {
                self::kueri($t, $p->id, $anak)->delete();
            }
            DB::table('anggota')->where('perusahaan_id', $p->id)->delete();
            foreach (array_diff(array_reverse(self::TABEL), array_keys($anak)) as $t) {
                DB::table($t)->where('perusahaan_id', $p->id)->delete();
            }
            DB::table('perusahaan')->where('induk_id', $p->id)->update(['induk_id' => null]);
            DB::table('perusahaan')->where('id', $p->id)->delete();
        });
    }
}
