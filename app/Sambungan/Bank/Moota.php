<?php

namespace App\Sambungan\Bank;

use App\Akuntansi\GalatAkuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Moota API v2: app.moota.co. */
class Moota extends PenyediaBank
{
    public const LABEL = 'Moota';

    public const KET = 'BCA, Mandiri, BNI, BRI, BSI, dan lainnya lewat layanan pengecek mutasi.';

    public const SYARAT = 'Daftar di moota.co, isi saldo poin, tambahkan rekening di sana, lalu buat token di menu Apps & API. Moota masuk ke internet banking memakai sandi yang Anda berikan kepada mereka. Baca aturan bank Anda soal itu, dan pakai pengguna internet banking yang hanya bisa melihat bila bank menyediakannya.';

    private const DASAR = 'https://app.moota.co/api/v2';

    public static function isian(): array
    {
        return [['token', 'Token API', 'rahasia'], ['rekening', 'Rekening di Moota', 'daftar'], ['rahasia_kabar', 'Secret webhook', 'rahasia', 'Isi bila Anda memasang webhook di Moota, supaya mutasi baru langsung diambil.', true]];
    }

    private function api(string $jalur, array $q = []): array
    {
        return (array) $this->panggil(fn () => $this->http()->withToken($this->isi('token'))->get(self::DASAR.$jalur, $q))->json();
    }

    public function pilihan(): array
    {
        return collect($this->api('/bank', ['per_page' => 100])['data'] ?? [])->mapWithKeys(fn ($b) => [(string) $b['bank_id'] => trim(($b['label'] ?? $b['bank_type'] ?? 'Rekening').' '.($b['account_number'] ?? '').' '.($b['atas_nama'] ?? ''))])->all();
    }

    public function uji(): string
    {
        $r = $this->pilihan();

        return $r ? 'Tersambung. '.count($r).' rekening ditemukan di Moota.' : 'Token diterima, tetapi belum ada rekening di akun Moota itu.';
    }

    public function mutasi(Carbon $dari, Carbon $sampai): array
    {
        $h = [];
        $hal = 1;
        do {
            $r = $this->api('/mutation', ['bank' => $this->isi('rekening'), 'start_date' => $dari->toDateString(), 'end_date' => $sampai->toDateString(), 'page' => $hal, 'per_page' => 100]);
            if (! is_array($r['data'] ?? null)) {
                throw new GalatAkuntansi('Jawaban Moota tidak seperti yang diharapkan.');
            }
            foreach ($r['data'] as $x) {
                if (isset($x['bank_id']) && (string) $x['bank_id'] !== (string) $this->isi('rekening')) {
                    continue;
                }
                $h[] = $this->baris($x['mutation_id'] ?? $x['token'] ?? null, $x['date'] ?? $x['created_at'] ?? null, $x['description'] ?? '', $x['amount'] ?? 0, strtoupper($x['type'] ?? '') === 'DB', $x['balance'] ?? null);
            }
            $akhir = (int) ($r['last_page'] ?? $r['meta']['last_page'] ?? 1);
        } while ($hal++ < min($akhir, 50));

        return $h;
    }

    public function kabarSah(Request $r): bool
    {
        $k = (string) $this->isi('rahasia_kabar');

        return $k !== '' && hash_equals(hash_hmac('sha256', $r->getContent(), $k), strtolower((string) $r->header('Signature')));
    }
}
