<?php

namespace App\Laporan;

use App\Akuntansi\Konteks;
use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\Dokumen;
use App\Models\DokumenBaris;
use App\Models\Jurnal;
use App\Models\Pembayaran;
use App\Models\Produk;
use App\Support\Ekspor;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Laporan yang disusun pengguna: pilih sumber, kolom, pengelompokan, saringan, dan hitungan sendiri.
 * Susunannya disimpan sebagai JSON; hanya kolom yang terdaftar di sini yang bisa dipakai.
 */
final class Rakitan
{
    public const BATAS = 20000;

    public const OPERATOR = ['berisi' => 'berisi', 'sama' => 'sama dengan', 'beda' => 'tidak sama dengan', 'lebih' => 'lebih dari', 'kurang' => 'kurang dari', 'kosong' => 'kosong', 'isi' => 'tidak kosong'];

    public const HITUNG = ['+' => '+', '-' => '-', '*' => '×', '/' => '÷', '%' => '% dari'];

    /** @return array<string,array{label:string,izin:string,kolom:array<string,array{0:string,1:string}>}> kolom: [judul, tipe] */
    public static function sumber(): array
    {
        $waktu = ['tanggal' => ['Tanggal', 'tanggal'], 'bulan' => ['Bulan', 'teks'], 'tahun' => ['Tahun', 'teks']];
        $dimensi = ['proyek' => ['Proyek', 'teks'], 'departemen' => ['Departemen', 'teks'], 'cabang' => ['Cabang', 'teks']];
        $barang = ['kode_produk' => ['Kode produk', 'teks'], 'produk' => ['Produk', 'teks'], 'kategori' => ['Kategori', 'teks'], 'merek' => ['Merek', 'teks']];
        $kontak = fn (string $l) => ['kontak' => [$l, 'teks'], 'kota' => ['Kota', 'teks'], 'kategori_kontak' => ['Kategori kontak', 'teks']];
        $rinci = $barang + ['uraian' => ['Uraian', 'teks'], 'qty' => ['Jumlah barang', 'qty'], 'satuan' => ['Satuan', 'teks'], 'harga' => ['Harga', 'uang'], 'nilai' => ['Nilai bersih', 'uang'], 'pajak' => ['PPN', 'uang']];

        return [
            'penjualan' => ['label' => 'Penjualan per barang', 'izin' => 'penjualan', 'kolom' => $waktu + ['nomor' => ['Nomor', 'teks'], 'jenis' => ['Jenis', 'teks'], 'status' => ['Status', 'teks']] + $kontak('Pelanggan') + $rinci + ['hpp' => ['Harga pokok', 'uang'], 'laba' => ['Laba kotor', 'uang'], 'sales' => ['Tenaga penjual', 'teks'], 'gudang' => ['Gudang', 'teks']] + $dimensi],
            'pembelian' => ['label' => 'Pembelian dan biaya per baris', 'izin' => 'pembelian', 'kolom' => $waktu + ['nomor' => ['Nomor', 'teks'], 'jenis' => ['Jenis', 'teks'], 'status' => ['Status', 'teks']] + $kontak('Pemasok') + $rinci + ['akun' => ['Akun', 'teks'], 'gudang' => ['Gudang', 'teks']] + $dimensi],
            'faktur' => ['label' => 'Faktur dan tagihan', 'izin' => 'laporan', 'kolom' => $waktu + ['nomor' => ['Nomor', 'teks'], 'jenis' => ['Jenis', 'teks'], 'status' => ['Status', 'teks'], 'jatuh_tempo' => ['Jatuh tempo', 'tanggal'], 'referensi' => ['Referensi', 'teks']] + $kontak('Kontak') + ['dpp' => ['Dasar pajak', 'uang'], 'pajak' => ['PPN', 'uang'], 'total' => ['Total', 'uang'], 'terbayar' => ['Terbayar', 'uang'], 'sisa' => ['Sisa', 'uang'], 'sales' => ['Tenaga penjual', 'teks']] + $dimensi],
            'jurnal' => ['label' => 'Buku besar', 'izin' => 'akuntansi', 'kolom' => $waktu + ['nomor' => ['Nomor jurnal', 'teks'], 'jenis' => ['Jenis', 'teks'], 'kode_akun' => ['Kode akun', 'teks'], 'akun' => ['Akun', 'teks'], 'tipe_akun' => ['Tipe akun', 'teks'], 'uraian' => ['Keterangan', 'teks']] + $kontak('Kontak') + ['debit' => ['Debit', 'uang'], 'kredit' => ['Kredit', 'uang'], 'selisih' => ['Debit dikurangi kredit', 'uang']] + $dimensi],
            'pembayaran' => ['label' => 'Uang masuk dan keluar dari tagihan', 'izin' => 'kas', 'kolom' => $waktu + ['nomor' => ['Nomor', 'teks'], 'arah' => ['Arah', 'teks'], 'metode' => ['Cara bayar', 'teks'], 'akun' => ['Akun kas', 'teks'], 'referensi' => ['Referensi', 'teks']] + $kontak('Kontak') + ['masuk' => ['Masuk', 'uang'], 'keluar' => ['Keluar', 'uang'], 'biaya_admin' => ['Biaya admin', 'uang']]],
            'stok' => ['label' => 'Gerak stok', 'izin' => 'persediaan', 'kolom' => $waktu + ['jenis' => ['Jenis', 'teks']] + $barang + ['gudang' => ['Gudang', 'teks'], 'masuk' => ['Masuk', 'qty'], 'keluar' => ['Keluar', 'qty'], 'nilai' => ['Nilai', 'uang'], 'batch' => ['Batch', 'teks']]],
            'produk' => ['label' => 'Daftar produk', 'izin' => 'persediaan', 'kolom' => $barang + ['jenis' => ['Jenis', 'teks'], 'satuan' => ['Satuan', 'teks'], 'rak' => ['Rak', 'teks'], 'harga_jual' => ['Harga jual', 'uang'], 'harga_beli' => ['Harga beli', 'uang'], 'stok' => ['Stok', 'qty'], 'nilai_stok' => ['Nilai stok', 'uang'], 'stok_minimum' => ['Batas minimum', 'qty']]],
            'kontak' => ['label' => 'Daftar kontak', 'izin' => 'kontak', 'kolom' => ['kode' => ['Kode', 'teks'], 'kontak' => ['Nama', 'teks'], 'kategori_kontak' => ['Kategori', 'teks'], 'kota' => ['Kota', 'teks'], 'telepon' => ['Telepon', 'teks'], 'email' => ['Email', 'teks'], 'piutang' => ['Piutang', 'uang'], 'utang' => ['Utang', 'uang']]],
        ];
    }

    private const TANPA_WAKTU = ['produk', 'kontak'];

    /** Harga satuan dan batas minimum tidak bermakna bila dijumlahkan. */
    private const TIDAK_DIJUMLAH = ['harga', 'harga_jual', 'harga_beli', 'stok_minimum'];

    /** Rapikan susunan dari luar; kolom yang tidak dikenal dibuang. */
    public static function rapikan(mixed $x): array
    {
        $x = is_string($x) ? (json_decode($x, true) ?: []) : (array) $x;
        $sumber = isset(self::sumber()[$x['sumber'] ?? '']) ? $x['sumber'] : 'penjualan';
        $ada = self::sumber()[$sumber]['kolom'];
        $kenal = fn ($l) => array_values(array_unique(array_filter((array) $l, fn ($k) => is_string($k) && isset($ada[$k]))));
        $angka = fn ($k) => is_string($k) && (isset($ada[$k]) && Ekspor::kanan($ada[$k][1]));
        $kolom = $kenal($x['kolom'] ?? []);
        $hitung = [];
        foreach (array_slice((array) ($x['hitung'] ?? []), 0, 5) as $h) {
            if (is_array($h) && $angka($h['a'] ?? null) && ($angka($h['b'] ?? null) || (is_numeric($h['b'] ?? null) && ($h['op'] ?? '') !== '%')) && isset(self::HITUNG[$h['op'] ?? '']) && trim((string) ($h['nama'] ?? '')) !== '') {
                $hitung[] = ['nama' => mb_substr(trim($h['nama']), 0, 60), 'a' => $h['a'], 'op' => $h['op'], 'b' => is_numeric($h['b']) ? (float) $h['b'] : $h['b']];
            }
        }
        $saring = [];
        foreach (array_slice((array) ($x['saring'] ?? []), 0, 10) as $s) {
            if (is_array($s) && is_string($s['k'] ?? null) && isset($ada[$s['k']], self::OPERATOR[$s['op'] ?? ''])) {
                $saring[] = ['k' => $s['k'], 'op' => $s['op'], 'v' => mb_substr(trim((string) ($s['v'] ?? '')), 0, 120)];
            }
        }
        $grup = array_slice($kenal($x['grup'] ?? []), 0, 4);

        return [
            'judul' => mb_substr(trim((string) ($x['judul'] ?? '')), 0, 100), 'sumber' => $sumber, 'kolom' => $kolom ?: array_slice(array_keys($ada), 0, 3),
            'grup' => array_values(array_filter($grup, fn ($k) => ! Ekspor::kanan($ada[$k][1]))), 'hitung' => $hitung, 'saring' => $saring,
            'urut' => is_string($x['urut'] ?? null) && (isset($ada[$x['urut']]) || preg_match('/^h[0-4]$/', $x['urut'])) ? $x['urut'] : null, 'turun' => (bool) ($x['turun'] ?? false),
            'batas' => max(0, min(self::BATAS, (int) ($x['batas'] ?? 0))),
        ];
    }

    public static function izin(array $r): string
    {
        return self::sumber()[$r['sumber']]['izin'];
    }

    public static function buat(array $susunan, Saringan $s): Tabel
    {
        $r = self::rapikan($susunan);
        $info = self::sumber()[$r['sumber']];
        $ada = $info['kolom'];
        $baris = self::ambil($r['sumber'], $s);
        $terpotong = count($baris) > self::BATAS;
        $baris = array_filter(array_slice($baris, 0, self::BATAS), fn ($b) => self::cocok($b, $r['saring'], $ada));

        $jumlah = fn (string $k) => Ekspor::kanan($ada[$k][1]) && ! in_array($k, self::TIDAK_DIJUMLAH, true);
        // Tanpa pengelompokan tiap transaksi tampil sendiri; dengan pengelompokan kolom angka dijumlahkan.
        $kolom = $r['grup'] ? [...$r['grup'], ...array_filter($r['kolom'], fn ($k) => ! in_array($k, $r['grup'], true) && $jumlah($k))] : $r['kolom'];
        $perlu = array_unique([...$kolom, ...array_filter(array_merge(array_column($r['hitung'], 'a'), array_column($r['hitung'], 'b')), 'is_string')]);
        // Perkalian dihitung per transaksi dulu: harga kali jumlah tidak sama dengan jumlah harga kali jumlah barang.
        $kali = array_filter($r['hitung'], fn ($h) => $h['op'] === '*');
        if ($r['grup']) {
            $g = [];
            foreach ($baris as $b) {
                $kunci = implode("\x1f", array_map(fn ($k) => (string) ($b[$k] ?? ''), $r['grup']));
                if (! isset($g[$kunci])) {
                    $g[$kunci] = array_fill_keys($perlu, 0) + array_fill_keys(array_map(fn ($i) => "h{$i}", array_keys($kali)), 0);
                    foreach ($r['grup'] as $k) {
                        $g[$kunci][$k] = $b[$k] ?? null;
                    }
                }
                foreach ($perlu as $k) {
                    if (! in_array($k, $r['grup'], true) && Ekspor::kanan($ada[$k][1])) {
                        $g[$kunci][$k] += (int) ($b[$k] ?? 0);
                    }
                }
                foreach ($kali as $i => $h) {
                    $g[$kunci]["h{$i}"] += self::hitung($b, $h, $ada);
                }
            }
            $baris = $g;
        }
        $baris = array_values($baris);
        foreach ($baris as &$b) {
            foreach ($r['hitung'] as $i => $h) {
                if (! $r['grup'] || $h['op'] !== '*') {
                    $b["h{$i}"] = $r['grup'] && ! self::bisaDijumlah($h) ? null : self::hitung($b, $h, $ada);
                } elseif (! self::bisaDijumlah($h)) {
                    $b["h{$i}"] = null;
                }
            }
        }
        unset($b);
        if ($r['urut']) {
            $k = $r['urut'];
            usort($baris, fn ($a, $b) => ($r['turun'] ? -1 : 1) * (is_string($a[$k] ?? null) || is_string($b[$k] ?? null) ? strnatcasecmp((string) ($a[$k] ?? ''), (string) ($b[$k] ?? '')) : ($a[$k] ?? 0) <=> ($b[$k] ?? 0)));
        } elseif ($r['grup']) {
            usort($baris, function ($a, $b) use ($r) {
                foreach ($r['grup'] as $k) {
                    if ($c = strnatcasecmp((string) $a[$k], (string) $b[$k])) {
                        return $c;
                    }
                }

                return 0;
            });
        }
        $n = count($baris);
        $semua = $baris;
        if ($r['batas']) {
            $baris = array_slice($baris, 0, $r['batas']);
        }

        $t = new Tabel($r['judul'] ?: $info['label'], in_array($r['sumber'], self::TANPA_WAKTU, true) ? 'Keadaan '.today()->translatedFormat('j F Y') : $s->rentang());
        foreach ($kolom as $k) {
            $t->kolom(...$ada[$k]);
        }
        foreach ($r['hitung'] as $h) {
            $t->kolom($h['nama'], self::tipeHitung($h, $ada));
        }
        $sel = fn (array $b) => [...array_map(fn ($k) => $k === 'bulan' && $b[$k] ? Carbon::parse($b[$k].'-01')->translatedFormat('F Y') : ($b[$k] ?? null), $kolom), ...array_map(fn ($i) => $b["h{$i}"], array_keys($r['hitung']))];
        foreach ($baris as $b) {
            $t->baris($sel($b), $r['grup'] ? null : ($b['_url'] ?? null));
        }
        if ($semua && array_filter($kolom, $jumlah)) {
            $j = [];
            foreach ($perlu as $k) {
                $j[$k] = Ekspor::kanan($ada[$k][1]) ? array_sum(array_map(fn ($b) => (int) ($b[$k] ?? 0), $semua)) : null;
            }
            $akhir = [];
            foreach ($kolom as $i => $k) {
                $akhir[] = $jumlah($k) ? $j[$k] : ($i === 0 ? 'Jumlah' : null);
            }
            foreach ($r['hitung'] as $i => $h) {
                $akhir[] = match (true) {
                    ! self::bisaDijumlah($h), in_array($h['op'], ['+', '-'], true) && ! is_string($h['b']) => null, $h['op'] === '*' => array_sum(array_column($semua, "h{$i}")), default => self::hitung($j, $h, $ada),
                };
            }
            $t->total($akhir);
        }
        if ($r['batas'] && $n > $r['batas']) {
            $t->catatan("Menampilkan {$r['batas']} dari {$n} baris. Baris jumlah menghitung semuanya.");
        }
        if ($terpotong) {
            $t->catatan('Datanya lebih dari '.number_format(self::BATAS, 0, ',', '.').' baris, jadi sebagian tidak terhitung. Persempit tanggalnya.');
        }
        if ($r['grup'] && count($r['grup']) === 1 && count($baris) > 1 && ($k = in_array($r['urut'], $kolom, true) && $ada[$r['urut']][1] === 'uang' ? $r['urut'] : collect($kolom)->first(fn ($x) => $ada[$x][1] === 'uang'))) {
            $atas = array_slice($baris, 0, 12);
            $t->grafik = ['jenis' => $r['grup'][0] === 'bulan' ? 'batang' : 'mendatar', 'label' => array_map(fn ($b) => $r['grup'][0] === 'bulan' ? Carbon::parse($b['bulan'].'-01')->translatedFormat('M y') : ((string) $b[$r['grup'][0]] ?: 'Kosong'), $atas), 'seri' => [$ada[$k][0] => array_column($atas, $k)]];
        }

        return $t;
    }

    /** Harga satuan hanya bermakna bila dikalikan jumlah barangnya di tiap transaksi. */
    private static function bisaDijumlah(array $h): bool
    {
        $satuan = fn ($k) => in_array($k, self::TIDAK_DIJUMLAH, true);

        return $h['op'] === '*' ? ! ($satuan($h['a']) && (! is_string($h['b']) || $satuan($h['b']))) : ! $satuan($h['a']) && ! $satuan($h['b']);
    }

    private static function tipeHitung(array $h, array $ada): string
    {
        $a = $ada[$h['a']][1];
        $b = is_string($h['b']) ? $ada[$h['b']][1] : 'angka';

        return match ($h['op']) {
            '%' => 'persen', '/' => $b === 'angka' ? $a : ($a === $b ? 'qty' : 'uang'), '*' => $a === 'uang' || $b === 'uang' ? 'uang' : $a, default => $a,
        };
    }

    /** Uang bulat dalam sen, jumlah barang dan persen dikali 10.000; hasilnya memakai satuan yang sama. */
    private static function hitung(array $b, array $h, array $ada): ?int
    {
        $a = (int) ($b[$h['a']] ?? 0);
        $angka = ! is_string($h['b']);
        $n = $angka ? (int) round($h['b'] * 10000) : (int) ($b[$h['b']] ?? 0);
        $ta = $ada[$h['a']][1];
        $tb = $angka ? 'angka' : $ada[$h['b']][1];

        return match ($h['op']) {
            // Angka tetap ditambahkan dalam satuan kolomnya: rupiah untuk uang, jumlah barang untuk qty.
            '+' => $a + ($angka ? ($ta === 'uang' ? intdiv($n, 100) : $n) : $n), '-' => $a - ($angka ? ($ta === 'uang' ? intdiv($n, 100) : $n) : $n),
            '*' => Uang::kaliBagi($a, $n, $tb === 'uang' ? ($ta === 'uang' ? 100 : 10000) : 10000),
            '/' => $n === 0 ? null : Uang::kaliBagi($a, 10000, $n),
            '%' => $n === 0 ? null : Uang::kaliBagi($a, 1000000, $n),
        };
    }

    private static function cocok(array $b, array $saring, array $ada): bool
    {
        foreach ($saring as $s) {
            $v = $b[$s['k']] ?? null;
            $tipe = $ada[$s['k']][1];
            if (Ekspor::kanan($tipe)) {
                try {
                    $w = Uang::urai($s['v'], $tipe === 'uang' ? 100 : 10000);
                } catch (\InvalidArgumentException) {
                    $w = 0;
                }
                $v = (int) $v;
            } else {
                $v = mb_strtolower((string) $v);
                $w = mb_strtolower($s['v']);
                if ($tipe === 'tanggal' && preg_match('~^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$~', $w, $m)) {
                    $w = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
                }
            }
            $ya = match ($s['op']) {
                'berisi' => $w === '' || str_contains((string) $v, (string) $w), 'sama' => $v === $w, 'beda' => $v !== $w, 'lebih' => $v > $w, 'kurang' => $v < $w,
                'kosong' => $v === '' || $v === 0, 'isi' => $v !== '' && $v !== 0,
            };
            if (! $ya) {
                return false;
            }
        }

        return true;
    }

    private static function dimensi(Builder $q, string $baris, ?string $kepala = null): Builder
    {
        foreach (['proyek', 'departemen'] as $x) {
            $kunci = $kepala ? DB::raw("COALESCE({$baris}.{$x}_id, {$kepala}.{$x}_id)") : "{$baris}.{$x}_id";
            $q->leftJoin($x, "{$x}.id", '=', $kunci)->addSelect("{$x}.nama as {$x}");
        }

        return $q->leftJoin('cabang', 'cabang.id', '=', ($kepala ?? $baris).'.cabang_id')->addSelect('cabang.nama as cabang');
    }

    /** @return array<int,array<string,mixed>> */
    private static function ambil(string $sumber, Saringan $s): array
    {
        $p = Konteks::id();
        $rentang = [$s->dari->toDateString(), $s->sampai->toDateString()];
        $batas = self::BATAS + 1;
        $waktu = fn (array $x) => $x + ['bulan' => substr((string) $x['tanggal'], 0, 7), 'tahun' => substr((string) $x['tanggal'], 0, 4)];
        $kontak = fn (Builder $q, string $kunci) => $q->leftJoin('kontak', 'kontak.id', '=', $kunci)->addSelect('kontak.kota', 'kontak.kategori as kategori_kontak', 'kontak.nama as _kontak');
        $produk = fn (Builder $q, string $kunci) => $q->leftJoin('produk', 'produk.id', '=', $kunci)->leftJoin('kategori_produk', 'kategori_produk.id', '=', 'produk.kategori_id')->addSelect('produk.kode as kode_produk', 'produk.nama as _produk', 'produk.varian as _varian', 'produk.merek', 'kategori_produk.nama as kategori');
        $namaProduk = fn (array $x) => $x['_produk'] === null ? null : $x['_produk'].($x['_varian'] ? ' '.$x['_varian'] : '');
        $labelJenis = fn (string $j) => Dokumen::JENIS[$j]['label'] ?? $j;
        $baris = fn (Builder $q) => array_map(fn ($x) => (array) $x, $q->limit($batas)->get()->all());

        switch ($sumber) {
            case 'penjualan':
            case 'pembelian':
                $jual = $sumber === 'penjualan';
                $q = DB::table('dokumen_baris as b')->join('dokumen as d', 'd.id', '=', 'b.dokumen_id')->where('d.perusahaan_id', $p)->whereIn('d.jenis', $jual ? ['faktur_jual', 'retur_jual'] : ['faktur_beli', 'biaya', 'retur_beli'])->whereIn('d.status', Dokumen::SAH)->whereBetween('d.tanggal', $rentang)
                    ->orderBy('d.tanggal')->orderBy('d.id')->orderBy('b.urutan')
                    ->select('b.id as _id', 'd.id as _dok', 'd.tanggal', 'd.nomor', 'd.jenis as _jenis', 'd.status as _status', 'd.nama_kontak', 'd.kurs', 'b.deskripsi as uraian', 'b.qty as _qty', 'b.konversi', 'b.satuan', 'b.harga as _harga', 'b.dpp', 'b.pajak as _pajak')
                    ->leftJoin('gudang', 'gudang.id', '=', DB::raw('COALESCE(b.gudang_id, d.gudang_id)'))->addSelect('gudang.nama as gudang')
                    ->leftJoin('akun', 'akun.id', '=', 'b.akun_id')->addSelect('akun.kode as _kode_akun', 'akun.nama as _akun')
                    ->leftJoin('kontak as sales', 'sales.id', '=', 'd.sales_id')->addSelect('sales.nama as sales');
                $data = $baris(self::dimensi($produk($kontak($q, 'd.kontak_id'), 'b.produk_id'), 'b', 'd'));
                $hpp = $jual ? collect($data)->pluck('_id')->chunk(500)->reduce(fn ($h, $id) => $h + Dagang::hppBaris(DokumenBaris::with('asalBaris')->whereIn('id', $id)->get()), []) : [];

                return array_map(function ($x) use ($waktu, $namaProduk, $labelJenis, $hpp, $jual) {
                    $f = str_starts_with($x['_jenis'], 'retur') ? -1 : 1;
                    $nilai = $f * Uang::keDasar((int) $x['dpp'], (int) $x['kurs']);
                    $pokok = $hpp[$x['_id']] ?? 0;

                    return $waktu($x) + [
                        'jenis' => $labelJenis($x['_jenis']), 'status' => Dokumen::STATUS[$x['_status']] ?? $x['_status'], 'kontak' => $x['_kontak'] ?? $x['nama_kontak'], 'produk' => $namaProduk($x), 'qty' => $f * Uang::kaliBagi((int) $x['_qty'], (int) $x['konversi'], 10000),
                        'harga' => Uang::keDasar((int) $x['_harga'], (int) $x['kurs']), 'nilai' => $nilai, 'pajak' => $f * Uang::keDasar((int) $x['_pajak'], (int) $x['kurs']), 'akun' => $x['_akun'] ? $x['_kode_akun'].' '.$x['_akun'] : null, '_url' => "/dokumen/{$x['_dok']}",
                    ] + ($jual ? ['hpp' => $pokok, 'laba' => $nilai - $pokok] : []);
                }, $data);

            case 'faktur':
                $q = DB::table('dokumen as d')->where('d.perusahaan_id', $p)->whereIn('d.jenis', ['faktur_jual', 'retur_jual', 'faktur_beli', 'biaya', 'retur_beli'])->whereIn('d.status', Dokumen::SAH)->whereBetween('d.tanggal', $rentang)->orderBy('d.tanggal')->orderBy('d.id')
                    ->select('d.id as _dok', 'd.tanggal', 'd.jatuh_tempo', 'd.nomor', 'd.referensi', 'd.jenis as _jenis', 'd.status as _status', 'd.nama_kontak', 'd.kurs', 'd.dpp as _dpp', 'd.pajak as _pajak', 'd.total_dasar', 'd.terbayar_dasar', 'd.akun_kas_id')
                    ->leftJoin('kontak as sales', 'sales.id', '=', 'd.sales_id')->addSelect('sales.nama as sales');

                return array_map(function ($x) use ($waktu, $labelJenis) {
                    $f = str_starts_with($x['_jenis'], 'retur') ? -1 : 1;
                    $total = $f * (int) $x['total_dasar'];
                    // Faktur yang dibayar langsung tidak punya alokasi pembayaran.
                    $bayar = $x['akun_kas_id'] ? $total : $f * (int) $x['terbayar_dasar'];

                    return $waktu($x) + ['jenis' => $labelJenis($x['_jenis']), 'status' => Dokumen::STATUS[$x['_status']] ?? $x['_status'], 'kontak' => $x['_kontak'] ?? $x['nama_kontak'], 'dpp' => $f * Uang::keDasar((int) $x['_dpp'], (int) $x['kurs']), 'pajak' => $f * Uang::keDasar((int) $x['_pajak'], (int) $x['kurs']), 'total' => $total, 'terbayar' => $bayar, 'sisa' => $total - $bayar, '_url' => "/dokumen/{$x['_dok']}"];
                }, $baris(self::dimensi($kontak($q, 'd.kontak_id'), 'd')));

            case 'jurnal':
                $q = DB::table('jurnal_baris as b')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->join('akun', 'akun.id', '=', 'b.akun_id')->where('b.perusahaan_id', $p)->where('b.posting', true)->whereBetween('b.tanggal', $rentang)->orderBy('b.tanggal')->orderBy('b.id')
                    ->select('b.tanggal', 'j.id as _jurnal', 'j.nomor', 'j.jenis as _jenis', 'akun.kode as kode_akun', 'akun.nama as akun', 'akun.tipe as _tipe', 'b.debit', 'b.kredit')->selectRaw('COALESCE(b.keterangan, j.keterangan) as uraian');

                return array_map(fn ($x) => $waktu($x) + ['jenis' => Jurnal::JENIS[$x['_jenis']] ?? $x['_jenis'], 'tipe_akun' => Akun::TIPE[$x['_tipe']][0] ?? $x['_tipe'], 'kontak' => $x['_kontak'], 'selisih' => $x['debit'] - $x['kredit'], '_url' => "/jurnal/{$x['_jurnal']}"], $baris(self::dimensi($kontak($q, 'b.kontak_id'), 'b')));

            case 'pembayaran':
                $q = DB::table('pembayaran as b')->leftJoin('akun', 'akun.id', '=', 'b.akun_kas_id')->where('b.perusahaan_id', $p)->where('b.status', 'posting')->where('b.metode', '!=', 'nota')->whereBetween('b.tanggal', $rentang)->orderBy('b.tanggal')->orderBy('b.id')
                    ->select('b.id as _id', 'b.tanggal', 'b.nomor', 'b.arah as _arah', 'b.metode as _metode', 'b.referensi', 'b.kurs', 'b.jumlah', 'b.biaya_admin as _admin', 'akun.nama as akun');

                return array_map(function ($x) use ($waktu) {
                    $n = Uang::keDasar((int) $x['jumlah'], (int) $x['kurs']);

                    return $waktu($x) + ['arah' => $x['_arah'] === 'terima' ? 'Masuk' : 'Keluar', 'metode' => Pembayaran::METODE[$x['_metode']] ?? ucfirst($x['_metode']), 'kontak' => $x['_kontak'], 'masuk' => $x['_arah'] === 'terima' ? $n : 0, 'keluar' => $x['_arah'] === 'terima' ? 0 : $n, 'biaya_admin' => Uang::keDasar((int) $x['_admin'], (int) $x['kurs']), '_url' => "/pembayaran/{$x['_id']}"];
                }, $baris($kontak($q, 'b.kontak_id')));

            case 'stok':
                $q = DB::table('stok_mutasi as m')->join('gudang', 'gudang.id', '=', 'm.gudang_id')->where('m.perusahaan_id', $p)->whereBetween('m.tanggal', $rentang)->orderBy('m.tanggal')->orderBy('m.id')->select('m.tanggal', 'm.jenis as _jenis', 'm.qty as _qty', 'm.nilai', 'm.batch', 'm.produk_id as _pid', 'gudang.nama as gudang');

                return array_map(fn ($x) => $waktu($x) + ['jenis' => ucfirst(str_replace('_', ' ', $x['_jenis'])), 'produk' => $namaProduk($x), 'masuk' => max(0, (int) $x['_qty']), 'keluar' => max(0, -(int) $x['_qty']), '_url' => "/produk/{$x['_pid']}"], $baris($produk($q, 'm.produk_id')));

            case 'produk':
                $q = DB::table('produk')->leftJoin('kategori_produk', 'kategori_produk.id', '=', 'produk.kategori_id')->where('produk.perusahaan_id', $p)->where('produk.aktif', true)->orderBy('produk.kode')->select('produk.*', 'kategori_produk.nama as kategori');

                return array_map(fn ($x) => ['kode_produk' => $x['kode'], 'produk' => $x['nama'].($x['varian'] ? ' '.$x['varian'] : ''), 'jenis' => Produk::JENIS[$x['jenis']] ?? ucfirst($x['jenis']), '_url' => "/produk/{$x['id']}"] + $x, $baris($q));

            default:
                $sisa = fn (array $j) => DB::table('dokumen')->where('perusahaan_id', $p)->whereIn('jenis', $j)->whereIn('status', Dokumen::TERBUKA)->whereNotNull('kontak_id')->groupBy('kontak_id')->selectRaw('kontak_id, SUM(total_dasar - terbayar_dasar) s')->pluck('s', 'kontak_id');
                [$pj, $pr, $uj, $ur] = [$sisa(['faktur_jual']), $sisa(['retur_jual']), $sisa(['faktur_beli', 'biaya']), $sisa(['retur_beli'])];

                return array_map(fn ($x) => ['kontak' => $x['nama'], 'kategori_kontak' => $x['kategori'], 'piutang' => (int) ($pj[$x['id']] ?? 0) - (int) ($pr[$x['id']] ?? 0), 'utang' => (int) ($uj[$x['id']] ?? 0) - (int) ($ur[$x['id']] ?? 0), '_url' => "/kontak/{$x['id']}"] + $x, $baris(DB::table('kontak')->where('perusahaan_id', $p)->where('aktif', true)->orderBy('nama')->select('id', 'kode', 'nama', 'kategori', 'kota', 'telepon', 'email')));
        }
    }
}
