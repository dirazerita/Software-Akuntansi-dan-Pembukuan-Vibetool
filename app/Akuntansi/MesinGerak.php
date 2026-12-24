<?php

namespace App\Akuntansi;

use App\Models\Akun;
use App\Models\GerakStok;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StokMutasi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Penyesuaian, stok opname, pindah gudang, produksi, bongkar rakitan, dan ubah nilai stok. */
final class MesinGerak
{
    /** baris: produk_id, qty (opname: jumlah fisik), nilai?, batch?, kedaluwarsa?, seri? */
    public static function simpan(array $data): GerakStok
    {
        return DB::transaction(function () use ($data) {
            Konteks::kunci();
            $jenis = $data['jenis'];
            $tanggal = Carbon::parse($data['tanggal'] ?? today())->toDateString();
            MesinJurnal::cekKunci($tanggal);
            $gudang = Gudang::findOrFail($data['gudang_id'] ?? Gudang::utama()->id);
            $tujuan = $jenis === 'pindah' ? Gudang::findOrFail($data['gudang_tujuan_id'] ?? 0) : null;
            if ($tujuan && $tujuan->id === $gudang->id) {
                throw new GalatAkuntansi('Gudang asal dan tujuan harus berbeda.');
            }
            $hasil = in_array($jenis, ['produksi', 'bongkar'], true) ? Produk::findOrFail($data['produk_id'] ?? 0) : null;
            $g = GerakStok::create([
                'jenis' => $jenis, 'nomor' => ($data['nomor'] ?? null) ?: Nomor::berikut($jenis, $tanggal), 'tanggal' => $tanggal, 'gudang_id' => $gudang->id, 'gudang_tujuan_id' => $tujuan?->id,
                'akun_id' => ($data['akun_id'] ?? null) ? Akun::findOrFail($data['akun_id'])->id : ($data['jenis'] === 'saldo_awal' ? Peta::id('saldo_awal') : null), 'produk_id' => $hasil?->id,
                'qty_hasil' => (int) ($data['qty_hasil'] ?? 0), 'biaya_tambahan' => (int) ($data['biaya_tambahan'] ?? 0), 'keterangan' => $data['keterangan'] ?? null, 'dibuat_oleh' => auth()->id(),
            ]);
            $ada = false;
            foreach ($data['baris'] ?? [] as $b) {
                if (! ($b['produk_id'] ?? null)) {
                    continue;
                }
                $p = Produk::findOrFail($b['produk_id']);
                if (! $p->berstok()) {
                    throw new GalatAkuntansi("{$p->nama} bukan barang berstok.");
                }
                $buku = MesinStok::perGudang($p->id, $tanggal)[$gudang->id] ?? 0;
                $g->baris()->create([
                    'produk_id' => $p->id, 'qty_buku' => $buku, 'qty' => (int) ($b['qty'] ?? 0), 'nilai' => isset($b['nilai']) && $b['nilai'] !== '' ? (int) $b['nilai'] : null,
                    'batch' => ($b['batch'] ?? null) ?: null, 'kedaluwarsa' => ($b['kedaluwarsa'] ?? null) ?: null, 'seri' => ($b['seri'] ?? null) ?: null,
                ]);
                $ada = true;
            }
            if (! $ada) {
                throw new GalatAkuntansi('Isi paling sedikit satu barang.');
            }
            $g->load('baris.produk');
            match ($jenis) {
                'penyesuaian', 'opname', 'saldo_awal' => self::sesuaikan($g),
                'pindah' => self::pindah($g),
                'produksi' => self::produksi($g, $hasil),
                'bongkar' => self::bongkar($g, $hasil),
                'nilai' => self::ubahNilai($g),
                default => throw new GalatAkuntansi('Jenis gerak stok tidak dikenal.'),
            };
            MesinStok::jurnal($g);
            $g->update(['nilai' => abs((int) StokMutasi::where('sumber_type', 'GerakStok')->where('sumber_id', $g->id)->sum('nilai'))]);

            return $g;
        });
    }

    private static function lain($b): array
    {
        return ['baris_id' => $b->id, 'batch' => $b->batch, 'kedaluwarsa' => $b->kedaluwarsa?->toDateString(), 'seri' => $b->seri];
    }

    private static function sesuaikan(GerakStok $g): void
    {
        $t = $g->tanggal->toDateString();
        foreach ($g->baris as $b) {
            $beda = $g->jenis === 'opname' ? $b->qty - $b->qty_buku : $b->qty;
            if ($beda > 0) {
                $p = $b->produk->fresh();
                $nilai = $b->nilai ?? Uang::kaliQty($p->hppRata() ?: $p->harga_beli, $beda);
                MesinStok::masuk($p, $g->gudang_id, $t, $beda, $nilai, $g->jenis, $g, self::lain($b));
            } elseif ($beda < 0) {
                MesinStok::keluar($b->produk, $g->gudang_id, $t, -$beda, $g->jenis, $g, self::lain($b));
            }
        }
    }

    private static function pindah(GerakStok $g): void
    {
        $t = $g->tanggal->toDateString();
        foreach ($g->baris as $b) {
            if ($b->qty <= 0) {
                throw new GalatAkuntansi('Jumlah pindah harus lebih dari nol.');
            }
            foreach (MesinStok::keluar($b->produk, $g->gudang_id, $t, $b->qty, 'pindah', $g, self::lain($b)) as $m) {
                MesinStok::masukIkut($b->produk, $g->gudang_tujuan_id, $t, -$m->qty, -$m->nilai, 'pindah', $g,
                    ['rujuk_id' => $m->id, 'baris_id' => $b->id, 'batch' => $m->batch, 'kedaluwarsa' => $m->kedaluwarsa?->toDateString(), 'seri' => $m->seri]);
            }
        }
    }

    private static function produksi(GerakStok $g, Produk $hasil): void
    {
        $t = $g->tanggal->toDateString();
        if ($g->qty_hasil <= 0) {
            throw new GalatAkuntansi('Isi jumlah hasil produksi.');
        }
        $nilai = $g->biaya_tambahan;
        foreach ($g->baris as $b) {
            if ($b->produk_id === $hasil->id) {
                throw new GalatAkuntansi('Bahan tidak boleh sama dengan hasil produksi.');
            }
            foreach (MesinStok::keluar($b->produk, $g->gudang_id, $t, $b->qty, 'produksi_bahan', $g, self::lain($b)) as $m) {
                $nilai -= $m->nilai;
            }
        }
        MesinStok::masukIkut($hasil, $g->gudang_id, $t, $g->qty_hasil, $nilai, 'produksi_hasil', $g, ['batch' => $hasil->lacak === 'batch' ? $g->nomor : null]);
    }

    /** Kebalikan produksi: satu barang jadi dipecah, nilainya dibagi menurut nilai baris. */
    private static function bongkar(GerakStok $g, Produk $asal): void
    {
        $t = $g->tanggal->toDateString();
        $nilai = 0;
        foreach (MesinStok::keluar($asal, $g->gudang_id, $t, $g->qty_hasil, 'bongkar', $g) as $m) {
            $nilai -= $m->nilai;
        }
        $bobot = $g->baris->mapWithKeys(fn ($b) => [$b->id => $b->nilai ?? Uang::kaliQty($b->produk->hppRata() ?: $b->produk->harga_beli ?: 1, $b->qty)])->all();
        $bagi = Uang::alokasi($nilai, $bobot);
        foreach ($g->baris as $b) {
            MesinStok::masuk($b->produk, $g->gudang_id, $t, $b->qty, $bagi[$b->id], 'bongkar', $g, self::lain($b));
        }
    }

    /** Tambah atau kurangi nilai stok tanpa mengubah jumlah: revaluasi dan biaya impor. */
    private static function ubahNilai(GerakStok $g): void
    {
        foreach ($g->baris as $b) {
            if ($b->nilai) {
                MesinStok::masuk($b->produk, $g->gudang_id, $g->tanggal->toDateString(), 0, $b->nilai, 'nilai', $g, ['baris_id' => $b->id]);
            }
        }
    }

    public static function batal(GerakStok $g): void
    {
        DB::transaction(function () use ($g) {
            Konteks::kunci($g);
            if ($g->status === 'batal') {
                return;
            }
            MesinJurnal::cekKunci($g->tanggal);
            MesinJurnal::batalkanSumber($g);
            MesinStok::hapusSumber($g);
            $g->update(['status' => 'batal']);
        });
    }
}
