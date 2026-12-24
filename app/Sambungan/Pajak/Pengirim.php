<?php

namespace App\Sambungan\Pajak;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Models\Dokumen;
use App\Models\KirimanPajak;
use App\Models\Sambungan;
use App\Support\Coretax;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mengirim ke DJP lewat PJAP. Selalu atas perintah pengguna dengan passphrase-nya sendiri; tidak ada yang terkirim otomatis,
 * dan kiriman yang hasilnya belum jelas tidak pernah diulang sebelum statusnya dicek.
 */
final class Pengirim
{
    public static function sambungan(): ?Sambungan
    {
        return Sambungan::where('golongan', 'pajak')->where('aktif', true)->orderBy('id')->first();
    }

    /** Kiriman yang masih berlaku untuk satu barang. */
    public static function berlaku(string $jenis, string $kunci, bool $percobaan): ?KirimanPajak
    {
        return KirimanPajak::where('jenis', $jenis)->where('kunci', $kunci)->where('percobaan', $percobaan)->whereIn('status', KirimanPajak::BERLAKU)->latest('id')->get()->first(fn ($k) => ! $k->kedaluwarsa());
    }

    public static function kirim(string $jenis, string $kunci, array $data, string $sandiTtd, int $nilai, ?string $masa = null, ?Dokumen $d = null): KirimanPajak
    {
        $s = self::sambungan() ?? throw new GalatAkuntansi('Belum ada sambungan pajak yang aktif.');
        if ($d && $m = Coretax::masalah($d)) {
            throw new GalatAkuntansi("{$d->nomor}: {$m}.");
        }
        /** @var PenyediaPajak $p */
        $p = $s->penyedia();
        $isi = $p->susun($jenis, $data);
        // Baris dibuat dan disimpan dulu, supaya dua klik atau dua orang tidak mengirim barang yang sama dua kali.
        $k = DB::transaction(function () use ($s, $p, $jenis, $kunci, $isi, $nilai, $masa, $d) {
            Konteks::kunci();
            if ($ada = self::berlaku($jenis, $kunci, $p->percobaan())) {
                throw new GalatAkuntansi('Sudah pernah dikirim: '.lcfirst(KirimanPajak::STATUS[$ada->status]).($ada->nomor ? ", nomor {$ada->nomor}" : '').'.');
            }

            return KirimanPajak::create(['sambungan_id' => $s->id, 'user_id' => auth()->id(), 'jenis' => $jenis, 'kunci' => $kunci, 'dokumen_id' => $d?->id, 'masa' => $masa, 'percobaan' => $p->percobaan(), 'nilai' => $nilai, 'isi' => $isi]);
        });
        try {
            $h = $p->kirim($jenis, $isi, $sandiTtd);
        } catch (GalatAkuntansi $e) {
            $h = ['status' => 'ditolak', 'nomor' => null, 'acuan' => null, 'galat' => $e->getMessage(), 'hasil' => []];
        } catch (Throwable $e) {
            report($e);
            $h = ['status' => 'tanya', 'nomor' => null, 'acuan' => null, 'galat' => 'Terjadi kesalahan saat mengirim. Cek statusnya sebelum mengirim lagi.', 'hasil' => []];
        }

        return self::terapkan($k, $h);
    }

    public static function cek(KirimanPajak $k): KirimanPajak
    {
        if (! in_array($k->status, ['dikirim', 'tanya', 'menunggu'], true)) {
            return $k;
        }

        return self::terapkan($k, self::penyedia($k)->status($k->jenis, $k->isi, $k->nomor, $k->acuan));
    }

    public static function batalkan(KirimanPajak $k, string $sandiTtd): KirimanPajak
    {
        if ($k->status !== 'disetujui') {
            throw new GalatAkuntansi('Hanya kiriman yang sudah disetujui yang bisa dibatalkan.');
        }

        return self::terapkan($k, self::penyedia($k)->batalkan($k->jenis, $k->isi, $k->nomor, $k->acuan, $sandiTtd));
    }

    /** Pengguna sudah melihat sendiri hasilnya di Coretax. */
    public static function tandai(KirimanPajak $k, string $status, ?string $nomor): KirimanPajak
    {
        if (! in_array($k->status, ['dikirim', 'tanya', 'menunggu'], true)) {
            throw new GalatAkuntansi('Kiriman ini sudah selesai.');
        }

        return self::terapkan($k, ['status' => $status, 'nomor' => $nomor ?: $k->nomor, 'acuan' => $k->acuan, 'galat' => null, 'hasil' => ['ditandai' => auth()->id()]]);
    }

    private static function penyedia(KirimanPajak $k): PenyediaPajak
    {
        $s = $k->sambungan ?? throw new GalatAkuntansi('Sambungan yang dipakai mengirim sudah dihapus. Cek hasilnya di Coretax, lalu tandai di sini.');

        return $s->penyedia();
    }

    private static function terapkan(KirimanPajak $k, array $h): KirimanPajak
    {
        return DB::transaction(function () use ($k, $h) {
            $k->update(['status' => $h['status'], 'nomor' => $h['nomor'] ?? $k->nomor, 'acuan' => $h['acuan'] ?? $k->acuan, 'galat' => $h['galat'] ? mb_substr($h['galat'], 0, 500) : null, 'hasil' => ($h['hasil'] ?? []) + ($k->hasil ?? [])]);
            // Nomor dari percobaan atau simulasi tidak pernah ditulis ke fakturnya.
            if ($k->jenis === 'faktur' && ! $k->percobaan && $k->dokumen_id) {
                if ($k->status === 'disetujui' && $k->nomor) {
                    Dokumen::whereKey($k->dokumen_id)->first()?->update(['nomor_faktur_pajak' => mb_substr($k->nomor, 0, 30)]);
                } elseif ($k->status === 'batal') {
                    Dokumen::whereKey($k->dokumen_id)->where('nomor_faktur_pajak', $k->nomor)->first()?->update(['nomor_faktur_pajak' => null]);
                }
            }

            return $k;
        });
    }
}
