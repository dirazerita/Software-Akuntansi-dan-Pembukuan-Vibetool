<?php

namespace App\Akuntansi;

use App\Models\Akun;
use App\Models\AturanBank;
use App\Models\Dokumen;
use App\Models\JurnalBaris;
use App\Models\MutasiBank;
use App\Support\Lembar;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Impor mutasi rekening, usulan pencocokan, dan aturan pencatatan otomatis. */
final class MesinMutasi
{
    /** @return array{0:int,1:int,2:int} baru, ganda, dicatat otomatis */
    public static function impor(Akun $a, string $jalur, string $akhiran): array
    {
        $baris = self::urai(Lembar::baca($jalur, $akhiran));
        if (! $baris) {
            throw new GalatAkuntansi('Kolom tanggal dan jumlah tidak dikenali. Pastikan ada judul kolom seperti Tanggal, Keterangan, Debit, Kredit.');
        }

        return self::masukkan($a, $baris);
    }

    /**
     * Simpan mutasi dari berkas atau dari sambungan bank, tanpa menggandakan yang sudah ada.
     *
     * @param  array<int,array{id?:?string,tanggal:string,keterangan:string,jumlah:int,saldo:?int}>  $baris
     * @param  ?string  $sumber  null berarti berkas
     * @return array{0:int,1:int,2:int} baru, ganda, dicatat otomatis
     */
    public static function masukkan(Akun $a, array $baris, ?string $sumber = null, bool $cocokkan = false): array
    {
        return DB::transaction(function () use ($a, $baris, $sumber, $cocokkan) {
            Konteks::kunci();
            $baru = $ganda = $otomatis = 0;
            $urutan = [];
            foreach ($baris as $b) {
                $id = $b['id'] ?? null;
                unset($b['id']);
                // Saldo dari sambungan bisa berubah saat bank menyusun ulang, jadi hanya dipakai untuk membedakan baris di berkas.
                $k = $id !== null ? "id|{$sumber}|{$id}" : ($sumber ? "{$sumber}|" : '')."{$b['tanggal']}|{$b['keterangan']}|{$b['jumlah']}|".($sumber ? '' : ($b['saldo'] ?? ''));
                // Dua mutasi kembar di pengambilan yang sama tetap dihitung dua.
                $urutan[$k] = ($urutan[$k] ?? 0) + 1;
                if ($id !== null && $urutan[$k] > 1) {
                    continue;
                }
                $sidik = hash('sha256', $k.'|'.$urutan[$k]);
                if (MutasiBank::where('akun_id', $a->id)->where(fn ($q) => $q->where('sidik', $sidik)->orWhere('sidik_lain', $sidik))->exists()) {
                    $ganda++;

                    continue;
                }
                // Baris yang sama bisa datang dari berkas dan dari sambungan dengan keterangan berbeda.
                $kembar = MutasiBank::where('akun_id', $a->id)->where('tanggal', $b['tanggal'])->where('jumlah', $b['jumlah'])->whereNull('sidik_lain')
                    ->where(fn ($q) => $sumber === null ? $q->whereNotNull('sumber') : $q->whereNull('sumber')->orWhere('sumber', '!=', $sumber))->orderBy('id')->first();
                if ($kembar) {
                    $kembar->update(['sidik_lain' => $sidik]);
                    $ganda++;

                    continue;
                }
                $m = MutasiBank::create(['akun_id' => $a->id, 'sidik' => $sidik, 'sumber' => $sumber] + $b);
                $baru++;
                $otomatis += (int) self::langsung($m, $cocokkan);
            }

            return [$baru, $ganda, $otomatis];
        });
    }

    /** Langkah otomatis yang ditolak, misalnya karena bukunya sudah ditutup, membiarkan mutasinya menunggu dilihat pengguna. */
    private static function langsung(MutasiBank $m, bool $cocokkan): bool
    {
        try {
            return DB::transaction(function () use ($m, $cocokkan) {
                if ($cocokkan && self::cocokPasti($m)) {
                    return true;
                }
                $r = self::aturan($m);
                if (! $r?->otomatis) {
                    return false;
                }
                self::catat($m, $r->akun_id, $r->kontak_id, $r->id);

                return true;
            });
        } catch (GalatAkuntansi) {
            return false;
        }
    }

    /** Lunasi faktur hanya bila nomornya tertulis di keterangan dan jumlahnya persis sama dengan sisanya. */
    private static function cocokPasti(MutasiBank $m): bool
    {
        $teks = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($m->keterangan));
        $faktur = Dokumen::whereIn('jenis', $m->jumlah > 0 ? ['faktur_jual'] : ['faktur_beli', 'biaya'])->whereIn('status', Dokumen::TERBUKA)->where('mata_uang', Konteks::perusahaan()->mata_uang)->whereRaw('total - terbayar = ?', [abs($m->jumlah)])->limit(200)->get()
            ->filter(fn ($d) => strlen($n = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $d->nomor))) >= 5 && preg_match('/'.$n.'(?![0-9])/', $teks));
        if ($faktur->count() !== 1) {
            return false;
        }
        // Bila pembayarannya sudah dicatat di buku, mutasi ini milik catatan itu dan dipasangkan oleh pengguna.
        if (self::calon($m)['buku']->isNotEmpty()) {
            return false;
        }
        self::bayarFaktur($m, $faktur->first());

        return true;
    }

    /** Kenali kolom dari judulnya. Mendukung satu kolom jumlah dengan tanda DB/CR, atau kolom debit dan kredit terpisah. */
    public static function urai(array $lembar): array
    {
        $cari = ['tanggal' => ['tanggal', 'tgl', 'date', 'posting date', 'transaction date'], 'keterangan' => ['keterangan', 'uraian', 'deskripsi', 'description', 'remark', 'rincian', 'transaksi', 'berita'],
            'debit' => ['debit', 'debet', 'keluar', 'withdrawal', 'db'], 'kredit' => ['kredit', 'credit', 'masuk', 'deposit', 'cr'], 'jumlah' => ['jumlah', 'mutasi', 'nominal', 'amount', 'nilai'], 'saldo' => ['saldo', 'balance'], 'jenis' => ['jenis', 'd/k', 'db/cr', 'type', 'dk']];
        $kolom = $mulai = null;
        foreach (array_slice($lembar, 0, 40, true) as $i => $b) {
            $k = [];
            foreach ($b as $j => $v) {
                $v = mb_strtolower(trim((string) $v));
                foreach ($cari as $nama => $kata) {
                    if (! isset($k[$nama]) && $v !== '' && collect($kata)->contains(fn ($x) => $v === $x || str_starts_with($v, $x.' ') || str_ends_with($v, ' '.$x))) {
                        $k[$nama] = $j;
                        break;
                    }
                }
            }
            if (isset($k['tanggal']) && (isset($k['jumlah']) || isset($k['debit']) || isset($k['kredit']))) {
                [$kolom, $mulai] = [$k, $i];
                break;
            }
        }
        if (! $kolom) {
            return [];
        }
        $angka = function ($v) {
            try {
                return Uang::urai(is_string($v) ? trim(preg_replace('/\b(DB|CR|D|K)\b/i', '', $v)) : $v);
            } catch (InvalidArgumentException) {
                return 0;
            }
        };
        $hasil = [];
        foreach (array_slice($lembar, $mulai + 1) as $b) {
            $t = Lembar::tanggal($b[$kolom['tanggal']] ?? null);
            if (! $t) {
                continue;
            }
            if (isset($kolom['debit']) || isset($kolom['kredit'])) {
                $n = abs($angka($b[$kolom['kredit'] ?? -1] ?? 0)) - abs($angka($b[$kolom['debit'] ?? -1] ?? 0));
            } else {
                $teks = (string) ($b[$kolom['jumlah']] ?? '');
                $n = $angka($b[$kolom['jumlah']] ?? 0);
                $tanda = strtoupper(trim((string) ($b[$kolom['jenis'] ?? -1] ?? '')).' '.$teks.' '.($b[$kolom['jumlah'] + 1] ?? ''));
                if ($n > 0 && preg_match('/\b(DB|DEBIT|DEBET|D)\b/', $tanda)) {
                    $n = -$n;
                }
            }
            if ($n) {
                $hasil[] = ['tanggal' => $t, 'keterangan' => mb_substr(preg_replace('/\s+/', ' ', (string) ($b[$kolom['keterangan'] ?? -1] ?? 'Mutasi bank')), 0, 500), 'jumlah' => $n, 'saldo' => isset($kolom['saldo']) ? $angka($b[$kolom['saldo']] ?? 0) : null];
            }
        }

        return $hasil;
    }

    public static function aturan(MutasiBank $m): ?AturanBank
    {
        return AturanBank::where('aktif', true)->orderBy('urutan')->get()->first(fn ($a) => ($a->arah === 'keduanya' || ($a->arah === 'masuk') === ($m->jumlah > 0))
            && collect(explode('|', $a->mengandung))->contains(fn ($k) => trim($k) !== '' && mb_stripos($m->keterangan, trim($k)) !== false));
    }

    /** Usulan untuk satu mutasi: transaksi buku yang sama, faktur dengan sisa yang sama, atau aturan. */
    public static function calon(MutasiBank $m): array
    {
        $dari = $m->tanggal->copy()->subDays(5)->toDateString();
        $sampai = $m->tanggal->copy()->addDays(5)->toDateString();
        $terpakai = MutasiBank::whereNotNull('jurnal_baris_id')->select('jurnal_baris_id');
        $n = abs($m->jumlah);

        return [
            'buku' => JurnalBaris::with('jurnal')->where('akun_id', $m->akun_id)->where('posting', true)->whereNotIn('id', $terpakai)->where($m->jumlah > 0 ? 'debit' : 'kredit', $n)->whereBetween('tanggal', [$dari, $sampai])->limit(3)->get(),
            'faktur' => Dokumen::with('kontak')->whereIn('jenis', $m->jumlah > 0 ? ['faktur_jual'] : ['faktur_beli', 'biaya'])->whereIn('status', Dokumen::TERBUKA)->where('mata_uang', Konteks::perusahaan()->mata_uang)->whereRaw('total - terbayar = ?', [$n])->orderBy('jatuh_tempo')->limit(3)->get(),
            'aturan' => self::aturan($m),
        ];
    }

    public static function cocokkan(MutasiBank $m, JurnalBaris $b): void
    {
        if ($m->status !== 'baru' || $b->akun_id !== $m->akun_id || $b->debit - $b->kredit !== $m->jumlah) {
            throw new GalatAkuntansi('Transaksi buku itu tidak sama dengan mutasi ini.');
        }
        $m->update(['status' => 'cocok', 'jurnal_baris_id' => $b->id]);
    }

    public static function catat(MutasiBank $m, int $akunId, ?int $kontakId = null, ?int $aturanId = null): void
    {
        DB::transaction(function () use ($m, $akunId, $kontakId, $aturanId) {
            Konteks::kunci($m);
            if ($m->status !== 'baru') {
                throw new GalatAkuntansi('Mutasi ini sudah diproses.');
            }
            Akun::findOrFail($akunId);
            $j = MesinJurnal::tulis(['tanggal' => $m->tanggal, 'jenis' => 'kas', 'keterangan' => $m->keterangan], [
                ['akun_id' => $m->akun_id, 'debit' => $m->jumlah, 'kontak_id' => $kontakId], ['akun_id' => $akunId, 'kredit' => $m->jumlah, 'kontak_id' => $kontakId],
            ], $m);
            $m->update(['status' => 'cocok', 'jurnal_baris_id' => $j->baris()->where('akun_id', $m->akun_id)->value('id'), 'aturan_id' => $aturanId]);
        });
    }

    public static function bayarFaktur(MutasiBank $m, Dokumen $d): void
    {
        DB::transaction(function () use ($m, $d) {
            Konteks::kunci($m);
            if ($m->status !== 'baru') {
                throw new GalatAkuntansi('Mutasi ini sudah diproses.');
            }
            $b = MesinPembayaran::simpan(['arah' => $m->jumlah > 0 ? 'terima' : 'bayar', 'tanggal' => $m->tanggal->toDateString(), 'kontak_id' => $d->kontak_id, 'akun_kas_id' => $m->akun_id, 'referensi' => mb_substr($m->keterangan, 0, 100), 'alokasi' => [['dokumen_id' => $d->id, 'jumlah' => abs($m->jumlah)]]]);
            $m->update(['status' => 'cocok', 'jurnal_baris_id' => JurnalBaris::whereHas('jurnal', fn ($q) => $q->where('sumber_type', 'Pembayaran')->where('sumber_id', $b->id))->where('akun_id', $m->akun_id)->value('id')]);
        });
    }

    public static function lepas(MutasiBank $m): void
    {
        DB::transaction(function () use ($m) {
            Konteks::kunci($m);
            MesinJurnal::hapusSumber($m);
            $m->update(['status' => 'baru', 'jurnal_baris_id' => null, 'aturan_id' => null]);
        });
    }
}
