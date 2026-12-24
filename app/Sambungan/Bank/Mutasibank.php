<?php

namespace App\Sambungan\Bank;

use App\Akuntansi\GalatAkuntansi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Mutasibank API v1: mutasibank.co.id. */
class Mutasibank extends PenyediaBank
{
    public const LABEL = 'Mutasibank';

    public const KET = 'Layanan pengecek mutasi lain untuk bank besar di Indonesia.';

    public const SYARAT = 'Daftar di mutasibank.co.id, tambahkan rekening, lalu salin kunci API dari akun Anda. Layanan ini juga masuk ke internet banking memakai sandi yang Anda berikan kepada mereka. Baca aturan bank Anda soal itu.';

    private const DASAR = 'https://mutasibank.co.id/api/v1';

    public static function isian(): array
    {
        return [['token', 'Kunci API', 'rahasia'], ['rekening', 'Rekening di Mutasibank', 'daftar'], ['rahasia_kabar', 'Secret webhook', 'rahasia', 'Isi bila Anda memasang webhook, supaya mutasi baru langsung diambil.', true]];
    }

    private function api(string $jalur, array $q = []): array
    {
        $r = (array) $this->panggil(fn () => $this->http()->withToken($this->isi('token'))->get(self::DASAR.$jalur, $q))->json();
        if (($r['error'] ?? false) === true) {
            throw new GalatAkuntansi('Mutasibank: '.mb_substr(strip_tags((string) ($r['message'] ?? 'permintaan ditolak')), 0, 200));
        }

        return is_array($r['data'] ?? null) ? $r['data'] : throw new GalatAkuntansi('Jawaban Mutasibank tidak seperti yang diharapkan.');
    }

    public function pilihan(): array
    {
        return collect($this->api('/accounts'))->mapWithKeys(fn ($b) => [(string) $b['id'] => trim(($b['bank'] ?? $b['module'] ?? 'Rekening').' '.($b['account_no'] ?? $b['account_number'] ?? '').' '.($b['account_name'] ?? ''))])->all();
    }

    public function uji(): string
    {
        return 'Tersambung. '.count($this->pilihan()).' rekening ditemukan di Mutasibank.';
    }

    public function mutasi(Carbon $dari, Carbon $sampai): array
    {
        return array_map(fn ($x) => $this->baris((string) ($x['unique_id'] ?? $x['id'] ?? ''), $x['transaction_date'] ?? null, $x['description'] ?? '', $x['amount'] ?? 0, strtoupper($x['type'] ?? '') === 'DB', $x['balance'] ?? null),
            $this->api('/account/'.rawurlencode((string) $this->isi('rekening')).'/statements', ['start_date' => $dari->toDateString(), 'end_date' => $sampai->toDateString()]));
    }

    public function kabarSah(Request $r): bool
    {
        $k = (string) $this->isi('rahasia_kabar');
        $t = (int) $r->header('X-Mutasibank-Timestamp');

        return $k !== '' && ($t === 0 || abs(now()->timestamp - $t) <= 300) && hash_equals(hash_hmac('sha256', $r->getContent(), $k), strtolower((string) $r->header('X-Mutasibank-Signature')));
    }
}
