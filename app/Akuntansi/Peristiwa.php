<?php

namespace App\Akuntansi;

use App\Jobs\KirimWebhook;
use App\Models\Webhook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Memberi tahu sistem lain lewat webhook setelah transaksi tersimpan. */
final class Peristiwa
{
    public const DAFTAR = [
        'faktur_jual.sah' => 'Faktur penjualan dibuat', 'faktur_jual.batal' => 'Faktur penjualan dibatalkan', 'faktur_beli.sah' => 'Faktur pembelian dibuat',
        'biaya.sah' => 'Biaya dicatat', 'pembayaran.terima' => 'Pembayaran diterima', 'pembayaran.bayar' => 'Pembayaran keluar', 'retur_jual.sah' => 'Retur penjualan dibuat',
    ];

    public static function kirim(string $nama, Model $m): void
    {
        if (! isset(self::DAFTAR[$nama])) {
            return;
        }
        foreach (Webhook::where('aktif', true)->get() as $w) {
            if (! $w->peristiwa || in_array($nama, $w->peristiwa, true)) {
                $isi = ['peristiwa' => $nama, 'waktu' => now()->toIso8601String(), 'data' => [
                    'id' => $m->id, 'nomor' => $m->nomor, 'tanggal' => $m->tanggal->toDateString(), 'mata_uang' => $m->mata_uang,
                    'total' => Uang::polos($m->total ?? $m->jumlah), 'kontak' => $m->kontak?->nama, 'status' => $m->status,
                ]];
                DB::afterCommit(fn () => KirimWebhook::dispatch($w->id, $isi));
            }
        }
    }
}
