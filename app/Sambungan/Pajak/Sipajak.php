<?php

namespace App\Sambungan\Pajak;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\Uang;
use App\Support\Coretax;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;

/** API Sipajak (PT Mitra Pajakku), salah satu PJAP. */
class Sipajak extends PenyediaPajak
{
    public const LABEL = 'Sipajak';

    public const KET = 'Kirim faktur pajak, bukti potong, kode billing, dan SPT Masa PPN lewat PJAP.';

    public const SYARAT = 'DJP hanya menerima kiriman aplikasi lewat PJAP yang ditunjuknya. Minta akun integrasi API ke Sipajak (sipajak.com) untuk NPWP perusahaan Anda; mereka memberi nama pengguna dan sandi API, percobaan dulu lalu produksi. Penanda tangan harus sudah punya Kode Otorisasi DJP di Coretax. Passphrase-nya diminta tiap kali mengirim dan tidak pernah disimpan.';

    public static function isian(): array
    {
        return [['pengguna', 'Nama pengguna API', 'teks'], ['sandi', 'Sandi API', 'rahasia'], ['nik', 'NIK atau NPWP penanda tangan', 'teks'], ['tempat', 'Kota penandatanganan', 'teks'], ['user_id', 'User ID di Sipajak', 'teks', 'Dari Sipajak, bila diberikan.', true]];
    }

    private function npwp(): string
    {
        $n = Coretax::npwp(Konteks::perusahaan()->npwp);
        if (strlen($n) !== 16) {
            throw new GalatAkuntansi('Isi NPWP 16 digit perusahaan di Pengaturan dulu.');
        }

        return $n;
    }

    private function tku(): string
    {
        $n = (string) Konteks::perusahaan()->nitku;

        return strlen($n) === 22 ? $n : $this->npwp().'000000';
    }

    private function api(string $jalur, array $isi): Response
    {
        $dasar = $this->percobaan() ? 'https://staging-gateway-integration.sipajak.com' : 'https://gateway-integration.sipajak.com';

        return $this->http(60)->withBasicAuth((string) $this->isi('pengguna'), (string) $this->isi('sandi'))->withHeaders(['npwp' => $this->npwp()])->post($dasar.$jalur, $isi);
    }

    /** Jawaban bisa HTTP 200 dengan status gagal di dalamnya. @return array{0:?array,1:?string} data, galat */
    private function baca(Response $r): array
    {
        $j = (array) $r->json();
        $d = is_array($j['data'] ?? null) ? $j['data'] : [];
        $pesan = $d['message'] ?? $d['errorMessage'] ?? $j['message'] ?? $j['error'] ?? null;
        $pesan = is_array($pesan) ? implode(' ', array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, $pesan))) : $pesan;
        $pesan = $pesan ? mb_substr(trim(strip_tags((string) $pesan)), 0, 400) : null;
        if (in_array($r->status(), [401, 403], true)) {
            return [null, 'Sipajak menolak akun API-nya. Periksa isian sambungan.'];
        }
        if (! $r->successful() || (string) ($d['status'] ?? '1') === '0' || ($j['success'] ?? true) === false) {
            return [null, $pesan ?: "Ditolak tanpa keterangan (HTTP {$r->status()})."];
        }

        return [$d ?: $j, null];
    }

    public function uji(): string
    {
        // Memeriksa akun tanpa mengirim apa pun: menanyakan revisi SPT masa lalu.
        $r = $this->panggil(fn () => $this->api('/v2/spt/inquiry-max-rev-no', $this->spt(['masa' => today()->subMonthNoOverflow()->format('Y-m')])));

        return 'Akun API diterima Sipajak (HTTP '.$r->status().'). '.($this->percobaan() ? 'Server percobaan, tidak ada yang sampai ke DJP.' : 'Server produksi.');
    }

    private static function rp(int $sen): float
    {
        return (float) Uang::polos($sen);
    }

    private function ttd(): array
    {
        return ['npwpNikPenandatangan' => (string) $this->isi('nik'), 'tempatPenandatangan' => (string) $this->isi('tempat'), 'userId' => (string) $this->isi('user_id')];
    }

    public function susun(string $jenis, array $data): array
    {
        return match ($jenis) {
            'faktur' => $this->faktur($data['dokumen']), 'bupot' => $this->bupot($data['potong']), 'billing' => $this->billing($data), 'spt' => $this->spt($data), default => $this->tidakBisa($jenis),
        };
    }

    private function faktur($d): array
    {
        $k = $d->kontak;
        $npwp = Coretax::npwp($k->npwp);
        $kode = $d->kode_transaksi ?? $d->baris->first(fn ($b) => $b->pajakRef)->pajakRef->kode_transaksi;
        $objek = [];
        $lain = 0;
        foreach ($d->baris as $b) {
            if (! $b->pajakRef || $b->pajakRef->jenis !== 'ppn' || $b->dpp <= 0) {
                continue;
            }
            [$harga, $diskon, $dppLain] = Coretax::hargaBaris($d, $b);
            $lain += $dppLain;
            $jasa = $b->produk?->jenis === 'jasa' || ! $b->produk;
            $objek[] = ['brgJasa' => $jasa ? 'SERVICES' : 'GOODS', 'kdBrgJasa' => '000000', 'namaBrgJasa' => mb_substr($b->deskripsi ?: 'Barang', 0, 255), 'satuanBrgJasa' => Coretax::satuan($b), 'hargaSatuan' => self::rp($harga), 'jmlBrgJasa' => $b->qty / 10000, 'totalHarga' => self::rp($b->dpp + $diskon), 'diskon' => self::rp($diskon),
                'cekDppLain' => $dppLain !== $b->dpp, 'dpp' => self::rp($b->dpp), 'dppLain' => self::rp($dppLain), 'tarifPpn' => $b->pajakRef->tarif / 1000000, 'ppn' => self::rp($b->pajak), 'tarifPpnbm' => 0, 'ppnbm' => 0];
        }

        return ['fgUangMuka' => false, 'fgPelunasan' => false, 'nomorFaktur' => '', 'tanggalFaktur' => $d->tanggal->format('dmY'), 'detailTransaksi' => 'TD.003'.str_pad((string) $kode, 2, '0', STR_PAD_LEFT), 'masaPajak' => $d->tanggal->format('m'), 'tahunPajak' => $d->tanggal->format('Y'), 'referensi' => $d->nomor,
            'npwpPenjual' => $this->npwp(), 'namaTokoPenjual' => $this->tku(), 'npwpPembeli' => $npwp ?: $k->nik, 'tkuPembeli' => $npwp ? (strlen((string) $k->nitku) === 22 ? $k->nitku : $npwp.'000000') : '000000', 'kdNegaraPembeli' => 'IDN', 'namaPembeli' => $k->nama, 'alamatPembeli' => preg_replace('/\s+/', ' ', trim($k->alamat.' '.$k->kota)), 'emailPembeli' => (string) $k->email,
            'objekFaktur' => $objek, 'jumlahUangMuka' => 0, 'totalDpp' => self::rp($d->dpp), 'totalDppLain' => self::rp($lain), 'totalPpn' => self::rp($d->pajak), 'totalPpnbm' => 0, 'kanal' => '08', 'idKanal' => '08'] + $this->ttd();
    }

    private function bupot(array $p): array
    {
        $kode = (string) $p['pajak']->kode_objek;
        $id = Coretax::npwp($p['kontak']?->npwp ?: $p['kontak']?->nik);
        if (strlen($id) !== 16 || ! preg_match('/^(\d\d)-(\d{3})-\d\d$/', $kode, $m)) {
            throw new GalatAkuntansi("{$p['nomor']}: NPWP atau NIK 16 digit pemasok, atau kode objek pajaknya, belum diisi.");
        }
        $nik = ! $p['kontak']->npwp;
        $final = $m[1] === '28';

        return ['fgTransaction' => 'NEW', 'noBupot' => '', 'idBupot' => '', 'revNo' => 0, 'npwpPemotong' => $this->npwp(), 'idTku' => $this->tku(), 'masaPajak' => $p['tanggal']->format('m'), 'tahunPajak' => $p['tanggal']->format('Y'), 'fgNpwpNik' => $nik ? 'NIK' : 'NPWP', 'npwp' => $nik ? '' : $id, 'nik' => $nik ? $id : '', 'nama' => $p['nama'], 'fgJnsBupot' => 'BPU',
            'tglPemotongan' => $p['tanggal']->format('dmY'), 'dataDetilBpu' => ['sertifikatInsentifDipotong' => '9', 'kodeObjekPajak' => $kode, 'pasalPPh' => ['24' => '23', '22' => '22', '28' => '4(2)'][$m[1]] ?? $m[1], 'statusPPh' => $final ? 'FINAL' : 'TIDAK FINAL', 'dpp' => self::rp($p['dpp']), 'tarif' => $p['pajak']->tarif / 10000, 'pphDipotong' => self::rp($p['nilai']),
                'kap' => ['24' => '411124', '22' => '411122', '28' => '411128'][$m[1]] ?? '', 'kjs' => $m[2], 'dokReferensi' => [['dokReferensi' => 'CommercialInvoice', 'nomorDokumen' => $p['nomor'], 'tanggal' => $p['tanggal']->format('dmY')]]]] + $this->ttd();
    }

    private function billing(array $x): array
    {
        $m = Carbon::parse($x['masa'].'-01')->format('m');
        $jejak = now()->format('ymdHis').random_int(100, 999);

        return ['npwp' => $this->npwp(), 'currencyCode' => 'IDR', 'billingAmount' => intdiv($x['jumlah'], 100), 'numRecordDetail' => 1, 'uraian' => mb_substr($x['uraian'], 0, 100), 'confirm' => true, 'traceId' => $jejak,
            'detail' => [['kdMAP' => $x['kap'], 'kjs' => $x['kjs'], 'periode' => $m.$m.substr($x['masa'], 0, 4), 'numAccount' => '', 'billingAmount' => intdiv($x['jumlah'], 100), 'traceId' => $jejak]]];
    }

    private function spt(array $x): array
    {
        $m = Carbon::parse($x['masa'].'-01');

        return ['JnsSpt' => 'VAT_VATR', 'MasaPajak' => $m->format('m').$m->format('m'), 'TahunPajak' => $m->format('Y'), 'Npwp' => $this->npwp(), 'Nop' => ''];
    }

    public function kirim(string $jenis, array $isi, string $sandiTtd): array
    {
        $sandi = ['passphrasePenandatangan' => $sandiTtd];
        try {
            return match ($jenis) {
                'faktur' => $this->hasilFaktur($this->api('/v2/efaktur/create-faktur-pk', $isi + $sandi)),
                'bupot' => $this->hasilBupot($this->api('/v2/ebupot/create-bpu-a0-21', $isi + $sandi)),
                'billing' => $this->hasilBilling($this->api('/v2/ebilling/create', $isi)),
                'spt' => $this->kirimSpt($isi, $sandiTtd),
            };
        } catch (ConnectionException) {
            // Kiriman mungkin sudah sampai; jangan dikirim ulang sebelum statusnya dicek.
            return self::jawab('tanya', galat: 'Sipajak tidak menjawab. Kirimannya mungkin sudah sampai, jadi cek statusnya sebelum mengirim lagi.');
        }
    }

    private function hasilFaktur(Response $r): array
    {
        [$d, $g] = $this->baca($r);
        if ($g) {
            return self::jawab($r->serverError() ? 'tanya' : 'ditolak', galat: $g);
        }
        $s = strtoupper((string) ($d['statusFaktur'] ?? ''));
        $status = match (true) {
            $s === 'APPROVED' => 'disetujui', in_array($s, ['CANCELED', 'CANCELLED'], true) => 'batal', in_array($s, ['REJECTED', 'FAILED', 'INVALID'], true) => 'ditolak', default => 'menunggu',
        };

        return self::jawab($status, ($d['nomorFaktur'] ?? '') ?: null, ($d['idFaktur'] ?? '') ?: null, $status === 'ditolak' ? 'Ditolak DJP.' : null, ['statusFaktur' => $s]);
    }

    private function hasilBupot(Response $r): array
    {
        [$d, $g] = $this->baca($r);
        if ($g) {
            return self::jawab($r->serverError() ? 'tanya' : 'ditolak', galat: $g);
        }

        return self::jawab(($d['noBupot'] ?? '') ? 'disetujui' : 'menunggu', ($d['noBupot'] ?? '') ?: null, ($d['idBupot'] ?? '') ?: null);
    }

    private function hasilBilling(Response $r): array
    {
        [$d, $g] = $this->baca($r);
        if ($g || ! ($d['idBilling'] ?? '')) {
            return self::jawab($r->serverError() ? 'tanya' : 'ditolak', galat: $g ?: 'Sipajak tidak memberi kode billing.');
        }

        return self::jawab('disetujui', (string) $d['idBilling'], null, null, ['berlaku_sampai' => $d['tglKadaluarsa'] ?? null]);
    }

    private function kirimSpt(array $isi, string $sandi): array
    {
        [$d, $g] = $this->baca($this->api('/v2/spt/create-spt', $isi));
        $id = $d['idSpt'] ?? null;
        if ($g || ! $id) {
            return self::jawab('ditolak', galat: $g ?: 'Konsep SPT tidak bisa dibuat.');
        }
        $r = $this->api('/v2/spt/submit-spt', ['idSpt' => $id, 'lampiranSpt' => [], 'jenisSpt' => $isi['JnsSpt'], 'npwp' => $isi['Npwp'], 'nop' => $isi['Nop'], 'msPjk' => $isi['MasaPajak'], 'thnPjk' => $isi['TahunPajak'], 'tglSpt' => today()->format('dmY'), 'nikPenandatangan' => (string) $this->isi('nik'), 'passphrase' => $sandi]);
        [$d, $g] = $this->baca($r);
        if ($g) {
            return self::jawab($r->serverError() ? 'tanya' : 'ditolak', acuan: (string) $id, galat: $g);
        }

        return self::jawab('menunggu', null, ($d['ntte'] ?? '') ?: (string) $id, null, ['ntte' => $d['ntte'] ?? null, 'idSpt' => $id]);
    }

    public function status(string $jenis, array $isi, ?string $nomor, ?string $acuan): array
    {
        try {
            if ($jenis === 'faktur') {
                return $this->hasilFaktur($this->panggil(fn () => $this->api('/v2/efaktur/check-status', array_filter(['nomorFaktur' => $nomor, 'idFaktur' => $acuan, 'referensi' => $isi['referensi'], 'npwpPenjual' => $isi['npwpPenjual']]))));
            }
            if ($jenis === 'spt' && $acuan) {
                [$d, $g] = $this->baca($this->panggil(fn () => $this->api('/v2/spt/verify-spt', ['npwp' => $isi['Npwp'], 'ntte' => $acuan])));

                return $g ? self::jawab('menunggu', null, $acuan, $g) : self::jawab(($d['noBps'] ?? null) ? 'disetujui' : 'menunggu', $d['noBps'] ?? null, $acuan, null, ['noBps' => $d['noBps'] ?? null]);
            }
        } catch (ConnectionException) {
            throw new GalatAkuntansi('Sipajak tidak bisa dihubungi. Coba lagi nanti.');
        }
        throw new GalatAkuntansi('Status kiriman ini hanya bisa dilihat di Coretax atau di situs Sipajak. Setelah jelas, tandai hasilnya di sini.');
    }

    public function batalkan(string $jenis, array $isi, ?string $nomor, ?string $acuan, string $sandiTtd): array
    {
        $kirim = match ($jenis) {
            'faktur' => ['/v2/efaktur/cancel-faktur-pk', ['nomorFaktur' => $nomor, 'idFaktur' => $acuan, 'npwpPenjual' => $isi['npwpPenjual']] + $this->ttd()],
            'bupot' => ['/v2/ebupot/cancel-bpu-a0-21', ['noBupot' => $nomor, 'idBupot' => $acuan, 'fgTransaction' => 'CANCEL'] + $isi],
            default => $this->tidakBisa('pembatalan '.$jenis),
        };
        [, $g] = $this->baca($this->panggil(fn () => $this->api($kirim[0], $kirim[1] + ['passphrasePenandatangan' => $sandiTtd])));

        return $g ? throw new GalatAkuntansi("Pembatalan ditolak: {$g}") : self::jawab('batal', $nomor, $acuan);
    }
}
