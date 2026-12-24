<?php

namespace App\Akuntansi;

use App\Models\Produk;
use App\Models\StokLapis;

/** Keadaan stok satu produk di memori: jumlah, nilai, dan lapisan per gudang. */
final class KeadaanStok
{
    public int $stok = 0;

    public int $nilai = 0;

    /** @var array<int,int> saldo per gudang */
    public array $gudang = [];

    /** @var array<int,array<int,array>> lapisan per gudang */
    public array $lapis = [];

    public function __construct(public Produk $produk, private string $metode, private bool $bolehMinus) {}

    public static function muat(Produk $p, string $metode, bool $minus): self
    {
        $k = new self($p, $metode, $minus);
        $k->stok = $p->stok;
        $k->nilai = $p->nilai_stok;
        foreach (\DB::table('stok_mutasi')->where('produk_id', $p->id)->groupBy('gudang_id')->selectRaw('gudang_id, SUM(qty) q')->get() as $g) {
            $k->gudang[$g->gudang_id] = (int) $g->q;
        }
        foreach (StokLapis::where('produk_id', $p->id)->where('qty_sisa', '>', 0)->orderBy('id')->get() as $l) {
            $k->lapis[$l->gudang_id][] = [
                'tanggal' => $l->tanggal->toDateString(), 'awal' => $l->qty_awal, 'sisa' => $l->qty_sisa, 'nilai' => $l->nilai_sisa,
                'batch' => $l->batch, 'kedaluwarsa' => $l->kedaluwarsa?->toDateString(), 'seri' => $l->seri,
            ];
        }

        return $k;
    }

    public function masuk(int $gudang, string $tanggal, int $qty, int $nilai, array $ciri = []): void
    {
        if ($qty === 0) {
            if ($this->stok <= 0) {
                throw new GalatAkuntansi("Stok {$this->produk->nama} sudah habis pada {$tanggal}, jadi nilainya tidak bisa diubah.");
            }
            $this->sebarNilai($nilai);
            $this->nilai += $nilai;

            return;
        }
        $this->stok += $qty;
        $this->nilai += $nilai;
        $this->gudang[$gudang] = ($this->gudang[$gudang] ?? 0) + $qty;
        $sisa = max(0, min($qty, $this->gudang[$gudang]));
        if ($sisa > 0) {
            $this->lapis[$gudang][] = [
                'tanggal' => $tanggal, 'awal' => $qty, 'sisa' => $sisa, 'nilai' => $sisa === $qty ? $nilai : Uang::kaliBagi($nilai, $sisa, $qty),
                'batch' => $ciri['batch'] ?? null, 'kedaluwarsa' => $ciri['kedaluwarsa'] ?? null, 'seri' => $ciri['seri'] ?? null,
            ];
        }
    }

    /** Keluarkan stok; mengembalikan harga pokoknya (positif). */
    public function keluar(int $gudang, string $tanggal, int $qty, array $ciri = []): int
    {
        $ada = $this->gudang[$gudang] ?? 0;
        $dilacak = $this->produk->lacak !== 'tidak';
        if ($ada < $qty && (! $this->bolehMinus || $this->metode === 'fifo' || $dilacak)) {
            throw new GalatAkuntansi("Stok {$this->produk->namaLengkap()} tidak cukup per {$tanggal}: tersedia ".Uang::tulisQty($ada).', diminta '.Uang::tulisQty($qty).'.');
        }
        $nilaiLapis = $this->ambilLapis($gudang, $qty, $ciri, $dilacak);

        if ($this->metode === 'fifo') {
            $nilai = $nilaiLapis;
        } elseif ($this->stok > 0) {
            $nilai = Uang::kaliBagi($this->nilai, $qty, $this->stok);
        } else {
            $nilai = $this->stok < 0 && $this->nilai < 0 ? Uang::kaliBagi($this->nilai, $qty, $this->stok) : Uang::kaliQty($this->produk->harga_beli, $qty);
        }
        $this->stok -= $qty;
        $this->nilai -= $nilai;
        $this->gudang[$gudang] = $ada - $qty;

        return $nilai;
    }

    private function ambilLapis(int $gudang, int $qty, array $ciri, bool $dilacak): int
    {
        $daftar = &$this->lapis[$gudang];
        $daftar ??= [];
        $urut = array_keys($daftar);
        if ($this->produk->lacak === 'batch') {
            usort($urut, fn ($a, $b) => [$daftar[$a]['kedaluwarsa'] ?? '9999', $daftar[$a]['tanggal'], $a] <=> [$daftar[$b]['kedaluwarsa'] ?? '9999', $daftar[$b]['tanggal'], $b]);
        }
        $butuh = $qty;
        $nilai = 0;
        foreach ($urut as $i) {
            if ($butuh <= 0) {
                break;
            }
            $l = &$daftar[$i];
            if (($ciri['batch'] ?? null) !== null && $l['batch'] !== $ciri['batch']) {
                unset($l);

                continue;
            }
            if (($ciri['seri'] ?? null) !== null && $l['seri'] !== $ciri['seri']) {
                unset($l);

                continue;
            }
            $ambil = min($butuh, $l['sisa']);
            $n = $ambil === $l['sisa'] ? $l['nilai'] : Uang::kaliBagi($l['nilai'], $ambil, $l['sisa']);
            $l['sisa'] -= $ambil;
            $l['nilai'] -= $n;
            $nilai += $n;
            $butuh -= $ambil;
            $habis = $l['sisa'] === 0;
            unset($l);
            if ($habis) {
                unset($daftar[$i]);
            }
        }
        if ($butuh > 0 && $dilacak) {
            $apa = ($ciri['seri'] ?? null) ? "nomor seri {$ciri['seri']}" : 'batch '.($ciri['batch'] ?? '');
            throw new GalatAkuntansi("Stok {$this->produk->nama} untuk {$apa} tidak cukup di gudang ini.");
        }

        return $nilai;
    }

    private function sebarNilai(int $nilai): void
    {
        $bobot = [];
        foreach ($this->lapis as $g => $daftar) {
            foreach ($daftar as $i => $l) {
                $bobot["{$g}:{$i}"] = $l['sisa'];
            }
        }
        foreach (Uang::alokasi($nilai, $bobot) as $k => $n) {
            [$g, $i] = explode(':', $k);
            $this->lapis[(int) $g][(int) $i]['nilai'] += $n;
        }
    }

    /** Pilih batch otomatis, yang paling dekat kedaluwarsa lebih dulu. */
    public function pilihBatch(int $gudang, int $qty): array
    {
        $daftar = array_values(array_filter($this->lapis[$gudang] ?? [], fn ($l) => $l['sisa'] > 0));
        usort($daftar, fn ($a, $b) => [$a['kedaluwarsa'] ?? '9999', $a['tanggal']] <=> [$b['kedaluwarsa'] ?? '9999', $b['tanggal']]);
        $hasil = [];
        foreach ($daftar as $l) {
            if ($qty <= 0) {
                break;
            }
            $a = min($qty, $l['sisa']);
            $kunci = $l['batch'] ?? '';
            $hasil[$kunci] = ['batch' => $l['batch'], 'kedaluwarsa' => $l['kedaluwarsa'], 'qty' => ($hasil[$kunci]['qty'] ?? 0) + $a];
            $qty -= $a;
        }
        if ($qty > 0) {
            throw new GalatAkuntansi("Stok {$this->produk->nama} tidak cukup di gudang ini.");
        }

        return array_values($hasil);
    }

    public function simpan(): void
    {
        StokLapis::where('produk_id', $this->produk->id)->delete();
        $isi = [];
        foreach ($this->lapis as $g => $daftar) {
            foreach ($daftar as $l) {
                if ($l['sisa'] > 0) {
                    $isi[] = [
                        'perusahaan_id' => $this->produk->perusahaan_id, 'produk_id' => $this->produk->id, 'gudang_id' => $g, 'tanggal' => $l['tanggal'],
                        'qty_awal' => $l['awal'], 'qty_sisa' => $l['sisa'], 'nilai_sisa' => $l['nilai'], 'batch' => $l['batch'], 'kedaluwarsa' => $l['kedaluwarsa'], 'seri' => $l['seri'],
                    ];
                }
            }
        }
        foreach (array_chunk($isi, 200) as $x) {
            StokLapis::insert($x);
        }
        $this->produk->forceFill(['stok' => $this->stok, 'nilai_stok' => $this->nilai])->save();
    }
}
