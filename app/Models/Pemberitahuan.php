<?php

namespace App\Models;

use App\Akuntansi\Konteks;
use Illuminate\Database\Eloquent\Builder;

class Pemberitahuan extends Dasar
{
    protected $table = 'pemberitahuan';

    protected bool $audit = false;

    protected $casts = ['dibaca_pada' => 'datetime'];

    protected static function booted(): void
    {
        parent::booted();
        // Kabar bersama hanya boleh terbaca oleh peran yang memang boleh membuka halamannya.
        static::creating(function (self $p) {
            $p->izin ??= $p->user_id ? null : self::izinTautan((string) $p->tautan);
        });
    }

    private static function izinTautan(string $t): string
    {
        if (preg_match('~^/dokumen/(\d+)~', $t, $m) && $j = Dokumen::whereKey($m[1])->value('jenis')) {
            return Dokumen::modul($j).'.lihat';
        }
        $awal = explode('/', trim(strtok($t, '?') ?: '', '/'))[0];

        return ([
            'giro' => 'kas', 'kas' => 'kas', 'stok' => 'persediaan', 'produk' => 'persediaan', 'kontak' => 'kontak', 'pajak' => 'pajak', 'gaji' => 'gaji', 'aset' => 'aset', 'pinjaman' => 'aset', 'tutup-buku' => 'akuntansi', 'berulang' => 'akuntansi',
        ][$awal] ?? 'laporan').'.lihat';
    }

    public function scopeUntukSaya(Builder $q): void
    {
        $a = Konteks::anggota();
        $q->where(fn ($x) => $x->where('user_id', auth()->id())->orWhere(fn ($y) => $y->whereNull('user_id')->when(! $a?->peran?->pemilik, fn ($z) => $z->whereIn('izin', $a?->peran?->izin ?? []))));
    }
}
