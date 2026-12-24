<?php

namespace App\Support;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\Nomor;
use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\Karyawan;
use App\Models\KategoriProduk;
use App\Models\Kontak;
use App\Models\Pajak;
use App\Models\Produk;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Impor dari Excel atau CSV. Satu berkas masuk semua atau tidak sama sekali. */
final class Pengimpor
{
    /** jenis => [label, izin, kolom => [label, wajib, contoh]] */
    public const JENIS = [
        'kontak' => ['Kontak', 'kontak', ['kode' => ['Kode', 0, 'K-001'], 'nama' => ['Nama', 1, 'Toko Maju'], 'jenis' => ['Jenis', 0, 'pelanggan'], 'telepon' => ['Telepon', 0, '081200000000'], 'email' => ['Email', 0, ''], 'alamat' => ['Alamat', 0, 'Jl. Contoh 1'], 'kota' => ['Kota', 0, 'Surabaya'], 'npwp' => ['NPWP', 0, ''], 'nik' => ['NIK', 0, ''], 'termin_hari' => ['Termin hari', 0, '30'], 'batas_kredit' => ['Batas kredit', 0, '0']]],
        'produk' => ['Produk dan jasa', 'persediaan', ['kode' => ['Kode', 0, 'BRG-001'], 'nama' => ['Nama', 1, 'Kopi bubuk 200 g'], 'jenis' => ['Jenis', 0, 'barang'], 'satuan' => ['Satuan', 0, 'pcs'], 'harga_jual' => ['Harga jual', 0, '25000'], 'harga_beli' => ['Harga beli', 0, '18000'], 'kategori' => ['Kategori', 0, 'Minuman'], 'barcode' => ['Barcode', 0, ''], 'stok_minimum' => ['Stok minimum', 0, '10'], 'stok_awal' => ['Stok awal', 0, '50']]],
        'akun' => ['Bagan akun', 'akuntansi', ['kode' => ['Kode', 1, '6400'], 'nama' => ['Nama', 1, 'Beban parkir'], 'tipe' => ['Tipe', 1, 'Beban usaha'], 'induk' => ['Kode induk', 0, '']]],
        'saldo_awal' => ['Saldo awal per akun', 'akuntansi', ['akun' => ['Kode akun', 1, '1001'], 'debit' => ['Debit', 0, '5000000'], 'kredit' => ['Kredit', 0, '0']]],
        'faktur_jual' => ['Faktur penjualan', 'penjualan', ['nomor' => ['Nomor', 1, 'INV-001'], 'tanggal' => ['Tanggal', 1, '24/12/2026'], 'jatuh_tempo' => ['Jatuh tempo', 0, ''], 'kontak' => ['Pelanggan', 1, 'Toko Maju'], 'produk' => ['Kode produk', 0, 'BRG-001'], 'uraian' => ['Uraian', 0, ''], 'qty' => ['Jumlah', 1, '10'], 'harga' => ['Harga', 1, '25000'], 'diskon' => ['Diskon %', 0, '0'], 'pajak' => ['Nama pajak', 0, '']]],
        'faktur_beli' => ['Faktur pembelian', 'pembelian', ['nomor' => ['Nomor', 1, 'BIL-001'], 'tanggal' => ['Tanggal', 1, '24/12/2026'], 'jatuh_tempo' => ['Jatuh tempo', 0, ''], 'kontak' => ['Pemasok', 1, 'CV Sumber'], 'produk' => ['Kode produk', 0, 'BRG-001'], 'uraian' => ['Uraian', 0, ''], 'qty' => ['Jumlah', 1, '10'], 'harga' => ['Harga', 1, '18000'], 'diskon' => ['Diskon %', 0, '0'], 'pajak' => ['Nama pajak', 0, '']]],
        'biaya' => ['Biaya', 'pembelian', ['nomor' => ['Nomor', 1, 'EXP-001'], 'tanggal' => ['Tanggal', 1, '24/12/2026'], 'kontak' => ['Penerima', 0, ''], 'akun' => ['Kode akun', 1, '6210'], 'uraian' => ['Uraian', 0, 'Listrik'], 'jumlah' => ['Jumlah', 1, '350000'], 'kas' => ['Kode kas', 0, '1001']]],
        'jurnal' => ['Jurnal umum', 'akuntansi', ['nomor' => ['Kelompok', 1, '1'], 'tanggal' => ['Tanggal', 1, '24/12/2026'], 'keterangan' => ['Keterangan', 0, 'Koreksi'], 'akun' => ['Kode akun', 1, '1001'], 'debit' => ['Debit', 0, '100000'], 'kredit' => ['Kredit', 0, '0']]],
        'karyawan' => ['Karyawan', 'gaji', ['nip' => ['NIP', 0, 'P001'], 'nama' => ['Nama', 1, 'Budi'], 'nik' => ['NIK', 0, ''], 'npwp' => ['NPWP', 0, ''], 'jabatan' => ['Jabatan', 0, 'Staf'], 'masuk' => ['Mulai kerja', 1, '01/01/2026'], 'ptkp' => ['PTKP', 0, 'TK/0'], 'gaji_pokok' => ['Gaji pokok', 1, '5000000'], 'bank' => ['Bank', 0, ''], 'rekening' => ['Rekening', 0, '']]],
    ];

    /** @return array<int,array<string,mixed>> nomor baris => isi per kolom */
    private static function petakan(string $jenis, array $lembar): array
    {
        $kolom = self::JENIS[$jenis][2];
        $kepala = array_map(fn ($x) => mb_strtolower(trim((string) $x)), array_shift($lembar) ?? []);
        $letak = [];
        foreach ($kolom as $k => [$label, $wajib]) {
            $i = array_search(mb_strtolower($label), $kepala, true);
            $i = $i === false ? array_search($k, $kepala, true) : $i;
            if ($i === false && $wajib) {
                throw new GalatAkuntansi("Kolom \"{$label}\" tidak ada di baris pertama. Unduh templatnya untuk contoh.");
            }
            $letak[$k] = $i;
        }
        $h = [];
        foreach ($lembar as $n => $b) {
            if (! array_filter($b, fn ($x) => $x !== null && $x !== '')) {
                continue;
            }
            $x = array_map(fn ($i) => $i === false ? null : (($b[$i] ?? '') === '' ? null : $b[$i]), $letak);
            foreach ($kolom as $k => [$label, $wajib]) {
                if ($wajib && $x[$k] === null) {
                    throw new GalatAkuntansi('Baris '.($n + 2).": kolom {$label} kosong.");
                }
            }
            $h[$n + 2] = $x;
        }
        if (! $h) {
            throw new GalatAkuntansi('Berkasnya kosong.');
        }

        return $h;
    }

    private static function tgl(mixed $v, int $n): string
    {
        return Lembar::tanggal($v) ?? throw new GalatAkuntansi("Baris {$n}: tanggal \"{$v}\" tidak dikenali.");
    }

    private static function akun(mixed $kode, int $n): Akun
    {
        $a = Akun::where('kode', trim((string) $kode))->first() ?? throw new GalatAkuntansi("Baris {$n}: akun {$kode} tidak ada.");
        if ($a->anak()->exists()) {
            throw new GalatAkuntansi("Baris {$n}: akun {$kode} punya rincian. Pakai salah satu rinciannya.");
        }

        return $a;
    }

    public static function jalankan(string $jenis, string $jalur, string $akhiran): int
    {
        $b = self::petakan($jenis, Lembar::baca($jalur, $akhiran));

        return DB::transaction(function () use ($jenis, $b) {
            try {
                return match ($jenis) {
                    'kontak' => self::kontak($b), 'produk' => self::produk($b), 'akun' => self::akunBaru($b), 'saldo_awal' => self::saldoAwal($b), 'faktur_jual', 'faktur_beli' => self::faktur($jenis, $b), 'biaya' => self::biaya($b), 'jurnal' => self::jurnal($b), 'karyawan' => self::karyawan($b),
                };
            } catch (GalatAkuntansi $e) {
                throw $e;
            } catch (InvalidArgumentException $e) {
                throw new GalatAkuntansi($e->getMessage());
            }
        });
    }

    private static function kontak(array $b): int
    {
        foreach ($b as $x) {
            $j = mb_strtolower((string) $x['jenis']);
            $isi = array_filter(['nama' => (string) $x['nama'], 'telepon' => $x['telepon'], 'email' => $x['email'], 'alamat' => $x['alamat'], 'kota' => $x['kota'], 'npwp' => preg_replace('/\D/', '', (string) $x['npwp']) ?: null, 'nik' => preg_replace('/\D/', '', (string) $x['nik']) ?: null], fn ($v) => $v !== null)
                + ['termin_hari' => (int) $x['termin_hari'], 'batas_kredit' => Uang::urai($x['batas_kredit'])];
            $isi += ['pemasok' => str_contains($j, 'pemasok') || str_contains($j, 'supplier'), 'karyawan' => str_contains($j, 'karyawan'), 'sales' => str_contains($j, 'sales')];
            $isi['pelanggan'] = str_contains($j, 'pelanggan') || ! ($isi['pemasok'] || $isi['karyawan'] || $isi['sales']);
            Kontak::updateOrCreate(['kode' => (string) ($x['kode'] ?? Nomor::berikut('kontak'))], $isi);
        }

        return count($b);
    }

    private static function produk(array $b): int
    {
        $awal = [];
        foreach ($b as $n => $x) {
            $j = mb_strtolower((string) ($x['jenis'] ?? 'barang'));
            if (! isset(Produk::JENIS[$j])) {
                throw new GalatAkuntansi("Baris {$n}: jenis harus salah satu dari ".implode(', ', array_keys(Produk::JENIS)).'.');
            }
            $p = Produk::where('kode', (string) $x['kode'])->first() ?? new Produk(['kode' => (string) ($x['kode'] ?? Nomor::berikut('produk')), 'jenis' => $j]);
            if ($p->exists && $p->jenis !== $j) {
                throw new GalatAkuntansi("Baris {$n}: jenis produk {$p->kode} tidak bisa diganti lewat impor.");
            }
            $p->fill(['nama' => (string) $x['nama'], 'satuan' => $x['satuan'] ?? $p->satuan ?? 'pcs', 'harga_jual' => Uang::urai($x['harga_jual']), 'harga_beli' => Uang::urai($x['harga_beli']), 'barcode' => $x['barcode'] ?? $p->barcode, 'stok_minimum' => Uang::uraiQty($x['stok_minimum']), 'kategori_id' => $x['kategori'] ? KategoriProduk::firstOrCreate(['nama' => (string) $x['kategori']])->id : $p->kategori_id])->save();
            if ($j === 'barang' && ($q = Uang::uraiQty($x['stok_awal'])) > 0) {
                if ($p->stok) {
                    throw new GalatAkuntansi("Baris {$n}: {$p->kode} sudah punya stok. Kosongkan kolom stok awal.");
                }
                $awal[] = ['produk_id' => $p->id, 'qty' => $q, 'nilai' => Uang::kaliQty($p->harga_beli, $q)];
            }
        }
        if ($awal) {
            \App\Akuntansi\MesinGerak::simpan(['jenis' => 'saldo_awal', 'tanggal' => today()->toDateString(), 'keterangan' => 'Stok awal dari impor', 'baris' => $awal]);
        }

        return count($b);
    }

    private static function akunBaru(array $b): int
    {
        $tipe = [];
        foreach (Akun::TIPE as $k => $t) {
            $tipe[mb_strtolower($t[0])] = $tipe[$k] = $k;
        }
        foreach ($b as $n => $x) {
            $t = $tipe[mb_strtolower(trim((string) $x['tipe']))] ?? throw new GalatAkuntansi("Baris {$n}: tipe akun \"{$x['tipe']}\" tidak dikenal.");
            $i = $x['induk'] ? (Akun::where('kode', (string) $x['induk'])->first() ?? throw new GalatAkuntansi("Baris {$n}: akun induk {$x['induk']} tidak ada.")) : null;
            if ($i && ($i->tipe !== $t || \App\Models\JurnalBaris::where('akun_id', $i->id)->exists())) {
                throw new GalatAkuntansi("Baris {$n}: akun induk harus bertipe sama dan belum punya transaksi.");
            }
            $a = Akun::where('kode', (string) $x['kode'])->first();
            if ($a && $a->tipe !== $t) {
                throw new GalatAkuntansi("Baris {$n}: akun {$x['kode']} sudah ada dengan tipe lain.");
            }
            Akun::updateOrCreate(['kode' => (string) $x['kode']], ['nama' => (string) $x['nama'], 'tipe' => $t, 'induk_id' => $i?->id]);
        }

        return count($b);
    }

    private static function saldoAwal(array $b): int
    {
        if (\App\Models\Jurnal::where('jenis', 'saldo_awal')->where('status', 'posting')->whereNull('sumber_type')->exists()) {
            throw new GalatAkuntansi('Saldo awal sudah diisi. Ubah lewat menu Saldo awal.');
        }
        $baris = [];
        foreach ($b as $n => $x) {
            $a = self::akun($x['akun'], $n);
            if (in_array($a->tipe, ['piutang', 'utang', 'persediaan'], true)) {
                throw new GalatAkuntansi("Baris {$n}: saldo {$a->nama} diisi lewat faktur awal atau stok awal supaya rinciannya ikut tercatat.");
            }
            $baris[] = ['akun_id' => $a->id, 'debit' => Uang::urai($x['debit']), 'kredit' => Uang::urai($x['kredit'])];
        }
        $beda = array_sum(array_column($baris, 'debit')) - array_sum(array_column($baris, 'kredit'));
        if ($beda) {
            $baris[] = ['akun_id' => \App\Akuntansi\Peta::id('saldo_awal'), 'debit' => max(0, -$beda), 'kredit' => max(0, $beda)];
        }
        MesinJurnal::tulis(['tanggal' => \App\Akuntansi\Konteks::perusahaan()->awalTahunBuku(today())->subDay()->toDateString(), 'jenis' => 'saldo_awal', 'keterangan' => 'Saldo awal dari impor'], $baris);

        return count($b);
    }

    private static function faktur(string $jenis, array $b): int
    {
        $sisi = $jenis === 'faktur_jual' ? 'pelanggan' : 'pemasok';
        $grup = collect($b)->map(fn ($x, $n) => $x + ['n' => $n])->groupBy(fn ($x) => (string) $x['nomor']);
        foreach ($grup as $nomor => $g) {
            $n = $g[0]['n'];
            $k = Kontak::where('nama', (string) $g[0]['kontak'])->first() ?? Kontak::create(['nama' => (string) $g[0]['kontak'], 'kode' => Nomor::berikut('kontak'), $sisi => true]);
            $baris = $g->map(function ($x) {
                $p = $x['produk'] ? (Produk::where('kode', (string) $x['produk'])->first() ?? throw new GalatAkuntansi("Baris {$x['n']}: produk {$x['produk']} tidak ada.")) : null;
                if (! $p && ! $x['uraian']) {
                    throw new GalatAkuntansi("Baris {$x['n']}: isi kode produk atau uraian.");
                }
                $t = $x['pajak'] ? (Pajak::where('nama', (string) $x['pajak'])->where('pemotongan', false)->first() ?? throw new GalatAkuntansi("Baris {$x['n']}: pajak \"{$x['pajak']}\" tidak ada.")) : null;

                return array_filter(['produk_id' => $p?->id, 'deskripsi' => $x['uraian'] ?? $p?->namaLengkap(), 'pajak_id' => $t?->id], fn ($v) => $v !== null) + ['qty' => Uang::uraiQty($x['qty']), 'harga' => Uang::urai($x['harga']), 'diskon_persen' => Uang::uraiQty($x['diskon'])];
            })->all();
            try {
                MesinDokumen::simpan(['jenis' => $jenis, 'nomor' => (string) $nomor, 'tanggal' => self::tgl($g[0]['tanggal'], $n), 'jatuh_tempo' => $g[0]['jatuh_tempo'] ? self::tgl($g[0]['jatuh_tempo'], $n) : null, 'kontak_id' => $k->id, 'baris' => $baris]);
            } catch (GalatAkuntansi $e) {
                throw new GalatAkuntansi("{$nomor}: {$e->getMessage()}");
            }
        }

        return $grup->count();
    }

    private static function biaya(array $b): int
    {
        $grup = collect($b)->map(fn ($x, $n) => $x + ['n' => $n])->groupBy(fn ($x) => (string) $x['nomor']);
        foreach ($grup as $nomor => $g) {
            $x = $g[0];
            $k = $x['kontak'] ? Kontak::where('nama', (string) $x['kontak'])->first() : null;
            MesinDokumen::simpan(['jenis' => 'biaya', 'nomor' => (string) $nomor, 'tanggal' => self::tgl($x['tanggal'], $x['n']), 'kontak_id' => $k?->id, 'nama_kontak' => $k ? null : $x['kontak'], 'akun_kas_id' => $x['kas'] ? self::akun($x['kas'], $x['n'])->id : null,
                'baris' => $g->map(fn ($y) => ['akun_id' => self::akun($y['akun'], $y['n'])->id, 'deskripsi' => $y['uraian'] ?? '', 'qty' => 10000, 'harga' => Uang::urai($y['jumlah'])])->all()]);
        }

        return $grup->count();
    }

    private static function jurnal(array $b): int
    {
        $grup = collect($b)->map(fn ($x, $n) => $x + ['n' => $n])->groupBy(fn ($x) => (string) $x['nomor']);
        foreach ($grup as $nomor => $g) {
            $baris = $g->map(fn ($x) => ['akun_id' => self::akun($x['akun'], $x['n'])->id, 'debit' => Uang::urai($x['debit']), 'kredit' => Uang::urai($x['kredit'])])->all();
            if (array_sum(array_column($baris, 'debit')) !== array_sum(array_column($baris, 'kredit'))) {
                throw new GalatAkuntansi("Kelompok {$nomor}: debit dan kredit tidak sama.");
            }
            MesinJurnal::tulis(['tanggal' => self::tgl($g[0]['tanggal'], $g[0]['n']), 'jenis' => 'umum', 'keterangan' => (string) $g[0]['keterangan']], $baris);
        }

        return $grup->count();
    }

    private static function karyawan(array $b): int
    {
        foreach ($b as $n => $x) {
            $ptkp = strtoupper((string) ($x['ptkp'] ?? 'TK/0'));
            if (! preg_match('#^(TK|K)/[0-3]$#', $ptkp)) {
                throw new GalatAkuntansi("Baris {$n}: status PTKP \"{$ptkp}\" tidak dikenal.");
            }
            $isi = ['nama' => (string) $x['nama'], 'nik' => preg_replace('/\D/', '', (string) $x['nik']) ?: null, 'npwp' => preg_replace('/\D/', '', (string) $x['npwp']) ?: null, 'jabatan' => $x['jabatan'], 'masuk' => self::tgl($x['masuk'], $n), 'ptkp' => $ptkp, 'gaji_pokok' => Uang::urai($x['gaji_pokok']), 'bank' => $x['bank'], 'rekening' => $x['rekening']];
            $x['nip'] ? Karyawan::updateOrCreate(['nip' => (string) $x['nip']], $isi) : Karyawan::create($isi);
        }

        return count($b);
    }

    public static function templat(string $jenis): string
    {
        $s = (new \PhpOffice\PhpSpreadsheet\Spreadsheet);
        $w = $s->getActiveSheet();
        $i = 1;
        foreach (self::JENIS[$jenis][2] as [$label, $wajib, $contoh]) {
            $c = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i++);
            $w->setCellValueExplicit("{$c}1", $label, 's');
            $w->setCellValueExplicit("{$c}2", $contoh, 's');
            $w->getColumnDimension($c)->setWidth(max(14, mb_strlen($label) + 4));
        }
        if ($jenis === 'jurnal') {
            foreach (['1', '24/12/2026', 'Koreksi', '4100', '0', '100000'] as $k => $v) {
                $w->setCellValueExplicit(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($k + 1).'3', $v, 's');
            }
        }
        $w->getStyle('1:1')->getFont()->setBold(true);
        $f = tempnam(sys_get_temp_dir(), 'tpl');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($s))->save($f);
        $isi = file_get_contents($f);
        unlink($f);

        return $isi;
    }
}
