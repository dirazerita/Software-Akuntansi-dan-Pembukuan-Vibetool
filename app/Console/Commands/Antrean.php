<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Menjalankan antrean sampai habis; cukup untuk hosting bersama tanpa supervisor. */
class Antrean extends Command
{
    protected $signature = 'akuntansi:antrean';

    protected $description = 'Kirim webhook dan pekerjaan lain yang mengantre';

    public function handle(): int
    {
        return $this->call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 5]);
    }
}
