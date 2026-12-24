<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Perusahaan extends Model
{
    protected $table = 'perusahaan';

    protected $guarded = ['id'];

    protected $casts = ['setelan' => 'array', 'pkp' => 'boolean', 'contoh' => 'boolean', 'kunci_sampai' => \App\Casts\Tanggal::class, 'tanggal_terdaftar' => \App\Casts\Tanggal::class];

    public const BENTUK = [
        'orang_pribadi' => 'Usaha perorangan', 'pt_perorangan' => 'PT perorangan', 'pt' => 'PT', 'cv' => 'CV', 'firma' => 'Firma',
        'koperasi' => 'Koperasi', 'bumdes' => 'BUMDes', 'yayasan' => 'Yayasan atau nonlaba',
    ];

    public const BIDANG = [
        'dagang' => 'Toko dan perdagangan', 'jasa' => 'Jasa dan profesional', 'kuliner' => 'Kuliner', 'manufaktur' => 'Produksi dan manufaktur',
        'kontraktor' => 'Kontraktor dan proyek', 'nonlaba' => 'Yayasan dan nonlaba',
    ];

    public const STANDAR = ['emkm' => 'SAK EMKM', 'ep' => 'SAK Entitas Privat', 'psak' => 'SAK Indonesia (PSAK 118)', 'nonlaba' => 'Nonlaba (ISAK 335)'];

    public function anggota(): HasMany
    {
        return $this->hasMany(Anggota::class);
    }

    public function anak(): HasMany
    {
        return $this->hasMany(Perusahaan::class, 'induk_id');
    }

    public function setelan(string $kunci, mixed $bawaan = null): mixed
    {
        return data_get($this->setelan ?? [], $kunci, $bawaan);
    }

    public function simpanSetelan(array $isi): void
    {
        $s = $this->setelan ?? [];
        foreach ($isi as $k => $v) {
            data_set($s, $k, $v);
        }
        $this->update(['setelan' => $s]);
    }

    /** Awal tahun buku yang memuat tanggal ini. */
    public function awalTahunBuku(string|Carbon $tanggal): Carbon
    {
        $t = Carbon::parse($tanggal)->startOfDay();
        $awal = Carbon::create($t->year, $this->bulan_awal, 1)->startOfDay();

        return $awal->gt($t) ? $awal->subYear() : $awal;
    }
}
