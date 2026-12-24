<?php

namespace App\Support;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\Uang;
use App\Models\Dokumen;
use App\Models\Integrasi;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Mengirim dokumen ke pelanggan lewat email atau WhatsApp. */
final class Penerima
{
    public static function tautan(Dokumen $d): string
    {
        return url("/f/{$d->token}");
    }

    public static function pesan(Dokumen $d, bool $pengingat = false): string
    {
        return Bahasa::dalam($d->kontak?->bahasa, fn () => self::susunPesan($d, $pengingat));
    }

    private static function susunPesan(Dokumen $d, bool $pengingat): string
    {
        $u = Konteks::perusahaan();
        $en = Bahasa::kini() === 'en';
        $pola = $u->setelan($pengingat ? 'pesan.pengingat' : 'pesan.kirim') ?: ($pengingat
            ? ($en ? "Hello {nama}, this is a reminder that invoice {nomor} for {sisa} is due on {tempo}. Details: {tautan}\nIf you have already paid, please ignore this message. Thank you, {usaha}"
                : "Halo {nama}, kami mengingatkan tagihan {nomor} sebesar {sisa} jatuh tempo {tempo}. Rinciannya: {tautan}\nBila sudah dibayar, abaikan pesan ini. Terima kasih, {usaha}")
            : ($en ? "Hello {nama}, here is {jenis} {nomor} for {total}. Details: {tautan}\nThank you, {usaha}"
                : "Halo {nama}, berikut {jenis} {nomor} sebesar {total}. Rinciannya: {tautan}\nTerima kasih, {usaha}"));

        return strtr($pola, [
            '{nama}' => $d->namaKontak(), '{jenis}' => mb_strtolower((string) Bahasa::t($d->info('label'))), '{nomor}' => $d->nomor, '{total}' => Uang::rp($d->total, $d->mata_uang), '{sisa}' => Uang::rp($d->sisa(), $d->mata_uang),
            '{tempo}' => $d->jatuh_tempo?->translatedFormat('j F Y') ?? '-', '{tautan}' => self::tautan($d), '{usaha}' => $u->nama,
        ]);
    }

    public static function nomorWa(?string $t): ?string
    {
        $n = preg_replace('/\D/', '', (string) $t);

        return $n === '' ? null : (str_starts_with($n, '0') ? '62'.substr($n, 1) : $n);
    }

    public static function surelSiap(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    public static function surel(Dokumen $d, string $ke, bool $pengingat = false): void
    {
        if (! filter_var($ke, FILTER_VALIDATE_EMAIL)) {
            throw new GalatAkuntansi('Alamat email tidak sah.');
        }
        if (! self::surelSiap()) {
            throw new GalatAkuntansi('Email belum diatur. Isi MAIL_* di berkas .env server, seperti dijelaskan di README.');
        }
        $u = Konteks::perusahaan();
        try {
            Mail::raw(self::pesan($d, $pengingat), function ($m) use ($d, $ke, $u, $pengingat) {
                $m->to($ke)->subject(Bahasa::dalam($d->kontak?->bahasa, fn () => ($pengingat ? Bahasa::t('Pengingat').': ' : '').Bahasa::t($d->info('label')).' '.$d->nomor.(Bahasa::kini() === 'en' ? ' from ' : ' dari ').$u->nama))->attachData(Cetak::isi($d), str_replace('/', '-', $d->nomor).'.pdf', ['mime' => 'application/pdf']);
                if ($u->email) {
                    $m->replyTo($u->email, $u->nama);
                }
            });
        } catch (Throwable $e) {
            report($e);
            throw new GalatAkuntansi('Email gagal dikirim. Periksa pengaturan SMTP.');
        }
        $d->update(['dikirim_pada' => now()]);
    }

    /** Kirim lewat penyedia WhatsApp yang kuncinya diisi pengguna (Fonnte atau WhatsApp Cloud API). */
    public static function wa(Dokumen $d, bool $pengingat = false): void
    {
        $i = Integrasi::where('jenis', 'whatsapp')->where('aktif', true)->first() ?? throw new GalatAkuntansi('WhatsApp otomatis belum aktif. Atur di Pengaturan, Integrasi.');
        $n = self::nomorWa($d->kontak?->telepon) ?? throw new GalatAkuntansi('Nomor telepon kontak belum diisi.');
        $teks = self::pesan($d, $pengingat);
        $r = ($i->isi['penyedia'] ?? 'fonnte') === 'cloud'
            ? Http::timeout(12)->withToken($i->isi['token'])->post("https://graph.facebook.com/v24.0/{$i->isi['id_nomor']}/messages", ['messaging_product' => 'whatsapp', 'to' => $n, 'type' => 'text', 'text' => ['body' => $teks]])
            : Http::timeout(12)->withHeaders(['Authorization' => $i->isi['token']])->asForm()->post('https://api.fonnte.com/send', ['target' => $n, 'message' => $teks]);
        if ($r->failed() || $r->json('status') === false) {
            throw new GalatAkuntansi('Penyedia WhatsApp menolak pesan: '.mb_substr((string) ($r->json('reason') ?? $r->json('error.message') ?? 'HTTP '.$r->status()), 0, 150));
        }
        $d->update(['dikirim_pada' => now()]);
    }
}
