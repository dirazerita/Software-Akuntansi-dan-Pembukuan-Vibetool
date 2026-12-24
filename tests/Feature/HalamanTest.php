<?php

namespace Tests\Feature;

use App\Akuntansi\Konteks;
use App\Models\Dokumen;
use App\Models\Perusahaan;
use App\Models\User;
use App\Support\Bahasa;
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
        $this->jelajahi();
    }

    /** Setiap teks tetap di semua halaman harus ada di kamus, dan halamannya tetap bisa dibuka. */
    public function test_semua_halaman_berbahasa_inggris(): void
    {
        $this->u->update(['bahasa' => 'en']);
        Bahasa::kumpulkan();
        $this->jelajahi();
        foreach (['/masuk', '/daftar', '/lupa-sandi'] as $h) {
            $this->withCookie('bahasa', 'en')->post('/keluar');
            $this->withCookie('bahasa', 'en')->get($h);
        }
        // Yang sama di kedua bahasa: nama, singkatan, dan istilah pajak.
        $sama = '/^[\W\d]*$|https?:|^[A-Z]{2,}\b|^(Data|Debit|Batch|Email|Label|Level|Margin|Model|Total|Subtotal|Status|Webhook|WhatsApp|PPh|Portal|Rp|No|Basis|Token|Bank|Barcode|Logo|SKU|FIFO|NPWP|Vibetool\.Id|Dibuat Oleh : Harindra Darmawan\. Powered By|Bahasa Indonesia|English|Normal|Transfer|KB|x)\b|^[,{]|^(Jl\. |Surabaya|Redirecting)/u';
        $kurang = array_values(array_filter(array_map(fn ($x) => str_starts_with($x, 'S|') ? substr($x, 2) : '', Bahasa::terkumpul()), fn ($x) => $x !== '' && ! preg_match($sama, $x)));
        $this->assertSame([], $kurang, implode("\n", $kurang));
    }

    private function jelajahi(): void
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
    }

    /** Setiap formulir dikirim dengan isian seadanya; server tidak boleh galat dan nama isiannya harus dikenal. */
    public function test_semua_formulir_diterima_server(): void
    {
        $halaman = ['/catat', '/kas', '/bayar/massal', '/giro', '/produk/baru', '/produk/1', '/produk/1/ubah', '/anggaran', '/anggaran/1', '/berulang?dokumen=9', '/amortisasi', '/tutup-buku', '/saldo-awal', '/stok/hitung-ulang', '/aset/baru', '/aset/1', '/pinjaman', '/gaji', '/gaji/1', '/karyawan/1', '/absensi', '/kasbon',
            '/pajak', '/peluang', '/kontak/2', '/proyek/1', '/laporan/neraca', '/pengaturan/perusahaan', '/pengaturan/pengguna', '/pengaturan/peran/baru', '/pengaturan/akun-bawaan', '/pengaturan/nomor', '/pengaturan/tarif', '/pengaturan/integrasi', '/akun-saya', '/perusahaan/baru',
            '/gerak-stok/baru/penyesuaian', '/gerak-stok/baru/opname?gudang=1', '/gerak-stok/baru/pindah', '/gerak-stok/baru/nilai', '/gerak-stok/baru/produksi?produk=1&qty=1', '/dokumen/9', '/dokumen/baru/biaya', '/kas/3/mutasi', '/kas/3/rekonsiliasi'];
        // Nomor di atas adalah urutan data contoh; di MySQL nomor awal tiap tabel bisa berbeda.
        $ke = fn (string $tabel, int $n) => \DB::table($tabel)->min('id') + $n - 1;
        $tabel = ['produk' => 'produk', 'anggaran' => 'anggaran', 'aset' => 'aset', 'gaji' => 'penggajian', 'karyawan' => 'karyawan', 'kontak' => 'kontak', 'proyek' => 'proyek', 'dokumen' => 'dokumen', 'kas' => 'akun', 'gudang' => 'gudang'];
        $halaman = preg_replace_callback('~\b('.implode('|', array_keys($tabel)).')([/=])(\d+)~', fn ($m) => $m[1].$m[2].$ke($tabel[$m[1]], (int) $m[3]), $halaman);
        foreach (['kontak', 'gudang', 'kategori', 'level-harga', 'akun', 'pajak', 'kurs', 'cabang', 'departemen', 'proyek', 'karyawan', 'komponen-gaji', 'kolom-kustom', 'persetujuan', 'aturan-bank', 'target'] as $k) {
            $halaman[] = "/data/{$k}/baru";
        }
        foreach (Dokumen::where('jenis', 'faktur_jual')->where('status', 'terbuka')->limit(1)->pluck('id') as $id) {
            $halaman[] = "/bayar/terima?dokumen={$id}";
        }
        $salah = $isian = [];
        $kirim = 0;
        foreach ($halaman as $url) {
            $r = $this->actingAs($this->u->fresh())->get($url);
            $this->assertSame(200, $r->getStatusCode(), $url);
            $d = new \DOMDocument;
            @$d->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());
            $x = new \DOMXPath($d);
            foreach ($x->query('//main//form[translate(@method,"POST","post")="post"]') as $f) {
                $aksi = $f->getAttribute('action');
                $isi = [];
                foreach ($x->query('.//input|.//select|.//textarea', $f) as $i) {
                    $n = $i->getAttribute('name');
                    $t = $i->getAttribute('type');
                    if ($n === '' || $i->hasAttribute('disabled') || $t === 'file' || in_array($t, ['checkbox', 'radio'], true) && ! $i->hasAttribute('checked')) {
                        continue;
                    }
                    $v = $i->nodeName === 'textarea' ? $i->textContent : $i->getAttribute('value');
                    if ($i->nodeName === 'select') {
                        $o = $x->query('.//option[@selected]', $i)->item(0) ?? $x->query('.//option[@value!=""]', $i)->item(0);
                        $v = $o && ($i->hasAttribute('required') || $o->hasAttribute('selected')) ? $o->getAttribute('value') : '';
                    } elseif ($v === '' && ($i->hasAttribute('required') || str_contains($n, 'jumlah') || str_contains($n, 'harga'))) {
                        $v = ['date' => today()->toDateString(), 'email' => 'baru@contoh.test', 'number' => '3', 'url' => 'https://93.184.216.34/x', 'password' => 'rahasia-123'][$t] ?? ($i->hasAttribute('x-angka') || $i->hasAttribute('x-angka.qty') ? '1.000' : 'Isian uji');
                    }
                    $isi[$n] = $v;
                }
                // Pilihan yang bisa dicari diisi lewat JavaScript.
                foreach (['kontak_id' => $ke('kontak', 2), 'akun_id' => $ke('akun', 40), 'akun_lawan_id' => $ke('akun', 3), 'akun_aset_id' => $ke('akun', 20)] as $k => $v) {
                    if (array_key_exists($k, $isi) && $isi[$k] === '') {
                        $isi[$k] = $v;
                    }
                }
                parse_str(http_build_query($isi), $isi);
                \DB::beginTransaction();
                $r = $this->actingAs($this->u->fresh())->from($url)->post($aksi, $isi);
                $kirim++;
                if ($r->getStatusCode() >= 500 || in_array($r->getStatusCode(), [404, 405, 419], true)) {
                    $salah[] = "{$url} -> {$aksi}: {$r->getStatusCode()} {$r->exception?->getMessage()} ".($r->exception ? basename($r->exception->getFile()).':'.$r->exception->getLine() : '');
                } elseif ($e = session('errors')) {
                    $isian[] = "{$url} -> {$aksi}: ".implode(' ', is_array($e) ? array_merge(...array_values($e['default']['messages'] ?? $e)) : $e->all());
                } elseif ($g = session('galat')) {
                    $isian[] = "{$url} -> {$aksi}: {$g}";
                }
                \DB::rollBack();
                session()->flush();
                Konteks::pakai(Perusahaan::first());
            }
        }
        if (getenv('RINCI')) {
            fwrite(STDERR, implode("\n", $isian)."\n");
        }
        $this->assertSame([], $salah, implode("\n", $salah));
        $this->assertGreaterThan(80, $kirim);
    }
}
