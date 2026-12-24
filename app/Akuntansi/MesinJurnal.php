<?php

namespace App\Akuntansi;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Satu-satunya pintu untuk menulis ke buku besar. Jurnal yang tidak seimbang ditolak. */
final class MesinJurnal
{
    public static function cekKunci(string|Carbon $tanggal): void
    {
        $kunci = Konteks::perusahaan()->kunci_sampai;
        $t = Carbon::parse($tanggal);
        if ($kunci && $t->toDateString() <= $kunci->toDateString()) {
            throw new GalatAkuntansi('Periode sampai '.$kunci->translatedFormat('j F Y').' sudah ditutup. Buka kuncinya di Tutup buku, atau pakai tanggal setelahnya.');
        }
    }

    /**
     * @param  array  $kepala  tanggal, keterangan, jenis, nomor?, status?, balik_pada?
     * @param  array<int,array>  $baris  akun_id, debit, kredit, dan dimensi opsional
     */
    public static function tulis(array $kepala, array $baris, ?Model $sumber = null): ?Jurnal
    {
        $tanggal = Carbon::parse($kepala['tanggal'])->toDateString();
        self::cekKunci($tanggal);

        $rapi = [];
        foreach ($baris as $b) {
            $debit = (int) ($b['debit'] ?? 0);
            $kredit = (int) ($b['kredit'] ?? 0);
            if ($debit < 0) {
                [$kredit, $debit] = [$kredit - $debit, 0];
            }
            if ($kredit < 0) {
                [$debit, $kredit] = [$debit - $kredit, 0];
            }
            if ($debit && $kredit) {
                $n = $debit - $kredit;
                [$debit, $kredit] = [max($n, 0), max(-$n, 0)];
            }
            if ($debit || $kredit) {
                $rapi[] = ['debit' => $debit, 'kredit' => $kredit] + $b;
            }
        }
        if (! $rapi) {
            return null;
        }
        $totalDebit = array_sum(array_column($rapi, 'debit'));
        $totalKredit = array_sum(array_column($rapi, 'kredit'));
        if ($totalDebit !== $totalKredit) {
            throw new GalatAkuntansi('Jurnal belum seimbang: debit '.Uang::rp($totalDebit).', kredit '.Uang::rp($totalKredit).', selisih '.Uang::rp(abs($totalDebit - $totalKredit)).'.');
        }

        $idAkun = array_unique(array_column($rapi, 'akun_id'));
        $sah = Akun::whereIn('id', $idAkun)->withCount('anak')->get()->keyBy('id');
        foreach ($idAkun as $id) {
            $a = $sah->get($id) ?? throw new GalatAkuntansi('Ada akun yang tidak dikenal di jurnal.');
            if ($a->anak_count) {
                throw new GalatAkuntansi("Akun {$a->namaLengkap()} adalah akun induk. Pilih akun rinciannya.");
            }
        }

        return DB::transaction(function () use ($kepala, $rapi, $sumber, $tanggal, $totalDebit) {
            Konteks::kunci();
            $status = $kepala['status'] ?? 'posting';
            $j = Jurnal::create([
                'nomor' => $kepala['nomor'] ?? Nomor::berikut($sumber ? 'sistem' : 'jurnal', $tanggal),
                'tanggal' => $tanggal, 'jenis' => $kepala['jenis'] ?? 'umum', 'status' => $status,
                'keterangan' => $kepala['keterangan'] ?? null, 'balik_pada' => $kepala['balik_pada'] ?? null, 'balik_dari_id' => $kepala['balik_dari_id'] ?? null,
                'sumber_type' => $sumber ? class_basename($sumber) : null, 'sumber_id' => $sumber?->getKey(),
                'total' => $totalDebit, 'dibuat_oleh' => auth()->id(),
            ]);
            $kolom = [];
            foreach ($rapi as $b) {
                $kolom[] = [
                    'jurnal_id' => $j->id, 'perusahaan_id' => $j->perusahaan_id, 'tanggal' => $tanggal, 'posting' => $status === 'posting',
                    'akun_id' => $b['akun_id'], 'debit' => $b['debit'], 'kredit' => $b['kredit'],
                    'mata_uang' => $b['mata_uang'] ?? null, 'nilai_asing' => $b['nilai_asing'] ?? null,
                    'kontak_id' => $b['kontak_id'] ?? null, 'departemen_id' => $b['departemen_id'] ?? null, 'proyek_id' => $b['proyek_id'] ?? null,
                    'cabang_id' => $b['cabang_id'] ?? null, 'keterangan' => isset($b['keterangan']) ? mb_substr($b['keterangan'], 0, 500) : null,
                ];
            }
            foreach (array_chunk($kolom, 200) as $potong) {
                JurnalBaris::insert($potong);
            }

            return $j;
        });
    }

    public static function posting(Jurnal $j): void
    {
        self::cekKunci($j->tanggal);
        $j->update(['status' => 'posting']);
        $j->baris()->update(['posting' => true]);
    }

    /** Hapus jurnal milik sebuah sumber, dipakai saat dokumen diubah atau dihitung ulang. */
    public static function hapusSumber(Model $sumber, ?array $jenis = null): void
    {
        $q = Jurnal::where('sumber_type', class_basename($sumber))->where('sumber_id', $sumber->getKey())->where('status', '!=', 'batal');
        if ($jenis) {
            $q->whereIn('jenis', $jenis);
        }
        foreach ($q->get() as $j) {
            self::cekKunci($j->tanggal);
            self::cekRekonsiliasi($j);
            $j->delete();
        }
    }

    /** Batalkan tanpa menghapus jejaknya: baris tetap ada, tetapi tidak dihitung. */
    public static function batalkanSumber(Model $sumber): void
    {
        foreach (Jurnal::where('sumber_type', class_basename($sumber))->where('sumber_id', $sumber->getKey())->where('status', 'posting')->get() as $j) {
            self::batalkan($j);
        }
    }

    public static function batalkan(Jurnal $j): void
    {
        self::cekKunci($j->tanggal);
        self::cekRekonsiliasi($j);
        $j->update(['status' => 'batal']);
        $j->baris()->update(['posting' => false]);
    }

    private static function cekRekonsiliasi(Jurnal $j): void
    {
        if ($j->baris()->whereNotNull('rekonsiliasi_id')->exists()) {
            throw new GalatAkuntansi("Transaksi {$j->nomor} sudah masuk rekonsiliasi bank. Batalkan rekonsiliasinya dulu.");
        }
    }

    /** Saldo akun (debit - kredit) sampai tanggal. */
    public static function saldo(int $akunId, ?string $sampai = null): int
    {
        return (int) JurnalBaris::where('akun_id', $akunId)->where('posting', true)
            ->when($sampai, fn ($q) => $q->where('tanggal', '<=', $sampai))
            ->sum(DB::raw('debit - kredit'));
    }
}
