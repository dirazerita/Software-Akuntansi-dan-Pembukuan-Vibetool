<?php

namespace App\Models;

use App\Casts\Tanggal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pesanan dari marketplace atau toko daring, sebelum dan sesudah dicatat sebagai faktur. */
class PesananToko extends Dasar
{
    protected $table = 'pesanan_toko';

    protected $attributes = ['status' => 'baru', 'keadaan' => 'proses'];

    protected bool $audit = false;

    protected $casts = ['isi' => 'array', 'tanggal' => Tanggal::class, 'cair_pada' => Tanggal::class];

    public const KEADAAN = ['tunggu' => 'Belum dibayar', 'siap' => 'Perlu dikirim', 'dikirim' => 'Dikirim', 'selesai' => 'Selesai', 'batal' => 'Dibatalkan'];

    public const STATUS = ['baru' => 'Belum dicatat', 'dicatat' => 'Sudah dicatat', 'batal' => 'Batal', 'abaikan' => 'Diabaikan'];

    /** Uang dari toko tidak lagi sama dengan yang sudah dicatat. */
    public function cairBerubah(): bool
    {
        return $this->cair !== null && $this->pembayaran && $this->pembayaran->status !== 'batal' && (int) $this->cair !== (int) ($this->isi['cair_diakui'] ?? $this->pembayaran->jumlah);
    }

    public function perluDibetulkan(): bool
    {
        return $this->status === 'dicatat' && (isset($this->isi['berubah']) || $this->cairBerubah());
    }

    public function bisaUlang(): bool
    {
        return $this->status === 'dicatat' && $this->keadaan !== 'batal' && (! $this->dokumen || $this->dokumen->status === 'batal' || $this->pembayaran?->status === 'batal');
    }

    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(Dokumen::class);
    }

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }
}
