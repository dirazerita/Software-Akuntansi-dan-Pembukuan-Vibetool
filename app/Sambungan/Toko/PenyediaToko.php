<?php

namespace App\Sambungan\Toko;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Uang;
use App\Sambungan\Penyedia;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

abstract class PenyediaToko extends Penyedia
{
    /** Kanal di MesinToko tempat pesanannya dicatat. */
    public const KANAL = '';

    /** Benar bila pengguna harus masuk ke marketplace dan memberi izin dulu. */
    public const MASUK = false;

    /** Pesanan yang berubah sejak waktu itu, dalam bentuk yang diterima MesinToko::masukkan. */
    abstract public function pesanan(Carbon $sejak): array;

    /** Uang yang sudah dilepas untuk pesanan-pesanan ini. @param string[] $nomor @return array<int,array{nomor:string,cair:int,cair_pada:?string}> */
    public function cair(array $nomor): array
    {
        return [];
    }

    /** Halaman marketplace tempat pengguna memberi izin. */
    public function alamatMasuk(string $kembali, string $tanda): string
    {
        throw new GalatAkuntansi('Layanan ini tidak memakai halaman izin.');
    }

    /** Tukar kode dari halaman izin dengan token. */
    public function terimaMasuk(array $q): void {}

    public function sudahMasuk(): bool
    {
        return ! static::MASUK || ($this->s->isi['akses'] ?? '') !== '';
    }

    protected static function uang(mixed $v): int
    {
        try {
            return Uang::urai(is_numeric($v) ? (float) $v : (string) $v);
        } catch (InvalidArgumentException) {
            throw new GalatAkuntansi(static::LABEL.' mengirim angka yang tidak terbaca.');
        }
    }

    /** Simpan token beserta batas waktunya. */
    protected function simpanToken(string $akses, string $segar, int $habis, array $lain = []): void
    {
        $this->s->simpanIsi(['akses' => $akses, 'segar' => $segar, 'habis' => $habis] + $lain);
    }

    protected function akses(): string
    {
        $i = $this->s->isi ?? [];
        if (! ($i['akses'] ?? '')) {
            throw new GalatAkuntansi('Hubungkan akun toko dulu lewat tombol Masuk ke '.static::LABEL.'.');
        }
        if (($i['habis'] ?? 0) - 300 < now()->timestamp) {
            $this->perbaruiToken();
            $i = $this->s->isi;
        }

        return $i['akses'];
    }

    protected function perbaruiToken(): void {}
}
