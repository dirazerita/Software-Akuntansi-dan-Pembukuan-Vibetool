<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JejakAudit extends Dasar
{
    protected $table = 'jejak_audit';

    protected bool $audit = false;

    protected $casts = ['sebelum' => 'array', 'sesudah' => 'array'];

    private const RAHASIA = ['rahasia', 'isi', 'sidik', 'password', 'token'];

    public static ?string $alasan = null;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function catat(string $aksi, Dasar $m, ?array $sebelum, ?array $sesudah): void
    {
        $saring = function (?array $x) {
            foreach (self::RAHASIA as $k) {
                if (isset($x[$k])) {
                    $x[$k] = '(disembunyikan)';
                }
            }

            return $x;
        };
        self::create([
            'perusahaan_id' => $m->perusahaan_id, 'user_id' => auth()->id(), 'nama_user' => auth()->user()?->name ?? 'Sistem',
            'aksi' => $aksi, 'objek' => class_basename($m), 'objek_id' => $m->getKey(), 'label' => mb_substr($m->labelAudit(), 0, 250),
            'sebelum' => $saring($sebelum), 'sesudah' => $saring($sesudah), 'alasan' => self::$alasan,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
