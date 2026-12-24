<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Anggota extends Model
{
    protected $table = 'anggota';

    protected $guarded = ['id'];

    protected $casts = ['berlaku_sampai' => \App\Casts\Tanggal::class];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function peran(): BelongsTo
    {
        return $this->belongsTo(Peran::class)->withoutGlobalScopes();
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class);
    }

    public function berlaku(): bool
    {
        return ! $this->berlaku_sampai || $this->berlaku_sampai->endOfDay()->isFuture();
    }

    public function boleh(string $izin): bool
    {
        return $this->peran->boleh($izin);
    }
}
