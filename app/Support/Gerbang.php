<?php

namespace App\Support;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinPembayaran;
use App\Akuntansi\Peta;
use App\Akuntansi\Uang;
use App\Models\Dokumen;
use App\Models\Integrasi;
use App\Models\Pemberitahuan;
use App\Models\TautanBayar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Pembayaran daring dengan kunci milik pengguna sendiri: Midtrans Snap atau Xendit Invoice. */
final class Gerbang
{
    public static function aktif(): ?Integrasi
    {
        return Integrasi::whereIn('jenis', ['midtrans', 'xendit'])->where('aktif', true)->first();
    }

    /** Buat halaman bayar untuk sisa tagihan. */
    public static function buat(Dokumen $d): string
    {
        $i = self::aktif() ?? throw new GalatAkuntansi('Pembayaran daring belum aktif.');
        if ($d->jenis !== 'faktur_jual' || $d->mata_uang !== 'IDR' || $d->sisa() <= 0 || ! in_array($d->status, Dokumen::TERBUKA, true)) {
            throw new GalatAkuntansi('Tagihan ini tidak bisa dibayar daring.');
        }
        $lama = TautanBayar::where('dokumen_id', $d->id)->where('penyedia', $i->jenis)->where('status', 'menunggu')->where('jumlah', $d->sisa())->where('created_at', '>', now()->subHours(20))->first();
        if ($lama?->url) {
            return $lama->url;
        }
        // Kedua penyedia menerima rupiah bulat.
        $jumlah = intdiv($d->sisa() + 99, 100);
        $kode = 'AV'.$d->id.'-'.Str::upper(Str::random(12));
        $judul = $d->info('label').' '.$d->nomor;
        if ($i->jenis === 'midtrans') {
            $r = Http::timeout(15)->withBasicAuth($i->isi['server_key'], '')->acceptJson()->post(($i->isi['produksi'] ?? false) ? 'https://app.midtrans.com/snap/v1/transactions' : 'https://app.sandbox.midtrans.com/snap/v1/transactions', [
                'transaction_details' => ['order_id' => $kode, 'gross_amount' => $jumlah], 'item_details' => [['id' => (string) $d->id, 'price' => $jumlah, 'quantity' => 1, 'name' => mb_substr($judul, 0, 50)]],
                'customer_details' => array_filter(['first_name' => mb_substr($d->namaKontak(), 0, 60), 'email' => $d->kontak?->email]), 'callbacks' => ['finish' => Penerima::tautan($d)],
            ]);
            $url = $r->json('redirect_url');
        } else {
            $r = Http::timeout(15)->withBasicAuth($i->isi['secret_key'], '')->acceptJson()->post('https://api.xendit.co/v2/invoices', array_filter([
                'external_id' => $kode, 'amount' => $jumlah, 'currency' => 'IDR', 'description' => $judul, 'payer_email' => $d->kontak?->email, 'success_redirect_url' => Penerima::tautan($d), 'invoice_duration' => 86400,
            ]));
            $url = $r->json('invoice_url');
        }
        if ($r->failed() || ! $url) {
            report(new \RuntimeException("Gerbang {$i->jenis} HTTP {$r->status()}"));
            throw new GalatAkuntansi('Penyedia pembayaran menolak permintaan. Periksa kunci di Pengaturan, Integrasi.');
        }
        TautanBayar::create(['dokumen_id' => $d->id, 'penyedia' => $i->jenis, 'kode' => $kode, 'url' => $url, 'jumlah' => $d->sisa()]);

        return $url;
    }

    /** Pemberitahuan dari penyedia. Hanya diproses bila tanda tangannya benar. */
    public static function terima(string $penyedia, Request $r): int
    {
        $kode = (string) $r->input($penyedia === 'midtrans' ? 'order_id' : 'external_id');
        $t = Konteks::tanpaBatas(fn () => TautanBayar::where('kode', $kode)->where('penyedia', $penyedia)->first());
        if (! $t) {
            return 404;
        }

        return Konteks::untuk(\App\Models\Perusahaan::findOrFail($t->perusahaan_id), function () use ($t, $r, $penyedia) {
            $isi = Integrasi::where('jenis', $penyedia)->first()?->isi ?? [];
            if ($penyedia === 'midtrans') {
                $kunci = (string) ($isi['server_key'] ?? '');
                if ($kunci === '' || ! hash_equals(hash('sha512', $r->input('order_id').$r->input('status_code').$r->input('gross_amount').$kunci), (string) $r->input('signature_key'))) {
                    return 403;
                }
                $s = $r->input('transaction_status');
                $lunas = $s === 'settlement' || ($s === 'capture' && $r->input('fraud_status', 'accept') === 'accept');
                $gagal = in_array($s, ['expire', 'cancel', 'deny'], true);
                $nilai = Uang::urai((string) $r->input('gross_amount'));
            } else {
                $token = (string) ($isi['token_webhook'] ?? '');
                if ($token === '' || ! hash_equals($token, (string) $r->header('x-callback-token'))) {
                    return 403;
                }
                $lunas = in_array($r->input('status'), ['PAID', 'SETTLED'], true);
                $gagal = $r->input('status') === 'EXPIRED';
                $nilai = Uang::urai((float) $r->input('paid_amount', $r->input('amount', 0)));
            }
            DB::transaction(function () use ($t, $lunas, $gagal, $nilai, $isi, $penyedia) {
                $t = TautanBayar::lockForUpdate()->findOrFail($t->id);
                if ($t->status === 'dibayar') {
                    return;
                }
                if (! $lunas) {
                    $gagal && $t->update(['status' => 'batal']);

                    return;
                }
                $d = Dokumen::findOrFail($t->dokumen_id);
                $pakai = in_array($d->status, Dokumen::TERBUKA, true) ? min($d->sisa(), $nilai) : 0;
                if (! $pakai && ! $d->kontak_id) {
                    $t->update(['status' => 'dibayar']);
                    Pemberitahuan::create(['jenis' => 'galat', 'judul' => "Pembayaran untuk {$d->nomor} perlu dicek", 'isi' => 'Uang '.Uang::rp($nilai).' masuk lewat '.ucfirst($penyedia).', tetapi faktur ini sudah tidak terbuka. Catat sendiri sebagai penerimaan lain.', 'tautan' => "/dokumen/{$d->id}"]);

                    return;
                }
                // Kelebihan bayar disimpan sebagai uang muka kontak.
                $b = MesinPembayaran::simpan(['arah' => 'terima', 'kontak_id' => $d->kontak_id, 'tanggal' => today()->toDateString(), 'akun_kas_id' => ($isi['akun_kas_id'] ?? null) ?: Peta::id('kas'), 'metode' => $penyedia, 'referensi' => $t->kode,
                    'uang_muka' => $d->kontak_id ? $nilai - $pakai : 0, 'alokasi' => $pakai ? [['dokumen_id' => $d->id, 'jumlah' => $pakai]] : []]);
                $t->update(['status' => 'dibayar', 'pembayaran_id' => $b->id]);
                Pemberitahuan::create(['jenis' => 'bayar', 'judul' => "{$d->nomor} dibayar lewat ".ucfirst($penyedia), 'isi' => $d->namaKontak().', '.Uang::rp($nilai), 'tautan' => "/dokumen/{$d->id}"]);
            });

            return 200;
        });
    }
}
