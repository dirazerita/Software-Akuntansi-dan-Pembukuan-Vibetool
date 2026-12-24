<?php

namespace App\Models;

use App\Akuntansi\Konteks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Induk semua data milik perusahaan: dibatasi per perusahaan dan tercatat di jejak audit. */
abstract class Dasar extends Model
{
    protected $guarded = ['id'];

    protected bool $audit = true;

    protected static function booted(): void
    {
        static::addGlobalScope('perusahaan', function (Builder $q) {
            if (! Konteks::dilepas()) {
                $q->where($q->getModel()->getTable().'.perusahaan_id', Konteks::id());
            }
        });
        static::creating(function (Dasar $m) {
            $m->perusahaan_id ??= Konteks::id();
        });
        static::created(fn (Dasar $m) => $m->diaudit() && JejakAudit::catat('buat', $m, null, $m->getAttributes()));
        static::updated(function (Dasar $m) {
            if (! $m->diaudit()) {
                return;
            }
            $baru = array_diff_key($m->getChanges(), ['updated_at' => 1, 'stok' => 1, 'nilai_stok' => 1, 'dilihat_pada' => 1, 'terbayar_dasar' => 1]);
            if ($baru) {
                JejakAudit::catat('ubah', $m, array_intersect_key($m->getRawOriginal(), $baru), $baru);
            }
        });
        static::deleted(fn (Dasar $m) => $m->diaudit() && JejakAudit::catat('hapus', $m, $m->getRawOriginal(), null));
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class);
    }

    protected function diaudit(): bool
    {
        return $this->audit;
    }

    public function labelAudit(): string
    {
        return (string) ($this->nomor ?? $this->nama ?? $this->kode ?? '#'.$this->getKey());
    }
}
