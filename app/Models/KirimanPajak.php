<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu pengiriman ke DJP lewat PJAP: faktur, bukti potong, kode billing, atau SPT. */
class KirimanPajak extends Dasar
{
    protected $table = 'kiriman_pajak';

    protected $attributes = ['status' => 'dikirim', 'percobaan' => true];

    protected bool $audit = false;

    protected $casts = ['isi' => 'array', 'hasil' => 'array', 'percobaan' => 'boolean'];

    public const JENIS = ['faktur' => 'Faktur pajak', 'bupot' => 'Bukti potong', 'billing' => 'Kode billing', 'spt' => 'SPT Masa PPN'];

    public const STATUS = ['dikirim' => 'Sedang dikirim', 'tanya' => 'Belum jelas, cek status', 'menunggu' => 'Menunggu DJP', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'batal' => 'Dibatalkan'];

    /** Kiriman yang masih berlaku; barang yang sama tidak boleh dikirim lagi. */
    public const BERLAKU = ['dikirim', 'tanya', 'menunggu', 'disetujui'];

    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(Dokumen::class);
    }

    public function sambungan(): BelongsTo
    {
        return $this->belongsTo(Sambungan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
