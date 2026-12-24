<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Salinan utuh berkas SQLite, aman walau aplikasinya sedang dipakai. Dipakai versi Windows. */
class Salin extends Command
{
    protected $signature = 'akuntansi:salin {tujuan}';

    protected $description = 'Salin seluruh basis data SQLite ke satu berkas';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->error('Perintah ini hanya untuk SQLite. Untuk MySQL pakai mysqldump.');

            return self::FAILURE;
        }
        $t = $this->argument('tujuan');
        if (file_exists($t)) {
            $this->error('Berkas tujuannya sudah ada.');

            return self::FAILURE;
        }
        DB::statement('VACUUM INTO ?', [$t]);
        $this->info('Tersalin.');

        return self::SUCCESS;
    }
}
