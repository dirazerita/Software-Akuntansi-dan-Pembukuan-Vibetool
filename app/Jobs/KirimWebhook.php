<?php

namespace App\Jobs;

use App\Akuntansi\Konteks;
use App\Models\Webhook;
use App\Support\AlamatAman;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Throwable;

class KirimWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public int $webhookId, public array $isi) {}

    public function handle(): void
    {
        Konteks::tanpaBatas(function () {
            $w = Webhook::find($this->webhookId);
            if (! $w || ! $w->aktif) {
                return;
            }
            $teks = json_encode($this->isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            try {
                AlamatAman::cek($w->url);
                $r = Http::timeout(8)->withoutRedirecting()->withMiddleware(AlamatAman::kunci(...))->withHeaders(['X-Tanda-Tangan' => hash_hmac('sha256', $teks, $w->rahasia)])->withBody($teks, 'application/json')->post($w->url);
                $status = 'HTTP '.$r->status();
            } catch (Throwable $e) {
                $status = 'Gagal: '.mb_substr($e->getMessage(), 0, 80);
            }
            $w->forceFill(['terakhir_pada' => now(), 'terakhir_status' => $status])->saveQuietly();
        });
    }
}
