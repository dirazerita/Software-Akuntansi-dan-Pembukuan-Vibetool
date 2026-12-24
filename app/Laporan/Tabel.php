<?php

namespace App\Laporan;

/** Hasil laporan dalam bentuk seragam: dipakai layar, Excel, PDF, dan API. */
final class Tabel
{
    /** @var array<int,array{0:string,1:string}> */
    public array $kolom = [];

    /** @var array<int,array{jenis:string,sel:array,url:?string,level:int}> */
    public array $baris = [];

    public array $catatan = [];

    public ?array $grafik = null;

    public function __construct(public string $judul, public string $sub = '') {}

    public function kolom(string $label, string $tipe = 'teks'): self
    {
        $this->kolom[] = [$label, $tipe];

        return $this;
    }

    public function baris(array $sel, ?string $url = null, int $level = 0, string $jenis = 'rinci'): self
    {
        $this->baris[] = ['jenis' => $jenis, 'sel' => $sel, 'url' => $url, 'level' => $level];

        return $this;
    }

    public function judul(string $teks, int $level = 0): self
    {
        return $this->baris([$teks], null, $level, 'judul');
    }

    public function sub(array $sel): self
    {
        return $this->baris($sel, null, 0, 'sub');
    }

    public function total(array $sel): self
    {
        return $this->baris($sel, null, 0, 'total');
    }

    public function catatan(string $teks): self
    {
        $this->catatan[] = $teks;

        return $this;
    }

    public function kosong(): bool
    {
        return $this->baris === [];
    }

    /** Nilai sel pada baris yang diawali teks tertentu; memudahkan uji. */
    public function nilai(string $awal, int $kolom = 1): mixed
    {
        foreach ($this->baris as $b) {
            if (trim((string) $b['sel'][0]) === $awal) {
                return $b['sel'][$kolom] ?? null;
            }
        }
        foreach ($this->baris as $b) {
            if (str_starts_with(trim((string) $b['sel'][0]), $awal)) {
                return $b['sel'][$kolom] ?? null;
            }
        }

        return null;
    }
}
