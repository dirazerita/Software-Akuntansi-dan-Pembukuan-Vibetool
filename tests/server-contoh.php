<?php

// Menyiapkan basis data SQLite berisi perusahaan contoh, untuk uji aplikasi HP di GitHub Actions.
// Pemakaian: DB_CONNECTION=sqlite DB_DATABASE=/tmp/contoh.sqlite php tests/server-contoh.php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$f = config('database.connections.sqlite.database');
is_file($f) || touch($f);
Artisan::call('migrate', ['--force' => true]);
$u = App\Models\User::create(['name' => 'Pemilik Contoh', 'email' => 'contoh@contoh.test', 'password' => 'rahasia-123']);
App\Support\DataContoh::buat($u);
App\Akuntansi\Konteks::pakai(App\Models\Perusahaan::first());
App\Models\Pemberitahuan::create(['jenis' => 'uji', 'judul' => 'INV/2026/12/0001 sudah dibuka pelanggan', 'isi' => 'Kedai Senja', 'tautan' => '/dokumen/1']);
echo App\Models\Dokumen::count()." dokumen contoh siap.\n";
