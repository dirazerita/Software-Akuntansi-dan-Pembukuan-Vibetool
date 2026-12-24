<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Semua dokumen jual dan beli, dari penawaran sampai retur. */
class Dokumen extends Dasar
{
    protected $table = 'dokumen';

    protected $attributes = ['status' => 'draf', 'mata_uang' => 'IDR', 'kurs' => 10000, 'termasuk_pajak' => false, 'subtotal' => 0, 'diskon_persen' => 0, 'diskon' => 0, 'ongkir' => 0, 'dpp' => 0, 'pajak' => 0, 'potongan_pajak' => 0, 'pembulatan' => 0, 'total' => 0, 'total_dasar' => 0, 'terbayar' => 0, 'terbayar_dasar' => 0];

    protected $casts = ['tanggal' => \App\Casts\Tanggal::class, 'jatuh_tempo' => \App\Casts\Tanggal::class, 'kustom' => 'array', 'meta' => 'array', 'termasuk_pajak' => 'boolean', 'dilihat_pada' => 'datetime', 'dikirim_pada' => 'datetime'];

    protected $hidden = ['token'];

    public const TERBUKA = ['terbuka', 'sebagian'];

    public const SAH = ['terbuka', 'sebagian', 'lunas', 'selesai'];

    /** jenis => sisi, label, awalan nomor, jurnal?, lanjutan yang bisa dibuat */
    public const JENIS = [
        'penawaran' => ['sisi' => 'jual', 'label' => 'Penawaran', 'awalan' => 'PNW', 'jurnal' => false, 'lanjut' => ['pesanan_jual', 'faktur_jual']],
        'pesanan_jual' => ['sisi' => 'jual', 'label' => 'Pesanan penjualan', 'awalan' => 'SO', 'jurnal' => false, 'lanjut' => ['surat_jalan', 'faktur_jual']],
        'surat_jalan' => ['sisi' => 'jual', 'label' => 'Surat jalan', 'awalan' => 'SJ', 'jurnal' => true, 'lanjut' => ['faktur_jual']],
        'faktur_jual' => ['sisi' => 'jual', 'label' => 'Faktur penjualan', 'awalan' => 'INV', 'jurnal' => true, 'lanjut' => ['retur_jual']],
        'retur_jual' => ['sisi' => 'jual', 'label' => 'Retur penjualan', 'awalan' => 'RJ', 'jurnal' => true, 'lanjut' => []],
        'permintaan_beli' => ['sisi' => 'beli', 'label' => 'Permintaan pembelian', 'awalan' => 'PR', 'jurnal' => false, 'lanjut' => ['permintaan_harga', 'pesanan_beli']],
        'permintaan_harga' => ['sisi' => 'beli', 'label' => 'Permintaan harga', 'awalan' => 'RFQ', 'jurnal' => false, 'lanjut' => ['pesanan_beli']],
        'pesanan_beli' => ['sisi' => 'beli', 'label' => 'Pesanan pembelian', 'awalan' => 'PO', 'jurnal' => false, 'lanjut' => ['penerimaan', 'faktur_beli']],
        'penerimaan' => ['sisi' => 'beli', 'label' => 'Penerimaan barang', 'awalan' => 'GR', 'jurnal' => true, 'lanjut' => ['faktur_beli']],
        'faktur_beli' => ['sisi' => 'beli', 'label' => 'Faktur pembelian', 'awalan' => 'BIL', 'jurnal' => true, 'lanjut' => ['retur_beli']],
        'retur_beli' => ['sisi' => 'beli', 'label' => 'Retur pembelian', 'awalan' => 'RB', 'jurnal' => true, 'lanjut' => []],
        'biaya' => ['sisi' => 'beli', 'label' => 'Biaya', 'awalan' => 'EXP', 'jurnal' => true, 'lanjut' => []],
        'kas_masuk' => ['sisi' => 'jual', 'label' => 'Penerimaan lain', 'awalan' => 'KM', 'jurnal' => true, 'lanjut' => []],
    ];

    public const STATUS = [
        'draf' => 'Draf', 'menunggu' => 'Menunggu persetujuan', 'ditolak' => 'Ditolak', 'terbuka' => 'Belum lunas', 'sebagian' => 'Sebagian', 'lunas' => 'Lunas',
        'selesai' => 'Selesai', 'batal' => 'Batal',
    ];

    public function baris(): HasMany
    {
        return $this->hasMany(DokumenBaris::class)->orderBy('urutan');
    }

    public function kontak(): BelongsTo
    {
        return $this->belongsTo(Kontak::class);
    }

    public function asal(): BelongsTo
    {
        return $this->belongsTo(Dokumen::class, 'asal_id');
    }

    public function lanjutan(): HasMany
    {
        return $this->hasMany(Dokumen::class, 'asal_id');
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id');
    }

    public function sales(): BelongsTo
    {
        return $this->belongsTo(Kontak::class, 'sales_id');
    }

    public function proyek(): BelongsTo
    {
        return $this->belongsTo(Proyek::class);
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class);
    }

    public function cabang(): BelongsTo
    {
        return $this->belongsTo(Cabang::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function alokasi(): HasMany
    {
        return $this->hasMany(PembayaranAlokasi::class);
    }

    public function info(string $k): mixed
    {
        return self::JENIS[$this->jenis][$k];
    }

    public function sisa(): int
    {
        return $this->total - $this->terbayar;
    }

    public function namaKontak(): string
    {
        return $this->kontak?->nama ?? $this->nama_kontak ?? 'Umum';
    }

    public function tagihan(): bool
    {
        return in_array($this->jenis, ['faktur_jual', 'faktur_beli', 'biaya', 'retur_jual', 'retur_beli'], true);
    }

    public function labelStatus(): string
    {
        if (in_array($this->status, self::TERBUKA, true)) {
            if (! $this->tagihan()) {
                return $this->status === 'terbuka' ? 'Terbuka' : 'Sebagian';
            }
            if (in_array($this->jenis, ['retur_jual', 'retur_beli'], true)) {
                return 'Belum dipakai';
            }
            if ($this->jatuh_tempo && $this->jatuh_tempo->lt(today())) {
                return 'Lewat tempo';
            }
        }

        return self::STATUS[$this->status];
    }

    public function warnaStatus(): string
    {
        return match (true) {
            in_array($this->status, ['lunas', 'selesai'], true) => 'hijau',
            in_array($this->status, ['batal', 'ditolak'], true) => 'abu',
            $this->status === 'draf' => 'abu',
            $this->labelStatus() === 'Lewat tempo' => 'merah',
            default => 'kuning',
        };
    }

    public static function modul(string $jenis): string
    {
        return $jenis === 'kas_masuk' ? 'kas' : (self::JENIS[$jenis]['sisi'] === 'jual' ? 'penjualan' : 'pembelian');
    }
}
