<?php

namespace Tests;

use App\Support\Bahasa;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** BAHASA_KUMPUL=berkas mencatat semua teks yang tampil selama uji dan belum ada di kamus bahasa Inggris. */
    protected function setUp(): void
    {
        parent::setUp();
        Bahasa::lupakan();
        getenv('BAHASA_KUMPUL') && Bahasa::kumpulkan();
    }

    protected function tearDown(): void
    {
        if ($f = getenv('BAHASA_KUMPUL')) {
            file_put_contents($f, implode("\n", array_map(fn ($x) => str_replace("\n", '\n', $x), Bahasa::terkumpul()))."\n", FILE_APPEND);
        }
        parent::tearDown();
    }
}
