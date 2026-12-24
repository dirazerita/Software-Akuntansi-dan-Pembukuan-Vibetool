<?php

namespace App\Models;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Peta;
use App\Akuntansi\Uang;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Produk extends Dasar
{
    protected $table = 'produk';

    protected $attributes = ['jenis' => 'barang', 'satuan' => 'pcs', 'harga_jual' => 0, 'harga_beli' => 0, 'harga_minimum' => 0, 'stok_minimum' => 0, 'jumlah_pesan' => 0, 'lacak' => 'tidak', 'stok' => 0, 'nilai_stok' => 0, 'dijual' => true, 'dibeli' => true, 'aktif' => true];

    protected $casts = ['kustom' => 'array', 'dijual' => 'boolean', 'dibeli' => 'boolean', 'aktif' => 'boolean'];

    public const JENIS = ['barang' => 'Barang berstok', 'jasa' => 'Jasa', 'nonstok' => 'Barang tanpa stok', 'bundel' => 'Paket (bundel)'];

    public const LACAK = ['tidak' => 'Tidak dilacak', 'batch' => 'Batch dan kedaluwarsa', 'seri' => 'Nomor seri'];

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriProduk::class, 'kategori_id');
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'induk_id');
    }

    public function daftarVarian(): HasMany
    {
        return $this->hasMany(Produk::class, 'induk_id');
    }

    public function satuanLain(): HasMany
    {
        return $this->hasMany(ProdukSatuan::class);
    }

    public function hargaKhusus(): HasMany
    {
        return $this->hasMany(ProdukHarga::class);
    }

    public function komponen(): HasMany
    {
        return $this->hasMany(ProdukKomponen::class);
    }

    public function berstok(): bool
    {
        return $this->jenis === 'barang';
    }

    public function namaLengkap(): string
    {
        return $this->nama.($this->varian ? ' - '.$this->varian : '');
    }

    public function akunId(string $peran): int
    {
        $kolom = ['penjualan' => 'akun_penjualan_id', 'hpp' => 'akun_hpp_id', 'persediaan' => 'akun_persediaan_id'][$peran];
        $bawaan = ['penjualan' => $this->jenis === 'jasa' ? 'pendapatan_jasa' : 'pendapatan', 'hpp' => 'hpp', 'persediaan' => 'persediaan'][$peran];

        return $this->$kolom ?? $this->kategori?->$kolom ?? Peta::id($bawaan);
    }

    public function konversi(?string $satuan): int
    {
        if (! $satuan || $satuan === $this->satuan) {
            return 10000;
        }

        return (int) ($this->satuanLain->firstWhere('satuan', $satuan)?->konversi
            ?? throw new GalatAkuntansi("Satuan {$satuan} belum diatur untuk {$this->nama}."));
    }

    /** Harga pokok rata-rata per satuan dasar, dalam sen. */
    public function hppRata(): int
    {
        return $this->stok > 0 ? Uang::kaliBagi($this->nilai_stok, 10000, $this->stok) : 0;
    }

    /** Harga jual untuk pelanggan, jumlah, satuan, dan tanggal tertentu. */
    public function hargaUntuk(?Kontak $kontak, int $qty = 10000, ?string $satuan = null, ?string $tanggal = null): int
    {
        $tanggal ??= today()->toDateString();
        $konversi = $this->konversi($satuan);
        $qtyDasar = Uang::kaliBagi($qty, $konversi, 10000);
        $khusus = $this->hargaKhusus
            ->filter(fn ($h) => (! $h->level_harga_id || $h->level_harga_id === $kontak?->level_harga_id)
                && $h->min_qty <= $qtyDasar
                && (! $h->mulai || $h->mulai->toDateString() <= $tanggal)
                && (! $h->sampai || $h->sampai->toDateString() >= $tanggal))
            ->sortBy([fn ($a, $b) => ($b->level_harga_id ? 1 : 0) <=> ($a->level_harga_id ? 1 : 0), fn ($a, $b) => $b->min_qty <=> $a->min_qty])
            ->first();
        if ($khusus) {
            return Uang::kaliBagi($khusus->harga, $konversi, 10000);
        }
        $lain = $satuan && $satuan !== $this->satuan ? $this->satuanLain->firstWhere('satuan', $satuan) : null;
        $harga = $lain?->harga_jual ?: Uang::kaliBagi($this->harga_jual, $konversi, 10000);
        if ($kontak?->levelHarga?->diskon_persen) {
            $harga -= Uang::persen($harga, $kontak->levelHarga->diskon_persen);
        }

        return $harga;
    }
}
