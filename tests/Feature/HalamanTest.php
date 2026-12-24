<?php

namespace Tests\Feature;

use App\Akuntansi\Konteks;
use App\Laporan\Laporan;
use App\Models\Perusahaan;
use App\Models\User;
use App\Support\DataContoh;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Membuka setiap halaman yang bisa dicapai lewat tautan, dengan perusahaan contoh. */
class HalamanTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    protected function setUp(): void
    {
        parent::setUp();
        $this->u = User::create(['name' => 'Pemilik', 'email' => 'pemilik@contoh.test', 'password' => 'rahasia-123']);
        DataContoh::buat($this->u);
        $this->u->refresh();
        Konteks::pakai(Perusahaan::first());
    }

    public function test_semua_tautan_bisa_dibuka(): void
    {
        $antre = ['/'];
        $sudah = [];
        $pola = [];
        $rusak = [];
        while ($url = array_shift($antre)) {
            if (isset($sudah[$url])) {
                continue;
            }
            $sudah[$url] = true;
            // Halaman sejenis cukup dibuka beberapa kali.
            $jenis = preg_replace(['/\d+/', '/=[^&]*/', '#/(f|p)/\w{40}#'], ['N', '=', '/$1/T'], $url);
            if (str_starts_with($url, '/laporan/')) {
                $jenis = strtok($url, '?').(str_contains($url, 'unduh') ? '?u' : '');
            }
            if (($pola[$jenis] = ($pola[$jenis] ?? 0) + 1) > 2) {
                continue;
            }
            $r = $this->actingAs($this->u->fresh())->get($url);
            if ($r->getStatusCode() >= 400) {
                $rusak[$url] = $r->getStatusCode().' '.($r->exception?->getMessage() ?? '').' @ '.($r->exception ? basename($r->exception->getFile()).':'.$r->exception->getLine() : '');

                continue;
            }
            if (! str_contains((string) $r->headers->get('Content-Type'), 'html') || $r->isRedirection()) {
                continue;
            }
            preg_match_all('/<a[^>]+href="([^"#]*)"/', $r->getContent(), $m);
            foreach ($m[1] as $h) {
                $h = html_entity_decode($h);
                if (str_starts_with($h, '?')) {
                    $h = strtok($url, '?').$h;
                }
                $h = str_replace(url('/'), '', $h);
                if (str_starts_with($h, '/') && ! str_starts_with($h, '//')) {
                    $antre[] = $h;
                }
            }
        }
        $this->assertSame([], $rusak, json_encode($rusak, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $this->assertGreaterThan(200, count($pola));
        fwrite(STDERR, count($pola)." jenis halaman, ".count($sudah)." tautan\n");
    }
}
