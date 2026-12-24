<?php

namespace App\Akuntansi;

use App\Models\Akun;
use App\Models\Amortisasi;
use App\Models\Dokumen;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\Kurs;
use App\Models\Perusahaan;
use App\Models\Pinjaman;
use App\Models\PinjamanAngsuran;
use App\Models\TransferKas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Transfer antar kas, pinjaman, amortisasi, selisih kurs belum terealisasi, dan tutup tahun. */
final class MesinKas
{
    public static function transfer(array $d): TransferKas
    {
        return DB::transaction(function () use ($d) {
            Konteks::kunci();
            $dari = Akun::kas()->findOrFail($d['dari_akun_id']);
            $ke = Akun::kas()->findOrFail($d['ke_akun_id']);
            if ($dari->id === $ke->id) {
                throw new GalatAkuntansi('Akun asal dan tujuan harus berbeda.');
            }
            if (($d['jumlah'] ?? 0) <= 0) {
                throw new GalatAkuntansi('Isi jumlah yang dipindah.');
            }
            $tanggal = Carbon::parse($d['tanggal'])->toDateString();
            $dasar = Konteks::perusahaan()->mata_uang;
            $kurs = fn (Akun $a) => ($a->mata_uang ?? $dasar) === $dasar ? 10000 : Kurs::pada($a->mata_uang, $tanggal);
            $kd = $kurs($dari);
            $kk = $kurs($ke);
            $terima = (int) (($d['jumlah_diterima'] ?? 0) ?: ($kd === $kk ? $d['jumlah'] : Uang::kaliBagi(Uang::keDasar($d['jumlah'], $kd), 10000, $kk)));
            $admin = max(0, (int) ($d['biaya_admin'] ?? 0));
            $t = TransferKas::create([
                'nomor' => Nomor::berikut('transfer', $tanggal), 'tanggal' => $tanggal, 'dari_akun_id' => $dari->id, 'ke_akun_id' => $ke->id, 'jumlah' => $d['jumlah'],
                'jumlah_diterima' => $terima, 'biaya_admin' => $admin, 'kurs' => $kd, 'keterangan' => $d['keterangan'] ?? null, 'dibuat_oleh' => auth()->id(),
            ]);
            $keluar = Uang::keDasar($d['jumlah'] + $admin, $kd);
            $masuk = Uang::keDasar($terima, $kk);
            $biaya = Uang::keDasar($admin, $kd);
            $asing = fn (Akun $a, int $n) => ($a->mata_uang ?? $dasar) === $dasar ? [] : ['mata_uang' => $a->mata_uang, 'nilai_asing' => $n];
            MesinJurnal::tulis(['tanggal' => $tanggal, 'jenis' => 'kas', 'keterangan' => "Transfer {$t->nomor}".($t->keterangan ? ', '.$t->keterangan : '')], [
                ['akun_id' => $ke->id, 'debit' => $masuk] + $asing($ke, $terima),
                ['akun_id' => Peta::id('biaya_bank'), 'debit' => $biaya],
                ['akun_id' => $dari->id, 'kredit' => $keluar] + $asing($dari, -$d['jumlah'] - $admin),
                ['akun_id' => Peta::id('selisih_kurs'), 'debit' => $keluar - $masuk - $biaya],
            ], $t);

            return $t;
        });
    }

    public static function hapusTransfer(TransferKas $t): void
    {
        DB::transaction(function () use ($t) {
            Konteks::kunci();
            MesinJurnal::hapusSumber($t);
            $t->delete();
        });
    }

    /** Jadwal angsuran. bunga: persen setahun x 10.000 */
    public static function jadwalPinjaman(int $pokok, int $bunga, int $tenor, string $metode, string $mulai): array
    {
        $r = $bunga / 1000000 / 12;
        $sisa = $pokok;
        $angsuran = $metode === 'anuitas' && $r > 0 ? (int) round($pokok * $r / (1 - (1 + $r) ** -$tenor)) : 0;
        $hasil = [];
        for ($i = 1; $i <= $tenor; $i++) {
            $b = $metode === 'flat' ? Uang::kaliBagi($pokok, $bunga, 12 * 1000000) : Uang::kaliBagi($sisa, $bunga, 12 * 1000000);
            $p = $i === $tenor ? $sisa : ($metode === 'anuitas' && $r > 0 ? min($sisa, $angsuran - $b) : intdiv($pokok, $tenor));
            $hasil[] = ['ke' => $i, 'jatuh_tempo' => Carbon::parse($mulai)->addMonthsNoOverflow($i)->toDateString(), 'pokok' => $p, 'bunga' => $b];
            $sisa -= $p;
        }

        return $hasil;
    }

    public static function pinjaman(array $d, bool $catatPencairan = true): Pinjaman
    {
        return DB::transaction(function () use ($d, $catatPencairan) {
            Konteks::kunci();
            if ($d['pokok'] <= 0 || $d['tenor'] < 1) {
                throw new GalatAkuntansi('Isi pokok dan lama pinjaman.');
            }
            $p = Pinjaman::create($d);
            foreach (self::jadwalPinjaman($p->pokok, $p->bunga_tahun, $p->tenor, $p->metode, $p->tanggal->toDateString()) as $a) {
                $p->angsuran()->create($a);
            }
            if ($catatPencairan) {
                $utang = $p->arah === 'utang';
                MesinJurnal::tulis(['tanggal' => $p->tanggal, 'jenis' => 'pinjaman', 'keterangan' => "Pencairan {$p->nama}"], [
                    ['akun_id' => $utang ? $p->akun_kas_id : $p->akun_pokok_id, 'debit' => $p->pokok, 'kontak_id' => $p->kontak_id],
                    ['akun_id' => $utang ? $p->akun_pokok_id : $p->akun_kas_id, 'kredit' => $p->pokok, 'kontak_id' => $p->kontak_id],
                ], $p);
            }

            return $p;
        });
    }

    public static function bayarAngsuran(PinjamanAngsuran $a, string $tanggal): void
    {
        DB::transaction(function () use ($a, $tanggal) {
            Konteks::kunci($a);
            if ($a->dibayar_pada) {
                throw new GalatAkuntansi('Angsuran ini sudah dibayar.');
            }
            $p = $a->pinjaman;
            $s = $p->arah === 'utang' ? 1 : -1;
            MesinJurnal::tulis(['tanggal' => $tanggal, 'jenis' => 'pinjaman', 'keterangan' => "Angsuran ke-{$a->ke} {$p->nama}"], [
                ['akun_id' => $p->akun_pokok_id, 'debit' => $s * $a->pokok, 'kontak_id' => $p->kontak_id],
                ['akun_id' => $p->akun_bunga_id, 'debit' => $s * $a->bunga, 'kontak_id' => $p->kontak_id],
                ['akun_id' => $p->akun_kas_id, 'debit' => -$s * ($a->pokok + $a->bunga), 'kontak_id' => $p->kontak_id],
            ], $a);
            $a->update(['dibayar_pada' => $tanggal]);
            if (! $p->angsuran()->whereNull('dibayar_pada')->exists()) {
                $p->update(['status' => 'lunas']);
            }
        });
    }

    /** Akui biaya dibayar di muka atau pendapatan diterima di muka sampai bulan tertentu. */
    public static function amortisasi(string $periode, ?Amortisasi $hanya = null): int
    {
        return DB::transaction(function () use ($periode, $hanya) {
            Konteks::kunci();
            $n = 0;
            foreach ($hanya ? [$hanya] : Amortisasi::where('status', 'berjalan')->get() as $a) {
                while ($a->sudah < $a->bulan) {
                    $bulan = $a->mulai->copy()->startOfMonth()->addMonths($a->sudah);
                    if ($bulan->format('Y-m') > $periode) {
                        break;
                    }
                    $nilai = Uang::kaliBagi($a->jumlah, $a->sudah + 1, $a->bulan) - $a->diakui;
                    $beban = $a->jenis === 'beban';
                    MesinJurnal::tulis(['tanggal' => $bulan->endOfMonth(), 'jenis' => 'amortisasi', 'keterangan' => "{$a->nama} (".($a->sudah + 1)."/{$a->bulan})"], [
                        ['akun_id' => $beban ? $a->akun_tujuan_id : $a->akun_asal_id, 'debit' => $nilai],
                        ['akun_id' => $beban ? $a->akun_asal_id : $a->akun_tujuan_id, 'kredit' => $nilai],
                    ], $a);
                    $a->update(['diakui' => $a->diakui + $nilai, 'sudah' => $a->sudah + 1, 'status' => $a->sudah + 1 >= $a->bulan ? 'selesai' : 'berjalan']);
                    $n++;
                }
            }

            return $n;
        });
    }

    /** Nilai ulang kas, piutang, dan utang valas pada akhir periode, lalu dibalik di hari berikutnya. */
    public static function revaluasiKurs(string $tanggal): ?Jurnal
    {
        return DB::transaction(function () use ($tanggal) {
            Konteks::kunci();
            $p = Konteks::perusahaan();
            $baris = [];
            $total = 0;
            $isi = function (int $akun, int $beda) use (&$baris, &$total) {
                if ($beda) {
                    $baris[] = ['akun_id' => $akun, 'debit' => $beda, 'keterangan' => 'Selisih kurs belum terealisasi'];
                    $total += $beda;
                }
            };
            foreach (Akun::kas()->whereNotNull('mata_uang')->where('mata_uang', '!=', $p->mata_uang)->get() as $a) {
                $q = JurnalBaris::where('akun_id', $a->id)->where('posting', true)->where('tanggal', '<=', $tanggal);
                $isi($a->id, Uang::keDasar((int) (clone $q)->sum('nilai_asing'), Kurs::pada($a->mata_uang, $tanggal)) - (int) (clone $q)->sum(DB::raw('debit - kredit')));
            }
            foreach (['faktur_jual' => ['piutang', 1], 'retur_jual' => ['piutang', -1], 'faktur_beli' => ['utang', -1], 'biaya' => ['utang', -1], 'retur_beli' => ['utang', 1]] as $jenis => [$peran, $tanda]) {
                foreach (Dokumen::where('jenis', $jenis)->whereIn('status', Dokumen::TERBUKA)->where('mata_uang', '!=', $p->mata_uang)->where('tanggal', '<=', $tanggal)->get() as $d) {
                    $isi(Peta::id($peran), $tanda * (Uang::keDasar($d->sisa(), Kurs::pada($d->mata_uang, $tanggal)) - ($d->total_dasar - $d->terbayar_dasar)));
                }
            }
            if (! $baris) {
                return null;
            }
            $baris[] = ['akun_id' => Peta::id('selisih_kurs'), 'kredit' => $total];
            $j = MesinJurnal::tulis(['tanggal' => $tanggal, 'jenis' => 'kurs', 'keterangan' => 'Penyesuaian kurs akhir periode'], $baris);

            if ($j) {
                self::balik($j, Carbon::parse($tanggal)->addDay()->toDateString());
            }

            return $j;
        });
    }

    public static function balik(Jurnal $j, string $tanggal): Jurnal
    {
        $baris = $j->baris()->get()->map(fn ($b) => ['debit' => $b->kredit, 'kredit' => $b->debit, 'nilai_asing' => $b->nilai_asing === null ? null : -$b->nilai_asing]
            + $b->only(['akun_id', 'mata_uang', 'kontak_id', 'departemen_id', 'proyek_id', 'cabang_id', 'keterangan']))->all();

        return MesinJurnal::tulis(['tanggal' => $tanggal, 'jenis' => 'pembalik', 'keterangan' => "Pembalik {$j->nomor}", 'balik_dari_id' => $j->id], $baris);
    }

    /** Pindahkan laba rugi setahun ke laba ditahan. */
    public static function tutupTahun(Perusahaan $p, string $akhirTahun): Jurnal
    {
        return DB::transaction(function () use ($p, $akhirTahun) {
            Konteks::kunci();
            $akhir = Carbon::parse($akhirTahun);
            $awal = $p->awalTahunBuku($akhir);
            if ($akhir->toDateString() !== $awal->copy()->addYear()->subDay()->toDateString()) {
                throw new GalatAkuntansi('Tanggal harus akhir tahun buku, yaitu '.$awal->copy()->addYear()->subDay()->translatedFormat('j F Y').'.');
            }
            if (Jurnal::where('jenis', 'penutup')->where('status', 'posting')->where('tanggal', $akhir->toDateString())->exists()) {
                throw new GalatAkuntansi('Tahun buku ini sudah ditutup.');
            }
            $baris = [];
            $total = 0;
            $saldo = JurnalBaris::where('posting', true)->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])
                ->whereIn('akun_id', Akun::whereIn('tipe', Akun::tipeKelompok('laba_rugi'))->pluck('id'))
                ->groupBy('akun_id')->selectRaw('akun_id, SUM(debit - kredit) s')->pluck('s', 'akun_id');
            foreach ($saldo as $akun => $s) {
                $baris[] = ['akun_id' => $akun, 'kredit' => (int) $s];
                $total += (int) $s;
            }
            $baris[] = ['akun_id' => Peta::id('laba_ditahan'), 'debit' => $total];
            $j = MesinJurnal::tulis(['tanggal' => $akhir, 'jenis' => 'penutup', 'keterangan' => 'Jurnal penutup tahun buku '.$akhir->year], $baris)
                ?? throw new GalatAkuntansi('Tidak ada laba rugi untuk ditutup.');
            $p->update(['kunci_sampai' => $akhir->toDateString()]);

            return $j;
        });
    }
}
