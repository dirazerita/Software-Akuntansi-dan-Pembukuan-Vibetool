<?php

namespace App\Sambungan;

use App\Akuntansi\GalatAkuntansi;
use App\Models\Sambungan;
use App\Support\AlamatAman;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Induk semua layanan luar. Tiap turunan tahu isian yang dibutuhkan dan cara memanggil layanannya. */
abstract class Penyedia
{
    public const LABEL = '';

    public const KET = '';

    /** Apa yang harus disiapkan pengguna, dan di mana. */
    public const SYARAT = '';

    /** Benar bila hanya untuk mencoba alur; tidak pernah menghubungi pihak luar. */
    public const SIMULASI = false;

    public function __construct(protected Sambungan $s) {}

    /** @return array<int,array{0:string,1:string,2:string|array,3?:string}> kunci, label, tipe (teks, rahasia, centang, daftar, kunci, atau pilihan), petunjuk */
    abstract public static function isian(): array;

    /** Cek kunci tanpa mengubah apa pun. Mengembalikan kalimat hasil. */
    abstract public function uji(): string;

    /** Pilihan untuk isian bertipe daftar, misalnya rekening. @return array<string,string> */
    public function pilihan(): array
    {
        return [];
    }

    /** Pemberitahuan dari layanan: benar bila tanda tangannya sah dan data perlu diambil. */
    public function kabarSah(Request $r): bool
    {
        return false;
    }

    protected function isi(string $k, mixed $awal = ''): mixed
    {
        $v = $this->s->isi[$k] ?? null;

        return $v === null || $v === '' ? $awal : $v;
    }

    protected function http(int $detik = 25): PendingRequest
    {
        // Alamat tujuan tidak boleh dialihkan ke tempat lain.
        return Http::timeout($detik)->connectTimeout(10)->acceptJson()->withOptions(['allow_redirects' => false])->withMiddleware(AlamatAman::kunci(...));
    }

    /** Jalankan panggilan; kesalahan jaringan dan jawaban gagal jadi pesan yang bisa dibaca, tanpa isi rahasia. */
    protected function panggil(callable $f): Response
    {
        try {
            $r = $f();
        } catch (ConnectionException) {
            throw new GalatAkuntansi(static::LABEL.' tidak bisa dihubungi. Periksa internet, lalu coba lagi.');
        }
        if (in_array($r->status(), [401, 403], true)) {
            throw new GalatAkuntansi(static::LABEL.' menolak kunci atau izinnya. Periksa isian sambungan.');
        }
        if ($r->status() === 429) {
            throw new GalatAkuntansi(static::LABEL.' membatasi jumlah permintaan. Coba lagi beberapa menit lagi.');
        }
        if (! $r->successful()) {
            throw new GalatAkuntansi(static::LABEL." menjawab dengan kesalahan (HTTP {$r->status()})".($this->pesanLayanan($r) ? ': '.$this->pesanLayanan($r) : '.'));
        }

        return $r;
    }

    protected function pesanLayanan(Response $r): string
    {
        $p = $r->json('message') ?? $r->json('responseMessage') ?? $r->json('error.message') ?? $r->json('error');

        return is_string($p) ? mb_substr(trim(strip_tags($p)), 0, 200) : '';
    }

    /** Alamat yang diketik pengguna harus https dan bukan jaringan dalam. */
    protected function alamat(string $k): string
    {
        $u = rtrim((string) $this->isi($k), '/');
        if ($u === '') {
            throw new GalatAkuntansi('Isi alamat server dulu.');
        }
        AlamatAman::cek($u);

        return $u;
    }
}
