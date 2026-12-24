<?php

namespace App\Akuntansi;

use App\Models\Akun;
use App\Models\Dokumen;
use App\Models\Giro;
use App\Models\Kontak;
use App\Models\Kurs;
use App\Models\Pajak;
use App\Models\Pembayaran;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Penerimaan dari pelanggan (terima) dan pembayaran ke pemasok (bayar).
 * Satu pembayaran bisa melunasi banyak faktur, memakai nota retur, memotong PPh, dan menyimpan uang muka.
 */
final class MesinPembayaran
{
    /**
     * alokasi: dokumen_id, jumlah (yang dilunasi), diskon, potong_id, potongan
     * akun_biaya_id: akun biaya selain biaya bank, misalnya komisi marketplace; di sini biaya_admin boleh minus bila uang yang cair lebih besar
     * uang_muka: kelebihan bayar yang disimpan sebagai uang muka kontak
     */
    public static function simpan(array $data): Pembayaran
    {
        return DB::transaction(function () use ($data) {
            Konteks::kunci();
            $p = Konteks::perusahaan();
            $terima = $data['arah'] === 'terima';
            $tanggal = Carbon::parse($data['tanggal'] ?? today())->toDateString();
            MesinJurnal::cekKunci($tanggal);
            $kontak = ($data['kontak_id'] ?? null) ? Kontak::findOrFail($data['kontak_id']) : null;
            $metode = $data['metode'] ?? 'transfer';
            $mataUang = $data['mata_uang'] ?? $p->mata_uang;
            $kurs = $mataUang === $p->mata_uang ? 10000 : (int) (($data['kurs'] ?? 0) ?: Kurs::pada($mataUang, $tanggal));
            $akunBiaya = ($data['akun_biaya_id'] ?? null) ? Akun::findOrFail($data['akun_biaya_id'])->id : null;
            $admin = $akunBiaya ? (int) ($data['biaya_admin'] ?? 0) : max(0, (int) ($data['biaya_admin'] ?? 0));
            $uangMuka = max(0, (int) ($data['uang_muka'] ?? 0));

            $tagihan = $terima ? ['faktur_jual'] : ['faktur_beli', 'biaya'];
            $nota = $terima ? 'retur_jual' : 'retur_beli';
            $neto = $diskon = $dasar = 0;
            $potongan = [];
            $alokasi = [];
            foreach ($data['alokasi'] ?? [] as $a) {
                $jumlah = (int) ($a['jumlah'] ?? 0);
                if ($jumlah === 0) {
                    continue;
                }
                $d = Dokumen::lockForUpdate()->findOrFail($a['dokumen_id']);
                $adalahNota = $d->jenis === $nota;
                if ((! $adalahNota && ! in_array($d->jenis, $tagihan, true)) || ! in_array($d->status, Dokumen::TERBUKA, true)) {
                    throw new GalatAkuntansi("{$d->nomor} tidak bisa dibayar di sini.");
                }
                if ($d->kontak_id !== $kontak?->id || $d->mata_uang !== $mataUang) {
                    throw new GalatAkuntansi("{$d->nomor} milik kontak atau mata uang lain.");
                }
                if ($jumlah < 0 || $jumlah > $d->sisa()) {
                    throw new GalatAkuntansi("Jumlah untuk {$d->nomor} melebihi sisanya, ".Uang::rp($d->sisa(), $mataUang).'.');
                }
                $dsk = $adalahNota ? 0 : max(0, (int) ($a['diskon'] ?? 0));
                $ptg = $adalahNota ? 0 : max(0, (int) ($a['potongan'] ?? 0));
                $w = $ptg ? Pajak::where('pemotongan', true)->findOrFail($a['potong_id'] ?? 0) : null;
                if ($dsk + $ptg > $jumlah) {
                    throw new GalatAkuntansi("Potongan untuk {$d->nomor} melebihi jumlah yang dibayar.");
                }
                $nilaiDasar = $jumlah === $d->sisa() ? $d->total_dasar - $d->terbayar_dasar : Uang::kaliBagi($d->total_dasar, $jumlah, $d->total);
                $tanda = $adalahNota ? -1 : 1;
                $neto += $tanda * $jumlah;
                $dasar += $tanda * $nilaiDasar;
                $diskon += $dsk;
                if ($w) {
                    $akun = ($terima ? $w->akun_jual_id : $w->akun_beli_id) ?? throw new GalatAkuntansi("Akun untuk {$w->nama} belum diatur.");
                    $potongan[$akun] = ($potongan[$akun] ?? 0) + $ptg;
                }
                $alokasi[] = [$d, ['dokumen_id' => $d->id, 'jumlah' => $jumlah, 'diskon' => $dsk, 'potong_id' => $w?->id, 'potongan' => $ptg, 'nilai_dasar' => $nilaiDasar]];
            }
            if (! $alokasi && ! $uangMuka) {
                throw new GalatAkuntansi('Isi jumlah yang dibayar.');
            }
            if ($uangMuka && ! $kontak) {
                throw new GalatAkuntansi('Pilih kontak untuk menyimpan uang muka.');
            }
            $kas = $neto - $diskon - array_sum($potongan) + $uangMuka + ($terima ? -$admin : $admin);

            $akunKas = null;
            if ($metode === 'nota') {
                if ($kas !== 0) {
                    throw new GalatAkuntansi('Nota retur dan faktur yang dipotong harus sama besar.');
                }
            } elseif ($metode === 'uang_muka') {
                if ($mataUang !== $p->mata_uang || $uangMuka || $admin) {
                    throw new GalatAkuntansi('Potong uang muka hanya untuk faktur dalam '.$p->mata_uang.', tanpa biaya admin.');
                }
                $saldo = self::saldoUangMuka($kontak->id, $data['arah']);
                if ($kas <= 0 || $kas > $saldo) {
                    throw new GalatAkuntansi('Uang muka yang tersedia '.Uang::rp($saldo).'.');
                }
                $akunKas = Peta::akun($terima ? 'uang_muka_jual' : 'uang_muka_beli');
            } elseif ($metode === 'giro') {
                if ($kas <= 0) {
                    throw new GalatAkuntansi('Nilai giro harus lebih dari nol.');
                }
                $akunKas = Peta::akun($terima ? 'piutang_giro' : 'utang_giro');
            } else {
                $akunKas = Akun::kas()->findOrFail($data['akun_kas_id'] ?? 0);
            }

            $b = Pembayaran::create([
                'arah' => $data['arah'], 'nomor' => ($data['nomor'] ?? null) ?: Nomor::berikut($data['arah'], $tanggal), 'tanggal' => $tanggal, 'kontak_id' => $kontak?->id,
                'akun_kas_id' => $akunKas?->id, 'metode' => $metode, 'mata_uang' => $mataUang, 'kurs' => $kurs, 'jumlah' => $kas, 'biaya_admin' => $admin, 'uang_muka' => $uangMuka,
                'departemen_id' => $data['departemen_id'] ?? null, 'proyek_id' => $data['proyek_id'] ?? null, 'cabang_id' => $data['cabang_id'] ?? Konteks::anggota()?->cabang_id,
                'referensi' => $data['referensi'] ?? null, 'catatan' => $data['catatan'] ?? null, 'dibuat_oleh' => auth()->id(),
            ]);
            foreach ($alokasi as [$d, $a]) {
                $b->alokasi()->create($a);
                self::ubahTerbayar($d, $a['jumlah'], $a['nilai_dasar']);
            }

            // tanda: terima = kas di debit, bayar = kas di kredit
            $f = $terima ? 1 : -1;
            $r = fn (int $n) => Uang::keDasar($n, $kurs);
            $dim = ['kontak_id' => $kontak?->id, 'departemen_id' => $b->departemen_id, 'proyek_id' => $b->proyek_id, 'cabang_id' => $b->cabang_id];
            $asing = $mataUang !== $p->mata_uang;
            $baris = [];
            $isi = function (int $akun, int $debit, ?int $nilaiAsing = null) use (&$baris, $dim, $asing, $mataUang) {
                $baris[] = ['akun_id' => $akun, 'debit' => $debit, 'kredit' => 0] + $dim + ($asing && $nilaiAsing !== null ? ['mata_uang' => $mataUang, 'nilai_asing' => $nilaiAsing] : []);
            };
            if ($akunKas && $kas) {
                $isi($akunKas->id, $f * $r($kas), $f * $kas);
            }
            if ($diskon) {
                $isi(Peta::id($terima ? 'diskon_jual' : 'diskon_beli'), $f * $r($diskon));
            }
            foreach ($potongan as $akun => $n) {
                $isi($akun, $f * $r($n));
            }
            if ($admin) {
                $isi($akunBiaya ?? Peta::id('biaya_bank'), $r($admin));
            }
            if ($uangMuka) {
                $isi(Peta::id($terima ? 'uang_muka_jual' : 'uang_muka_beli'), -$f * $r($uangMuka), -$f * $uangMuka);
            }
            if ($dasar || $neto) {
                $isi(Peta::id($terima ? 'piutang' : 'utang'), -$f * $dasar, -$f * $neto);
            }
            $selisih = array_sum(array_column($baris, 'debit'));
            if ($selisih) {
                $isi(Peta::id('selisih_kurs'), -$selisih);
            }
            MesinJurnal::tulis([
                'tanggal' => $tanggal, 'jenis' => 'kas',
                'keterangan' => ($terima ? 'Penerimaan ' : 'Pembayaran ').$b->nomor.($kontak ? ', '.$kontak->nama : '').($b->catatan ? '. '.$b->catatan : ''),
            ], $baris, $b);

            if ($metode === 'giro') {
                Giro::create([
                    'pembayaran_id' => $b->id, 'arah' => $data['arah'], 'nomor' => $data['giro_nomor'] ?? $b->referensi ?? $b->nomor, 'bank' => $data['giro_bank'] ?? null,
                    'jatuh_tempo' => $data['giro_jatuh_tempo'] ?? $tanggal, 'jumlah' => $r($kas), 'akun_kas_id' => ($data['akun_kas_id'] ?? null) ?: null,
                ]);
            }
            Peristiwa::kirim('pembayaran.'.$data['arah'], $b);

            return $b->load('alokasi');
        });
    }

    private static function ubahTerbayar(Dokumen $d, int $jumlah, int $dasar): void
    {
        $d->terbayar += $jumlah;
        $d->terbayar_dasar += $dasar;
        $d->status = $d->terbayar >= $d->total ? 'lunas' : ($d->terbayar > 0 ? 'sebagian' : 'terbuka');
        $d->save();
    }

    public static function batal(Pembayaran $b, bool $dariGiro = false): void
    {
        DB::transaction(function () use ($b, $dariGiro) {
            Konteks::kunci($b);
            if ($b->status === 'batal') {
                return;
            }
            if ($b->metode === 'giro' && ! $dariGiro && $b->giro?->status === 'cair') {
                throw new GalatAkuntansi('Giro ini sudah cair. Batalkan pencairannya dulu.');
            }
            if ($b->uang_muka && self::saldoUangMuka($b->kontak_id, $b->arah) < $b->uang_muka) {
                throw new GalatAkuntansi('Uang muka dari pembayaran ini sudah terpakai.');
            }
            MesinJurnal::batalkanSumber($b);
            foreach ($b->alokasi()->get() as $a) {
                self::ubahTerbayar(Dokumen::findOrFail($a->dokumen_id), -$a->jumlah, -$a->nilai_dasar);
            }
            $b->update(['status' => 'batal']);
            if (! $dariGiro) {
                $b->giro?->update(['status' => 'batal']);
            }
        });
    }

    public static function saldoUangMuka(int $kontakId, string $arah): int
    {
        $q = fn () => Pembayaran::where('kontak_id', $kontakId)->where('arah', $arah)->where('status', 'posting');

        return (int) $q()->where('mata_uang', Konteks::perusahaan()->mata_uang)->sum('uang_muka') - (int) $q()->where('metode', 'uang_muka')->sum('jumlah');
    }

    public static function cairkanGiro(Giro $g, int $akunKasId, string $tanggal): void
    {
        DB::transaction(function () use ($g, $akunKasId, $tanggal) {
            Konteks::kunci($g);
            if ($g->status !== 'dipegang') {
                throw new GalatAkuntansi('Giro ini sudah diproses.');
            }
            $akun = Akun::kas()->findOrFail($akunKasId);
            $terima = $g->arah === 'terima';
            $n = $g->jumlah;
            MesinJurnal::tulis(['tanggal' => $tanggal, 'jenis' => 'kas', 'keterangan' => "Giro {$g->nomor} cair"], [
                ['akun_id' => $terima ? $akun->id : Peta::id('utang_giro'), 'debit' => $n, 'kontak_id' => $g->pembayaran->kontak_id],
                ['akun_id' => $terima ? Peta::id('piutang_giro') : $akun->id, 'kredit' => $n, 'kontak_id' => $g->pembayaran->kontak_id],
            ], $g);
            $g->update(['status' => 'cair', 'tanggal_status' => $tanggal, 'akun_kas_id' => $akun->id]);
        });
    }

    public static function tolakGiro(Giro $g, string $tanggal): void
    {
        DB::transaction(function () use ($g, $tanggal) {
            Konteks::kunci($g);
            if ($g->status !== 'dipegang') {
                throw new GalatAkuntansi('Giro ini sudah diproses.');
            }
            self::batal($g->pembayaran, true);
            $g->update(['status' => 'tolak', 'tanggal_status' => $tanggal]);
        });
    }

    public static function batalCair(Giro $g): void
    {
        DB::transaction(function () use ($g) {
            Konteks::kunci($g);
            if ($g->status === 'cair') {
                MesinJurnal::batalkanSumber($g);
                $g->update(['status' => 'dipegang', 'tanggal_status' => null]);
            }
        });
    }
}
