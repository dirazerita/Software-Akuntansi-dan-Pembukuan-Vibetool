<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class Sandi extends Command
{
    protected $signature = 'akuntansi:sandi {email}';

    protected $description = 'Buat kata sandi baru untuk satu akun';

    public function handle(): int
    {
        $u = User::where('email', Str::lower($this->argument('email')))->first();
        if (! $u) {
            $this->error('Email itu tidak terdaftar.');

            return self::FAILURE;
        }
        $s = Str::password(14, symbols: false);
        $u->forceFill(['password' => $s, 'pakai_2fa' => false, 'rahasia_2fa' => null, 'aktif' => true, 'remember_token' => Str::random(60)])->save();
        $this->info("Kata sandi baru: {$s}");
        $this->line('Verifikasi dua langkah dimatikan. Ganti sandinya setelah masuk.');

        return self::SUCCESS;
    }
}
