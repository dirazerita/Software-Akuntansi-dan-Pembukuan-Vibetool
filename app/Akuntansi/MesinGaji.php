<?php

namespace App\Akuntansi;

use App\Models\Absensi;
use App\Models\Akun;
use App\Models\Karyawan;
use App\Models\Kasbon;
use App\Models\KomponenGaji;
use App\Models\Penggajian;
use App\Models\SlipGaji;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Hitung gaji, PPh 21 (TER dan masa pajak terakhir), BPJS, lembur, kasbon, dan jurnalnya. */
final class MesinGaji
{
    public static function buat(int $tahun, int $bulan, string $jenis = 'gaji', ?string $tanggal = null): Penggajian
    {
        return DB::transaction(function () use ($tahun, $bulan, $jenis, $tanggal) {
            Konteks::kunci();
            $akhir = Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();
            if ($jenis === 'gaji' && Penggajian::where(compact('tahun', 'bulan', 'jenis'))->where('status', '!=', 'batal')->exists()) {
                throw new GalatAkuntansi('Gaji bulan ini sudah dibuat.');
            }
            $p = Penggajian::create(['nomor' => Nomor::berikut('gaji', $akhir), 'tahun' => $tahun, 'bulan' => $bulan, 'jenis' => $jenis, 'tanggal' => $tanggal ?? $akhir]);
            self::isi($p);

            return $p;
        });
    }

    public static function isi(Penggajian $p): void
    {
        if ($p->status !== 'draf') {
            throw new GalatAkuntansi('Penggajian ini sudah diposting.');
        }
        $awal = Carbon::create($p->tahun, $p->bulan, 1);
        $akhir = $awal->copy()->endOfMonth();
        $p->slip()->delete();
        $komponenSemua = KomponenGaji::where('aktif', true)->get();
        foreach (Karyawan::with('komponen')->where('aktif', true)->where('masuk', '<=', $akhir->toDateString())->where(fn ($q) => $q->whereNull('keluar')->orWhere('keluar', '>=', $awal->toDateString()))->orderBy('nama')->get() as $k) {
            $p->slip()->create(self::hitung($p, $k, $komponenSemua, $awal, $akhir) + ['karyawan_id' => $k->id]);
        }
        $s = $p->slip()->get();
        if ($s->isEmpty()) {
            throw new GalatAkuntansi('Belum ada karyawan aktif untuk bulan ini.');
        }
        $p->update(['total_bruto' => $s->sum('pendapatan'), 'total_bersih' => $s->sum('bersih'), 'total_pajak' => $s->sum('pph21')]);
    }

    private static function hitung(Penggajian $p, Karyawan $k, $komponen, Carbon $awal, Carbon $akhir): array
    {
        $u = Konteks::perusahaan();
        $tgl = $akhir->toDateString();
        $hariKerja = max(1, (int) $u->setelan('gaji.hari_kerja', 22));
        $absen = Absensi::where('karyawan_id', $k->id)->whereBetween('tanggal', [$awal->toDateString(), $tgl])->get();
        $hadir = $absen->whereIn('status', ['hadir', 'dinas'])->count();
        $masuk = [];
        $keluar = [];
        $kenaPajak = 0;
        $tambah = function (string $nama, int $n, bool $pajak, ?int $akun = null, string $jenis = 'tunjangan') use (&$masuk, &$kenaPajak) {
            if ($n) {
                $masuk[] = ['nama' => $nama, 'jumlah' => $n, 'jenis' => $jenis, 'akun_id' => $akun];
                $kenaPajak += $pajak ? $n : 0;
            }
        };
        $harian = $k->status_kerja === 'harian';
        $tunjanganTetap = 0;

        if ($p->jenis === 'thr') {
            $bulanKerja = min(12, (int) floor($k->masuk->diffInMonths($p->tanggal)));
            $dasar = $k->gaji_pokok + self::tunjanganTetap($k, $komponen);
            $tambah('Tunjangan hari raya', $bulanKerja >= 1 && ! $harian ? Uang::kaliBagi($dasar, $bulanKerja, 12) : 0, true, null, 'thr');
        } else {
            if ($harian) {
                $tambah("Upah {$hadir} hari", $k->gaji_pokok * $hadir, true, null, 'pokok');
            } else {
                $hari = $awal->daysInMonth;
                $dari = $k->masuk->gt($awal) ? $k->masuk->day : 1;
                $sampai = $k->keluar && $k->keluar->lt($akhir) ? $k->keluar->day : $hari;
                $tambah('Gaji pokok', Uang::kaliBagi($k->gaji_pokok, $sampai - $dari + 1, $hari), true, null, 'pokok');
            }
            $punya = $k->komponen->keyBy('komponen_gaji_id');
            foreach ($komponen as $c) {
                $n = $punya[$c->id]->jumlah ?? ($c->semua_karyawan ? $c->jumlah : 0);
                if (! $n) {
                    continue;
                }
                $n = $c->dasar === 'hadir' ? $n * $hadir : $n;
                if ($c->jenis === 'potongan') {
                    $keluar[] = ['nama' => $c->nama, 'jumlah' => $n, 'jenis' => 'lain', 'akun_id' => $c->akun_id];
                } else {
                    $tambah($c->nama, $n, $c->kena_pajak, $c->akun_id);
                    $tunjanganTetap += $c->dasar === 'tetap' ? $n : 0;
                }
            }
            $lembur = 0;
            $perJam = Uang::kaliBagi($harian ? $k->gaji_pokok * $hariKerja : $k->gaji_pokok + $tunjanganTetap, 1, 173);
            foreach ($absen as $a) {
                // Jam pertama 1,5 kali, berikutnya 2 kali upah sejam (PP 35/2021 Pasal 31, hari kerja biasa).
                $lembur += Uang::kaliBagi($perJam, min(60, $a->lembur_menit) * 3, 120) + Uang::kaliBagi($perJam, max(0, $a->lembur_menit - 60) * 2, 60);
            }
            $tambah('Lembur', $lembur, true, null, 'lembur');
            $alpa = $absen->where('status', 'alpa')->count();
            if ($alpa && ! $harian && $u->setelan('gaji.potong_alpa', true)) {
                $n = Uang::kaliBagi($k->gaji_pokok, $alpa, $hariKerja);
                $keluar[] = ['nama' => "Tidak hadir {$alpa} hari", 'jumlah' => $n, 'jenis' => 'absen', 'akun_id' => null];
                $kenaPajak -= $n;
            }
        }

        // Iuran BPJS hanya di gaji bulanan.
        $b = ['kes' => 0, 'jkk' => 0, 'jkm' => 0, 'jht' => 0, 'jp' => 0, 'kes_k' => 0, 'jht_k' => 0, 'jp_k' => 0];
        if ($p->jenis === 'gaji') {
            $upah = $k->upah_bpjs ?: ($harian ? $k->gaji_pokok * $hariKerja : $k->gaji_pokok + $tunjanganTetap);
            $t = Tarif::data('bpjs.ketenagakerjaan');
            $ps = fn (int $n, float $x) => Uang::persen($n, (int) round($x * 10000));
            if ($k->bpjs_kesehatan) {
                $d = min($upah, Tarif::batasUpahKesehatan($tgl));
                $b['kes'] = $ps($d, Tarif::data('bpjs.kesehatan.pemberi_kerja'));
                $b['kes_k'] = $ps($d, Tarif::data('bpjs.kesehatan.pekerja'));
            }
            if ($k->bpjs_ketenagakerjaan) {
                $b['jkk'] = $ps($upah, $t['jkk'][$k->risiko_jkk] ?? $t['jkk']['sangat_rendah']);
                $b['jkm'] = $ps($upah, $t['jkm']['pemberi_kerja']);
                $b['jht'] = $ps($upah, $t['jht']['pemberi_kerja']);
                $b['jht_k'] = $ps($upah, $t['jht']['pekerja']);
                if ($k->jaminan_pensiun) {
                    $d = min($upah, Tarif::batasUpahJp($tgl));
                    $b['jp'] = $ps($d, $t['jp']['pemberi_kerja']);
                    $b['jp_k'] = $ps($d, $t['jp']['pekerja']);
                }
            }
        }
        $bpjsUsaha = $b['kes'] + $b['jkk'] + $b['jkm'] + $b['jht'] + $b['jp'];
        $bpjsKaryawan = $b['kes_k'] + $b['jht_k'] + $b['jp_k'];
        $bruto = $kenaPajak + $b['kes'] + $b['jkk'] + $b['jkm'];

        $pajak = self::pph21($p, $k, $bruto, $b['jht_k'] + $b['jp_k'], $akhir);
        if ($k->metode_pajak === 'gross_up') {
            // Tunjangan pajak dicari sampai sama dengan pajaknya.
            for ($i = 0, $tunj = $pajak; $i < 60 && $tunj > 0; $i++) {
                $baru = self::pph21($p, $k, $bruto + $tunj, $b['jht_k'] + $b['jp_k'], $akhir);
                if (abs($baru - $tunj) <= 100) {
                    $tunj = $baru;
                    break;
                }
                $tunj = $baru;
            }
            if (($tunj ?? 0) > 0) {
                $pajak = $tunj;
                $masuk[] = ['nama' => 'Tunjangan pajak', 'jumlah' => $pajak, 'jenis' => 'tunjangan', 'akun_id' => null];
                $bruto += $pajak;
            }
        }

        $kasbon = 0;
        if ($p->jenis === 'gaji') {
            foreach (Kasbon::where('karyawan_id', $k->id)->where('status', 'berjalan')->where('tanggal', '<=', $tgl)->get() as $c) {
                $kasbon += min($c->cicilan, $c->jumlah - $c->terbayar);
            }
        }
        $pendapatan = array_sum(array_column($masuk, 'jumlah'));
        $potongLain = array_sum(array_column($keluar, 'jumlah'));
        $pajakDipotong = $k->metode_pajak === 'net' ? 0 : $pajak;
        $tersedia = max(0, $pendapatan - $potongLain - $bpjsKaryawan - $pajakDipotong);
        $kasbon = min($kasbon, $tersedia);

        return [
            'rincian' => ['masuk' => $masuk, 'potongan' => $keluar, 'bpjs' => $b, 'hadir' => $hadir, 'ptkp' => $k->ptkp, 'metode' => $k->metode_pajak, 'jabatan' => $k->jabatan],
            'bruto_pajak' => $bruto, 'pendapatan' => $pendapatan, 'pph21' => $pajak, 'bpjs_perusahaan' => $bpjsUsaha, 'bpjs_karyawan' => $bpjsKaryawan,
            'iuran_pensiun' => $b['jht_k'] + $b['jp_k'], 'kasbon' => $kasbon, 'potongan' => $potongLain, 'bersih' => $pendapatan - $potongLain - $bpjsKaryawan - $pajakDipotong - $kasbon,
        ];
    }

    private static function tunjanganTetap(Karyawan $k, $komponen): int
    {
        $punya = $k->komponen->keyBy('komponen_gaji_id');

        return $komponen->where('jenis', 'tunjangan')->where('dasar', 'tetap')->sum(fn ($c) => $punya[$c->id]->jumlah ?? ($c->semua_karyawan ? $c->jumlah : 0));
    }

    /** PPh 21 untuk penggajian ini, setelah dikurangi yang sudah dipotong di bulan atau tahun yang sama. */
    public static function pph21(Penggajian $p, Karyawan $k, int $bruto, int $iuran, Carbon $akhir): int
    {
        $lain = SlipGaji::where('karyawan_id', $k->id)->whereHas('penggajian', fn ($q) => $q->where('tahun', $p->tahun)->where('status', 'posting')->whereKeyNot($p->id))->with('penggajian')->get();
        $bulanIni = $lain->filter(fn ($s) => $s->penggajian->bulan === $p->bulan);
        if ($k->status_kerja === 'bukan_pegawai') {
            return Tarif::pasal17(intdiv(intdiv($bruto, 2), 100000) * 100000);
        }
        $terakhir = $k->status_kerja === 'tetap' && ($p->bulan === 12 || ($k->keluar && $k->keluar->lte($akhir)));
        if (! $terakhir) {
            $total = $bruto + $bulanIni->sum('bruto_pajak');

            return self::rupiah(Uang::persen($total, Tarif::ter($k->ptkp, $total))) - $bulanIni->sum('pph21');
        }
        $setahun = $bruto + $lain->sum('bruto_pajak');
        $bulanKerja = $lain->map(fn ($s) => $s->penggajian->bulan)->push($p->bulan)->unique()->count();
        $b = Tarif::data('pph21.biaya_jabatan');
        $jabatan = min(Uang::persen($setahun, $b['persen'] * 10000), $b['maks_bulan'] * 100 * $bulanKerja);
        $pkp = $setahun - $jabatan - $iuran - $lain->sum('iuran_pensiun') - Tarif::ptkp($k->ptkp, $akhir->toDateString());
        $pkp = $pkp > 0 ? intdiv($pkp, 100000) * 100000 : 0;

        return self::rupiah(Tarif::pasal17($pkp)) - $lain->sum('pph21');
    }

    private static function rupiah(int $sen): int
    {
        return intdiv($sen, 100) * 100;
    }

    public static function posting(Penggajian $p): void
    {
        DB::transaction(function () use ($p) {
            Konteks::kunci($p);
            if ($p->status !== 'draf') {
                throw new GalatAkuntansi('Penggajian ini sudah diposting.');
            }
            $baris = [];
            $isi = function (int $akun, int $n, ?int $dept = null) use (&$baris) {
                $baris["{$akun}|{$dept}"] ??= ['akun_id' => $akun, 'debit' => 0, 'departemen_id' => $dept];
                $baris["{$akun}|{$dept}"]['debit'] += $n;
            };
            foreach ($p->slip()->with('karyawan')->get() as $s) {
                $dept = $s->karyawan->departemen_id;
                foreach ($s->rincian['masuk'] as $m) {
                    $isi($m['akun_id'] ?? Peta::id(in_array($m['jenis'], ['pokok', 'lembur'], true) ? 'beban_gaji' : 'beban_tunjangan'), $m['jumlah'], $dept);
                }
                foreach ($s->rincian['potongan'] as $m) {
                    $isi($m['akun_id'] ?? Peta::id($m['jenis'] === 'absen' ? 'beban_gaji' : 'pendapatan_lain'), -$m['jumlah'], $m['jenis'] === 'absen' ? $dept : null);
                }
                $isi(Peta::id('beban_bpjs'), $s->bpjs_perusahaan, $dept);
                if ($s->rincian['metode'] === 'net') {
                    $isi(Peta::id('beban_pph21'), $s->pph21, $dept);
                }
                $isi(Peta::id('utang_bpjs'), -$s->bpjs_perusahaan - $s->bpjs_karyawan);
                $isi(Peta::id('utang_pph21'), -$s->pph21);
                $isi(Peta::id('piutang_karyawan'), -$s->kasbon);
                $isi(Peta::id('utang_gaji'), -$s->bersih);
                $sisa = $s->kasbon;
                foreach (Kasbon::where('karyawan_id', $s->karyawan_id)->where('status', 'berjalan')->orderBy('tanggal')->get() as $c) {
                    $n = min($sisa, $c->cicilan, $c->jumlah - $c->terbayar);
                    if ($n > 0) {
                        $c->update(['terbayar' => $c->terbayar + $n, 'status' => $c->terbayar + $n >= $c->jumlah ? 'lunas' : 'berjalan']);
                        $sisa -= $n;
                    }
                }
            }
            MesinJurnal::tulis(['tanggal' => $p->tanggal, 'jenis' => 'gaji', 'keterangan' => ($p->jenis === 'thr' ? 'THR ' : 'Gaji ').Carbon::create($p->tahun, $p->bulan)->translatedFormat('F Y')], array_values($baris), $p);
            $p->update(['status' => 'posting']);
        });
    }

    public static function bayar(Penggajian $p, int $akunKas, string $tanggal): void
    {
        DB::transaction(function () use ($p, $akunKas, $tanggal) {
            Konteks::kunci($p);
            if ($p->status !== 'posting' || $p->dibayar_pada) {
                throw new GalatAkuntansi('Penggajian ini belum diposting atau sudah dibayar.');
            }
            MesinJurnal::tulis(['tanggal' => $tanggal, 'jenis' => 'kas', 'keterangan' => "Bayar gaji {$p->nomor}"], [
                ['akun_id' => Peta::id('utang_gaji'), 'debit' => $p->total_bersih], ['akun_id' => Akun::kas()->findOrFail($akunKas)->id, 'kredit' => $p->total_bersih],
            ], $p);
            $p->update(['dibayar_pada' => $tanggal]);
        });
    }

    public static function kasbon(array $d): Kasbon
    {
        return DB::transaction(function () use ($d) {
            Konteks::kunci();
            $k = Karyawan::findOrFail($d['karyawan_id']);
            if ($d['jumlah'] <= 0) {
                throw new GalatAkuntansi('Isi jumlah kasbon.');
            }
            $d['cicilan'] = ($d['cicilan'] ?? 0) ?: $d['jumlah'];
            $c = Kasbon::create($d);
            MesinJurnal::tulis(['tanggal' => $c->tanggal, 'jenis' => 'kas', 'keterangan' => "Kasbon {$k->nama}"], [
                ['akun_id' => Peta::id('piutang_karyawan'), 'debit' => $c->jumlah, 'kontak_id' => $k->kontak_id], ['akun_id' => Akun::kas()->findOrFail($d['akun_kas_id'])->id, 'kredit' => $c->jumlah],
            ], $c);

            return $c;
        });
    }

    public static function batal(Penggajian $p): void
    {
        DB::transaction(function () use ($p) {
            Konteks::kunci($p);
            if ($p->status === 'posting') {
                if (SlipGaji::where('penggajian_id', $p->id)->where('kasbon', '>', 0)->exists()) {
                    foreach ($p->slip as $s) {
                        $sisa = $s->kasbon;
                        foreach (Kasbon::where('karyawan_id', $s->karyawan_id)->where('terbayar', '>', 0)->orderByDesc('tanggal')->get() as $c) {
                            $n = min($sisa, $c->terbayar);
                            $c->update(['terbayar' => $c->terbayar - $n, 'status' => 'berjalan']);
                            $sisa -= $n;
                        }
                    }
                }
                MesinJurnal::batalkanSumber($p);
                $p->update(['status' => 'batal']);
            } elseif ($p->status === 'draf') {
                $p->delete();
            }
        });
    }
}
