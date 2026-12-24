<?php

namespace Tests\Feature;

use App\Akuntansi\Konteks;
use App\Laporan\Laporan;
use App\Laporan\Rakitan;
use App\Models\Anggota;
use App\Models\Dokumen;
use App\Models\LaporanTersimpan;
use App\Models\Peran;
use App\Models\Perusahaan;
use App\Models\User;
use App\Support\DataContoh;
use App\Support\Ekspor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RakitanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::create(['name' => 'P', 'email' => 'p@contoh.test', 'password' => 'rahasia-123']);
        DataContoh::buat($u);
        Konteks::pakai(Perusahaan::first());
        $this->actingAs($u->fresh());
    }

    private function buat(array $r)
    {
        return Laporan::buat('rakitan', ['dari' => '2026-01-01', 'sampai' => today()->toDateString(), 'rakit' => json_encode($r)]);
    }

    /** Angka penyusun harus sama dengan laporan bawaan yang sudah diuji. */
    public function test_jumlahnya_sama_dengan_laporan_bawaan(): void
    {
        $s = ['dari' => '2026-01-01', 'sampai' => today()->toDateString()];
        $lama = Laporan::buat('jual_produk', $s);
        $baru = $this->buat(['sumber' => 'penjualan', 'grup' => ['kode_produk'], 'kolom' => ['qty', 'nilai', 'hpp', 'laba'], 'saring' => [['k' => 'produk', 'op' => 'isi']], 'hitung' => [['nama' => 'Margin', 'a' => 'laba', 'op' => '%', 'b' => 'nilai']]]);
        $this->assertSame(array_slice(end($lama->baris)['sel'], 1), array_slice(end($baru->baris)['sel'], 1));
        $this->assertGreaterThan(3, count($baru->baris));

        $saldo = $this->buat(['sumber' => 'jurnal', 'grup' => ['akun'], 'kolom' => ['debit', 'kredit', 'selisih']]);
        $akhir = end($saldo->baris)['sel'];
        $this->assertSame($akhir[1], $akhir[2]);
        $this->assertSame(0, $akhir[3]);

        $faktur = $this->buat(['sumber' => 'faktur', 'kolom' => ['nomor', 'sisa'], 'saring' => [['k' => 'jenis', 'op' => 'sama', 'v' => 'faktur penjualan']]]);
        $this->assertSame((int) Dokumen::where('jenis', 'faktur_jual')->whereIn('status', ['terbuka', 'sebagian'])->sum(\DB::raw('total_dasar - terbayar_dasar')), end($faktur->baris)['sel'][1]);
        $beli = $this->buat(['sumber' => 'pembelian', 'grup' => ['bulan'], 'kolom' => ['nilai']]);
        $this->assertSame($this->jumlahDpp(['faktur_beli', 'biaya'], ['retur_beli']), end($beli->baris)['sel'][1]);
        foreach (array_keys(Rakitan::sumber()) as $x) {
            $t = $this->buat(['sumber' => $x, 'kolom' => array_keys(Rakitan::sumber()[$x]['kolom'])]);
            $this->assertFalse($t->kosong(), $x);
            $this->assertStringStartsWith('PK', Ekspor::excel($t));
        }
    }

    private function jumlahDpp(array $tambah, array $kurang): int
    {
        $q = fn ($j) => (int) \DB::table('dokumen_baris as b')->join('dokumen as d', 'd.id', '=', 'b.dokumen_id')->whereIn('d.jenis', $j)->whereIn('d.status', Dokumen::SAH)->sum('b.dpp');

        return $q($tambah) - $q($kurang);
    }

    public function test_hitungan_saringan_dan_batas(): void
    {
        $t = $this->buat(['sumber' => 'produk', 'kolom' => ['kode_produk', 'harga_jual', 'harga_beli'], 'hitung' => [['nama' => 'Naik 10%', 'a' => 'harga_jual', 'op' => '*', 'b' => 1.1], ['nama' => 'Untung', 'a' => 'harga_jual', 'op' => '-', 'b' => 'harga_beli'], ['nama' => 'Kali lipat', 'a' => 'harga_jual', 'op' => '/', 'b' => 'harga_beli']],
            'saring' => [['k' => 'harga_beli', 'op' => 'lebih', 'v' => '1.000']], 'urut' => 'h1', 'turun' => true, 'batas' => 2]);
        [$kode, $jual, $beli, $naik, $untung, $kali] = $t->baris[0]['sel'];
        $this->assertSame([(int) round($jual * 1.1), $jual - $beli, (int) round($jual / $beli * 10000)], [$naik, $untung, $kali]);
        $this->assertCount(2, array_filter($t->baris, fn ($b) => $b['jenis'] === 'rinci'));
        $this->assertStringContainsString('Menampilkan 2 dari', $t->catatan[0]);
        // Harga kali jumlah dihitung per transaksi, lalu dijumlahkan; harga satuan sendiri tidak pernah dijumlahkan.
        $h = [['nama' => 'Harga x jumlah', 'a' => 'harga', 'op' => '*', 'b' => 'qty'], ['nama' => 'Harga dibagi jumlah', 'a' => 'harga', 'op' => '/', 'b' => 'qty'], ['nama' => 'Nilai x 2', 'a' => 'nilai', 'op' => '*', 'b' => 2]];
        $rinci = $this->buat(['sumber' => 'penjualan', 'kolom' => ['nomor', 'nilai'], 'hitung' => $h]);
        $per = array_column(array_filter($rinci->baris, fn ($b) => $b['jenis'] === 'rinci'), 'sel');
        foreach ([$rinci, $this->buat(['sumber' => 'penjualan', 'grup' => ['kontak'], 'kolom' => ['nilai'], 'hitung' => $h])] as $t) {
            $j = end($t->baris)['sel'];
            $this->assertSame([array_sum(array_column($per, 1)), array_sum(array_column($per, 2)), null, 2 * $j[1]], array_slice($j, 1));
        }
        $this->assertNull($t->baris[0]['sel'][3]);
        // Susunan rusak atau berisi nama kolom asing tidak pernah sampai ke basis data.
        $r = Rakitan::rapikan('{"sumber":"users","kolom":["password","nilai; DROP TABLE users"],"grup":[["x"]],"hitung":[{"a":{},"op":"**","b":1}],"saring":["x"],"urut":"id; --"}');
        $this->assertSame(['penjualan', [], [], [], null], [$r['sumber'], $r['grup'], $r['hitung'], $r['saring'], $r['urut']]);
    }

    public function test_halaman_simpan_ubah_dan_izin(): void
    {
        $rakit = json_encode(['judul' => 'Per kota', 'sumber' => 'penjualan', 'grup' => ['kota'], 'kolom' => ['nilai']]);
        $this->get('/laporan/rakitan')->assertOk()->assertSee('Mulai dari contoh');
        $this->get('/laporan/rakitan?rakit='.urlencode($rakit))->assertOk()->assertSee('Per kota');
        foreach (['xlsx', 'csv', 'pdf'] as $u) {
            $this->get("/laporan/rakitan?unduh={$u}&rakit=".urlencode($rakit))->assertOk();
        }
        $this->post('/laporan/rakitan/simpan', ['nama' => 'Kota', 'saringan' => json_encode(['rakit' => $rakit])])->assertSessionHas('pesan');
        Konteks::pakai(Perusahaan::first());
        $l = LaporanTersimpan::first();
        $this->get('/laporan')->assertSee('Kota');
        $this->get('/laporan/rakitan?tersimpan='.$l->id.'&rakit='.urlencode($rakit))->assertSee('Simpan sebagai baru');
        $this->post('/laporan/rakitan/simpan', ['nama' => 'Kota baru', 'timpa' => $l->id, 'saringan' => json_encode(['rakit' => $rakit])])->assertSessionHas('pesan');
        Konteks::pakai(Perusahaan::first());
        $this->assertSame(['Kota baru'], LaporanTersimpan::pluck('nama')->all());
        // Peran gudang hanya boleh menyusun dari data gudang.
        $g = User::create(['name' => 'G', 'email' => 'g@contoh.test', 'password' => 'rahasia-123']);
        $peran = Peran::create(['nama' => 'Gudang', 'izin' => ['persediaan.lihat']]);
        Anggota::create(['perusahaan_id' => Konteks::id(), 'user_id' => $g->id, 'peran_id' => $peran->id]);
        $this->actingAs($g);
        $this->get('/laporan/rakitan?rakit='.urlencode($rakit))->assertForbidden();
        $this->get('/laporan/rakitan?rakit='.urlencode(json_encode(['sumber' => 'stok'])))->assertOk();
    }
}
