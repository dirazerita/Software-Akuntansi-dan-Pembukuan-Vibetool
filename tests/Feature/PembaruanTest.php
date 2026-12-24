<?php

namespace Tests\Feature;

use App\Akuntansi\Konteks;
use App\Laporan\Laporan;
use App\Models\Perusahaan;
use App\Models\User;
use App\Support\Cadangan;
use App\Support\Pemeriksa;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Memperbarui basis data asli buatan versi 1.0.0. Berkas di tests/bahan dibuat dengan menjalankan kode 1.0.0,
 * jadi jangan disusun ulang memakai kode yang sekarang.
 */
class PembaruanTest extends TestCase
{
    private string $berkas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->berkas = tempnam(sys_get_temp_dir(), 'lama');
        file_put_contents($this->berkas, gzdecode(file_get_contents(base_path('tests/bahan/versi-1.0.0.sqlite.gz'))));
        config(['database.default' => 'lama', 'database.connections.lama' => ['database' => $this->berkas, 'url' => null] + config('database.connections.sqlite')]);
        DB::purge('lama');
    }

    protected function tearDown(): void
    {
        DB::purge('lama');
        @unlink($this->berkas);
        parent::tearDown();
    }

    private function isi(array $kolom): array
    {
        $h = [];
        foreach ($kolom as $t => $k) {
            $h[$t] = DB::table($t)->select($k)->orderBy($k[0])->get()->map(fn ($x) => (array) $x)->all();
        }

        return $h;
    }

    public function test_semua_data_1_0_0_tetap_sama_setelah_diperbarui(): void
    {
        $kolom = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $t) {
            if (! in_array($t, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs'], true)) {
                $kolom[$t] = Schema::getColumnListing($t);
            }
        }
        $this->assertGreaterThan(50, count($kolom));
        $lama = $this->isi($kolom);
        $this->assertCount(281, $lama['jurnal']);
        $this->assertFalse(Schema::hasTable('sambungan'));

        Artisan::call('migrate', ['--force' => true]);

        $this->assertTrue(Schema::hasTable('sambungan'));
        $baru = $this->isi($kolom);
        foreach ($lama as $t => $b) {
            $this->assertSame($b, $baru[$t], "Isi tabel {$t} berubah.");
        }
        // Menjalankannya sekali lagi tidak melakukan apa pun.
        Artisan::call('migrate', ['--force' => true]);
        $this->assertStringContainsString('Nothing to migrate', Artisan::output());

        $u = User::where('email', 'contoh@contoh.test')->first();
        $this->actingAs($u);
        Konteks::pakai(Perusahaan::first());
        foreach (Pemeriksa::jalankan() as $x) {
            $this->assertTrue($x[1], "{$x[0]}: {$x[2]}");
        }
        foreach (['/', '/dokumen/daftar/faktur_jual', '/dokumen/9', '/kontak/2', '/produk/1', '/laporan/neraca', '/sambungan', '/toko', '/pajak/kirim', '/laporan/rakitan', '/pengaturan/perusahaan', '/akun-saya'] as $h) {
            $this->actingAs($u->fresh())->get($h)->assertOk();
        }
        // Masuk dengan sandi lama, dan mencatat transaksi baru.
        auth()->logout();
        $this->post('/masuk', ['email' => 'contoh@contoh.test', 'password' => 'rahasia-123'])->assertRedirect('/');
        Konteks::pakai(Perusahaan::first());
        $n = DB::table('jurnal')->count();
        $kas = \App\Models\Akun::where('tipe', 'kas_bank')->whereDoesntHave('anak')->orderBy('id')->value('id');
        $modal = \App\Models\Akun::where('tipe', 'ekuitas')->whereDoesntHave('anak')->orderBy('id')->value('id');
        $r = $this->postJson('/jurnal', ['tanggal' => today()->toDateString(), 'jenis' => 'umum', 'keterangan' => 'Setelah pembaruan', 'posting' => true, 'baris' => [['akun_id' => $kas, 'debit' => 1000, 'kredit' => 0], ['akun_id' => $modal, 'debit' => 0, 'kredit' => 1000]]]);
        $this->assertTrue($r->isSuccessful(), $r->getContent());
        $this->assertSame($n + 1, DB::table('jurnal')->count());
    }

    public function test_cadangan_1_0_0_bisa_dipulihkan(): void
    {
        Artisan::call('migrate', ['--force' => true]);
        $u = User::where('email', 'contoh@contoh.test')->first();
        $this->actingAs($u);
        $asal = Perusahaan::first();
        $baru = Cadangan::pulihkan(base_path('tests/bahan/cadangan-1.0.0.zip'), $u);
        $this->assertNotSame($asal->id, $baru->id);
        $angka = function (Perusahaan $p) {
            Konteks::pakai($p);
            foreach (Pemeriksa::jalankan() as $x) {
                $this->assertTrue($x[1], "{$x[0]}: {$x[2]}");
            }

            return array_map(fn ($b) => $b['sel'], Laporan::buat('neraca', ['sampai' => '2026-12-24'])->baris);
        };
        $this->assertSame($angka($asal), $angka($baru));
    }

    /** Nomor versi yang sama di semua aplikasi, dan ada catatan rilisnya. */
    public function test_nomor_versi_seragam(): void
    {
        $v = config('app.versi');
        $this->assertSame($v, json_decode(file_get_contents(base_path('desktop/package.json')), true)['version']);
        $this->assertStringContainsString("MARKETING_VERSION = {$v};", file_get_contents(base_path('ios/AkuntansiVibetool.xcodeproj/project.pbxproj')));
        $this->assertFileExists(base_path("docs/rilis/{$v}.md"));
    }
}
