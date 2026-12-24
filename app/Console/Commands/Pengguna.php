<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class Pengguna extends Command
{
    protected $signature = 'akuntansi:pengguna';

    protected $description = 'Daftar email akun di pemasangan ini';

    public function handle(): int
    {
        User::orderBy('id')->pluck('email')->each(fn ($e) => $this->line($e));

        return self::SUCCESS;
    }
}
