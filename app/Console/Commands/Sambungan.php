<?php

namespace App\Console\Commands;

use App\Akuntansi\Konteks;
use App\Models\Perusahaan;
use App\Models\Sambungan as Baris;
use App\Sambungan\Pelaksana;
use Illuminate\Console\Command;
use Throwable;

/** Mengambil data dari sambungan yang aktif dan sudah waktunya. */
class Sambungan extends Command
{
    protected $signature = 'akuntansi:sambungan {--semua : Abaikan jeda}';

    protected $description = 'Ambil mutasi bank dan pesanan toko dari sambungan yang aktif';

    public function handle(): int
    {
        $antre = Konteks::tanpaBatas(fn () => Baris::where('aktif', true)->whereIn('golongan', ['bank', 'toko'])->orderBy('id')->get(['id', 'perusahaan_id']));
        foreach ($antre as $x) {
            Konteks::untuk(Perusahaan::findOrFail($x->perusahaan_id), function () use ($x) {
                $s = Baris::find($x->id);
                if (! $s || (! $this->option('semua') && ! Pelaksana::waktunya($s))) {
                    return;
                }
                try {
                    $this->info("{$s->nama}: ".Pelaksana::sinkron($s));
                } catch (Throwable $e) {
                    $this->error("{$s->nama}: {$e->getMessage()}");
                }
            });
        }

        return self::SUCCESS;
    }
}
