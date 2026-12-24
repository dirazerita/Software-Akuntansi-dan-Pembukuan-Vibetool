<?php

namespace App\Sambungan\Bank;

use App\Akuntansi\GalatAkuntansi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * API rekening koran langsung dari bank memakai SNAP, standar Bank Indonesia.
 * Alamat dan jalur bisa diganti karena tiap bank memberi alamat produksi setelah kontrak.
 */
class Snap extends PenyediaBank
{
    public const LABEL = 'API bank langsung (SNAP BI)';

    public const KET = 'Langsung dari bank tanpa perantara, untuk nasabah bisnis yang punya kontrak API.';

    public const SYARAT = 'Ajukan akses API rekening koran ke bank Anda. BCA: developer.bca.co.id, untuk nasabah bisnis dan ada biaya tiap permintaan. BRI: developers.bri.co.id, butuh rekening giro dan dokumen perusahaan. Bank memberi client key, client secret, alamat produksi, dan nomor kanal setelah uji bersama. Kunci publik di bawah dikirim ke bank, kunci pribadinya tersimpan terenkripsi di sini.';

    public const BANK = [
        'bca' => ['BCA', 'https://sandbox.bca.co.id', '/openapi/v1.0/access-token/b2b', '/openapi/v1.0/bank-statement', 'iso'],
        'bri' => ['BRI', 'https://sandbox.partner.api.bri.co.id', '/snap/v1.0/access-token/b2b', '/snap/v1.1/bank-statement', 'iso'],
        'raya' => ['Bank Raya', '', '/snap/v1.0/access-token/b2b', '/snap/v1.0/bank-statement', 'tanggal'],
        'lain' => ['Bank lain dengan SNAP', '', '/snap/v1.0/access-token/b2b', '/snap/v1.0/bank-statement', 'iso'],
    ];

    public static function isian(): array
    {
        return [
            ['bank', 'Bank', array_map(fn ($b) => $b[0], self::BANK)], ['client_key', 'Client key (X-CLIENT-KEY)', 'teks'], ['client_secret', 'Client secret', 'rahasia'], ['partner_id', 'Partner ID (X-PARTNER-ID)', 'teks'], ['kanal', 'Channel ID', 'teks', 'BCA biasanya 95051.'],
            ['rekening', 'Nomor rekening', 'teks'], ['kunci_pribadi', 'Kunci pribadi RSA', 'kunci'], ['server', 'Alamat server', 'teks', 'Kosongkan untuk alamat uji coba bank. Isi alamat produksi dari bank setelah kontrak aktif.', true],
            ['jalur_token', 'Jalur token', 'teks', 'Kosongkan untuk jalur bawaan.', true], ['jalur_mutasi', 'Jalur rekening koran', 'teks', 'Kosongkan untuk jalur bawaan.', true],
        ];
    }

    private function atur(): array
    {
        $b = self::BANK[$this->isi('bank', 'lain')] ?? self::BANK['lain'];
        $server = $this->isi('server') ? $this->alamat('server') : $b[1];
        if (! $server) {
            throw new GalatAkuntansi('Isi alamat server dari bank Anda.');
        }

        return ['server' => $server, 'token' => $this->jalur('jalur_token', $b[2]), 'mutasi' => $this->jalur('jalur_mutasi', $b[3]), 'format' => $b[4]];
    }

    private function jalur(string $k, string $awal): string
    {
        return '/'.ltrim((string) $this->isi($k, $awal), '/');
    }

    /** Kunci baru untuk didaftarkan ke bank. @return array{pribadi:string,publik:string} */
    public static function kunciBaru(): array
    {
        $atur = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => resource_path('openssl.cnf')];
        $k = openssl_pkey_new($atur) ?: throw new GalatAkuntansi('Kunci tidak bisa dibuat di komputer ini.');
        openssl_pkey_export($k, $pribadi, null, $atur);

        return ['pribadi' => $pribadi, 'publik' => openssl_pkey_get_details($k)['key']];
    }

    public static function publik(string $pribadi): ?string
    {
        $k = openssl_pkey_get_private($pribadi);

        return $k ? openssl_pkey_get_details($k)['key'] : null;
    }

    private static function waktu(): string
    {
        return now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
    }

    private function token(array $a): string
    {
        $simpan = 'snap:'.$this->s->id.':'.hash('sha256', json_encode([$a, $this->isi('client_key'), $this->isi('client_secret')]));
        if ($t = Cache::get($simpan)) {
            return $t;
        }
        $kunci = openssl_pkey_get_private((string) $this->isi('kunci_pribadi')) ?: throw new GalatAkuntansi('Kunci pribadi RSA tidak terbaca.');
        $w = self::waktu();
        openssl_sign($this->isi('client_key').'|'.$w, $ttd, $kunci, OPENSSL_ALGO_SHA256);
        $r = $this->panggil(fn () => $this->http()->withHeaders(['X-CLIENT-KEY' => $this->isi('client_key'), 'X-TIMESTAMP' => $w, 'X-SIGNATURE' => base64_encode($ttd)])->post($a['server'].$a['token'], ['grantType' => 'client_credentials']));
        $t = $r->json('accessToken');
        if (! is_string($t) || $t === '') {
            throw new GalatAkuntansi('Bank tidak memberi token. '.$this->pesanLayanan($r));
        }
        Cache::put($simpan, $t, max(30, min(3600, (int) $r->json('expiresIn', 900)) - 60));

        return $t;
    }

    /** Tanda tangan simetris SNAP: metode, jalur, token, sidik isi, dan waktu. */
    public static function tandaTangan(string $metode, string $jalur, string $token, string $isi, string $waktu, string $rahasia): string
    {
        return base64_encode(hash_hmac('sha512', implode(':', [$metode, $jalur, $token, strtolower(hash('sha256', $isi)), $waktu]), $rahasia, true));
    }

    private function ambil(Carbon $dari, Carbon $sampai): array
    {
        $a = $this->atur();
        $t = $this->token($a);
        $w = self::waktu();
        $tgl = fn (Carbon $c) => $a['format'] === 'iso' ? $c->format('Y-m-d').'T00:00:00+07:00' : $c->toDateString();
        $isi = json_encode(['partnerReferenceNo' => now()->format('YmdHis').random_int(1000, 9999), 'accountNo' => (string) $this->isi('rekening'), 'fromDateTime' => $tgl($dari), 'toDateTime' => $tgl($sampai)], JSON_UNESCAPED_SLASHES);
        $kepala = ['X-TIMESTAMP' => $w, 'X-SIGNATURE' => self::tandaTangan('POST', $a['mutasi'], $t, $isi, $w, (string) $this->isi('client_secret')), 'X-PARTNER-ID' => (string) $this->isi('partner_id'), 'CHANNEL-ID' => (string) $this->isi('kanal'),
            'X-EXTERNAL-ID' => now()->format('ymdHis').str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)];
        try {
            $r = $this->http(40)->withToken($t)->withHeaders($kepala)->withBody($isi, 'application/json')->post($a['server'].$a['mutasi']);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new GalatAkuntansi('Server bank tidak bisa dihubungi. Coba lagi nanti.');
        }
        $kode = (string) $r->json('responseCode');
        // 404xx01: tidak ada transaksi di rentang itu.
        if (preg_match('/^404\d\d01$/', $kode)) {
            return [];
        }
        $this->panggil(fn () => $r);
        if ($kode !== '' && ! str_starts_with($kode, '2')) {
            throw new GalatAkuntansi("Bank menolak permintaan ({$kode}): ".$this->pesanLayanan($r));
        }

        return is_array($r->json('detailData')) ? $r->json('detailData') : [];
    }

    public function uji(): string
    {
        $n = count($this->ambil(today()->subDay(), today()));

        return "Tersambung. Ada {$n} mutasi sejak kemarin.";
    }

    public function mutasi(Carbon $dari, Carbon $sampai): array
    {
        $h = [];
        // Bank membatasi satu permintaan sampai 31 hari.
        for ($a = $dari->copy(); $a->lte($sampai); $a->addDays(30)) {
            $b = $a->copy()->addDays(29)->min($sampai);
            foreach ($this->ambil($a, $b) as $x) {
                $nilai = $x['amount']['value'] ?? $x['amount'] ?? 0;
                $saldo = $x['detailBalance']['endAmount']['amount']['value'] ?? $x['detailBalance']['endAmount'][0]['amount']['value'] ?? null;
                $h[] = $this->baris($x['transactionId'] ?? null, $x['transactionDate'] ?? null, $x['remark'] ?? '', $nilai, strtoupper((string) ($x['type'] ?? '')) === 'DEBIT', is_scalar($saldo) ? $saldo : null);
            }
        }

        return $h;
    }
}
