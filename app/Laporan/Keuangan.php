<?php

namespace App\Laporan;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinAset;
use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\Anggaran;
use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\Kontak;
use App\Models\Perusahaan;
use App\Models\Pinjaman;
use App\Models\PinjamanAngsuran;
use App\Models\Proyek;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Keuangan
{
    private Collection $akun;

    public function __construct(private Saringan $s)
    {
        $this->akun = Akun::orderBy('kode')->get()->keyBy('id');
    }

    private function url(Akun $a, ?Carbon $dari, Carbon $sampai): string
    {
        return '/laporan/buku_besar?'.http_build_query(array_filter(['akun_id' => $a->id, 'dari' => $dari?->toDateString(), 'sampai' => $sampai->toDateString()] + array_intersect_key($this->s->isi, array_flip(['departemen_id', 'proyek_id', 'cabang_id']))));
    }

    /** Baris akun bertipe tertentu, akun induk jadi judul. Mengembalikan jumlah per kolom. */
    private function kelompok(Tabel $t, string $judul, array $tipe, array $kolom, int $tanda, array $periode, ?callable $saring = null, bool $tampilJumlah = true): array
    {
        $jumlah = array_fill(0, count($kolom), 0);
        $isi = [];
        foreach ($this->akun as $a) {
            if (! in_array($a->tipe, $tipe, true) || ($saring && ! $saring($a))) {
                continue;
            }
            $nilai = array_map(fn ($k) => $tanda * ($k[$a->id] ?? 0), $kolom);
            foreach ($nilai as $i => $n) {
                $jumlah[$i] += $n;
            }
            if (array_filter($nilai) || $this->s->get('nol')) {
                $isi[] = [$a, $nilai];
            }
        }
        if ($isi) {
            $t->judul($judul);
            foreach ($isi as [$a, $nilai]) {
                $t->baris([$a->kode.' '.$a->nama, ...$nilai], $this->url($a, $periode[0], $periode[1]), $a->induk_id ? 2 : 1);
            }
            if ($tampilJumlah) {
                $t->sub(["Jumlah {$this->kecil($judul)}", ...$jumlah]);
            }
        }

        return $jumlah;
    }

    private function kecil(string $s): string
    {
        return mb_strtolower(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    /** Laba rugi bersih (positif = laba) dari saldo akun. */
    private function laba(array $saldo): int
    {
        $n = 0;
        foreach ($saldo as $id => $x) {
            if ($this->akun[$id]->kelompok() === 'laba_rugi') {
                $n -= $x;
            }
        }

        return $n;
    }

    public function neraca(): Tabel
    {
        $p = Konteks::perusahaan();
        $nonlaba = $p->standar === 'nonlaba';
        $t = new Tabel('Laporan posisi keuangan (neraca)', 'Per '.$this->s->sampai->translatedFormat('j F Y'));
        $t->kolom('Akun');
        $kolom = $berjalan = $lalu = [];
        foreach ($this->s->periode() as [$label, $d, $s]) {
            $t->kolom($s->translatedFormat('j M Y'), 'uang');
            $awal = $p->awalTahunBuku($s);
            $k = $this->s->saldo(null, $s);
            $tahunIni = $this->s->saldo($awal, $s, true);
            $berjalan[] = $b = $this->laba($tahunIni);
            // Bila tahun ini sudah ditutup, labanya tetap ditampilkan sebagai laba berjalan, bukan laba ditahan.
            $ditutup = $b - $this->laba($this->s->saldo($awal, $s));
            if ($ditutup && ($ld = $this->akun->firstWhere('peran_sistem', 'laba_ditahan'))) {
                $k[$ld->id] = ($k[$ld->id] ?? 0) + $ditutup;
            }
            // Laba tahun-tahun sebelumnya yang belum dipindah lewat jurnal penutup.
            $lalu[] = $this->laba($k) - $b + $ditutup;
            $kolom[] = $k;
        }
        $per = [null, $this->s->sampai];
        $aset = $this->tambah(
            $this->kelompok($t, 'Kas dan setara kas', ['kas_bank'], $kolom, 1, $per),
            $this->kelompok($t, 'Piutang usaha', ['piutang'], $kolom, 1, $per),
            $this->kelompok($t, 'Persediaan', ['persediaan'], $kolom, 1, $per),
            $this->kelompok($t, 'Aset lancar lain', ['aset_lancar'], $kolom, 1, $per),
        );
        $t->sub(['Jumlah aset lancar', ...$aset]);
        $tetap = $this->tambah(
            $this->kelompok($t, 'Aset tetap', ['aset_tetap', 'akumulasi'], $kolom, 1, $per),
            $this->kelompok($t, 'Aset tidak lancar lain', ['aset_lain'], $kolom, 1, $per),
        );
        $t->total(['Jumlah aset', ...$jumlahAset = $this->tambah($aset, $tetap)]);
        $lancar = $this->tambah(
            $this->kelompok($t, 'Utang usaha', ['utang'], $kolom, -1, $per),
            $this->kelompok($t, 'Kewajiban lancar lain', ['kewajiban_lancar'], $kolom, -1, $per),
        );
        $t->sub(['Jumlah kewajiban lancar', ...$lancar]);
        $kewajiban = $this->tambah($lancar, $this->kelompok($t, 'Kewajiban jangka panjang', ['kewajiban_panjang'], $kolom, -1, $per));
        $t->sub(['Jumlah kewajiban', ...$kewajiban]);
        $modal = $this->kelompok($t, $nonlaba ? 'Aset neto' : 'Ekuitas', ['ekuitas'], $kolom, -1, $per, null, false);
        if (array_filter($lalu)) {
            $t->baris([$nonlaba ? 'Surplus tahun lalu yang belum ditutup' : 'Laba tahun lalu yang belum ditutup', ...$lalu], null, 1);
        }
        $t->baris([$nonlaba ? 'Surplus tahun berjalan' : 'Laba tahun berjalan', ...$berjalan], null, 1);
        $ekuitas = $this->tambah($modal, $lalu, $berjalan);
        $t->sub([$nonlaba ? 'Jumlah aset neto' : 'Jumlah ekuitas', ...$ekuitas]);
        $t->total([$nonlaba ? 'Jumlah kewajiban dan aset neto' : 'Jumlah kewajiban dan ekuitas', ...$sisiKanan = $this->tambah($kewajiban, $ekuitas)]);
        if ($sisiKanan !== $jumlahAset) {
            $t->catatan($this->s->id('departemen_id') || $this->s->id('proyek_id') || $this->s->id('cabang_id')
                ? 'Neraca yang disaring per departemen, proyek, atau cabang tidak selalu seimbang, karena sebagian baris jurnal tidak memakai penanda itu.'
                : 'PERHATIAN: neraca tidak seimbang. Jalankan Pemeriksaan data di menu Pengaturan.');
        }

        return $t;
    }

    private function tambah(array ...$x): array
    {
        return array_map(fn (...$v) => array_sum($v), ...$x);
    }

    public function labaRugi(): Tabel
    {
        $p = Konteks::perusahaan();
        if ($p->standar === 'psak' && $this->s->get('format') !== 'biasa') {
            return $this->labaRugi118();
        }
        $periode = $this->s->periode();
        $t = new Tabel($p->standar === 'nonlaba' ? 'Laporan penghasilan komprehensif' : 'Laporan laba rugi', $this->s->rentang());
        $t->kolom('Akun');
        $kolom = [];
        $kas = $this->s->get('basis') === 'kas';
        foreach ($periode as [$label, $d, $s]) {
            $t->kolom($label, 'uang');
            $kolom[] = $kas ? $this->saldoKas($d, $s) : $this->s->saldo($d, $s, true);
        }
        $this->susunLabaRugi($t, $kolom, [$this->s->dari, $this->s->sampai]);
        if ($kas) {
            $t->catatan('Basis kas: pendapatan dan beban dari faktur diakui sebanding dengan bagian yang sudah dibayar pada periode ini. Hanya untuk pembanding; laporan resmi memakai basis akrual.');
        }

        return $t;
    }

    private function susunLabaRugi(Tabel $t, array $kolom, array $per): array
    {
        $jual = $this->kelompok($t, 'Pendapatan', ['pendapatan'], $kolom, -1, $per);
        $hpp = $this->kelompok($t, 'Beban pokok penjualan', ['hpp'], $kolom, 1, $per);
        $t->sub(['Laba kotor', ...$kotor = array_map(fn ($a, $b) => $a - $b, $jual, $hpp)]);
        $beban = $this->kelompok($t, 'Beban usaha', ['beban'], $kolom, 1, $per);
        $t->sub(['Laba usaha', ...$usaha = array_map(fn ($a, $b) => $a - $b, $kotor, $beban)]);
        $lain = $this->kelompok($t, 'Pendapatan lain', ['pendapatan_lain'], $kolom, -1, $per);
        $bebanLain = $this->kelompok($t, 'Beban lain', ['beban_lain'], $kolom, 1, $per);
        $t->sub(['Laba sebelum pajak', ...$sebelum = array_map(fn ($a, $b, $c) => $a + $b - $c, $usaha, $lain, $bebanLain)]);
        $pajak = $this->kelompok($t, 'Beban pajak penghasilan', ['pajak_penghasilan'], $kolom, 1, $per);
        $t->total(['Laba bersih', ...$bersih = array_map(fn ($a, $b) => $a - $b, $sebelum, $pajak)]);

        return $bersih;
    }

    /** Pengakuan basis kas: jurnal faktur dibagi menurut porsi yang dilunasi di periode. */
    private function saldoKas(Carbon $d, Carbon $s): array
    {
        $laba = Akun::whereIn('tipe', Akun::tipeKelompok('laba_rugi'))->pluck('id');
        $saldo = [];
        $langsung = JurnalBaris::where('posting', true)->whereBetween('jurnal_baris.tanggal', [$d->toDateString(), $s->toDateString()])->whereIn('akun_id', $laba)
            ->whereNotIn('jurnal_id', fn ($q) => $q->select('jurnal.id')->from('jurnal')->join('dokumen', fn ($j) => $j->on('dokumen.id', '=', 'jurnal.sumber_id')->where('jurnal.sumber_type', 'Dokumen'))->whereNull('dokumen.akun_kas_id')->where('jurnal.perusahaan_id', Konteks::id()))
            ->whereNotIn('jurnal_id', fn ($q) => $q->select('id')->from('jurnal')->where('jenis', 'penutup')->where('perusahaan_id', Konteks::id()));
        foreach ($this->s->dimensi($langsung)->groupBy('akun_id')->selectRaw('akun_id, SUM(debit-kredit) s')->pluck('s', 'akun_id') as $id => $n) {
            $saldo[$id] = (int) $n;
        }
        $lunas = DB::table('pembayaran_alokasi as a')->join('pembayaran as p', 'p.id', '=', 'a.pembayaran_id')->join('dokumen as d', 'd.id', '=', 'a.dokumen_id')
            ->where('p.perusahaan_id', Konteks::id())->where('p.status', 'posting')->whereBetween('p.tanggal', [$d->toDateString(), $s->toDateString()])
            ->groupBy('d.id', 'd.total')->selectRaw('d.id, d.total, SUM(a.jumlah) j')->get();
        foreach ($lunas as $l) {
            $q = JurnalBaris::where('posting', true)->whereIn('akun_id', $laba)->whereIn('jurnal_id', fn ($x) => $x->select('id')->from('jurnal')->where('sumber_type', 'Dokumen')->where('sumber_id', $l->id));
            foreach ($this->s->dimensi($q)->groupBy('akun_id')->selectRaw('akun_id, SUM(debit-kredit) s')->pluck('s', 'akun_id') as $id => $n) {
                $saldo[$id] = ($saldo[$id] ?? 0) + Uang::kaliBagi((int) $n, (int) $l->j, max(1, (int) $l->total));
            }
        }

        return $saldo;
    }

    /** Susunan lima kategori PSAK 118. */
    public function labaRugi118(): Tabel
    {
        $t = new Tabel('Laporan laba rugi (PSAK 118)', $this->s->rentang());
        $t->kolom('Akun');
        $kolom = [];
        foreach ($this->s->periode() as [$label, $d, $s]) {
            $t->kolom($label, 'uang');
            $kolom[] = $this->s->saldo($d, $s, true);
        }
        $per = [$this->s->dari, $this->s->sampai];
        $semua = Akun::tipeKelompok('laba_rugi');
        $kat = fn (string $k) => fn (Akun $a) => $a->kategori118() === $k;
        $operasi = $this->kelompok($t, 'Kategori operasi', $semua, $kolom, -1, $per, $kat('operasi'), false);
        $t->sub(['Laba operasi', ...$operasi]);
        $investasi = $this->kelompok($t, 'Kategori investasi', $semua, $kolom, -1, $per, $kat('investasi'), false);
        $t->sub(['Laba sebelum pendanaan dan pajak penghasilan', ...$sebelum = $this->tambah($operasi, $investasi)]);
        $dana = $this->kelompok($t, 'Kategori pendanaan', $semua, $kolom, -1, $per, $kat('pendanaan'), false);
        $pajak = $this->kelompok($t, 'Pajak penghasilan', $semua, $kolom, -1, $per, $kat('pajak'), false);
        $henti = $this->kelompok($t, 'Operasi yang dihentikan', $semua, $kolom, -1, $per, $kat('dihentikan'), false);
        $t->total(['Laba rugi', ...$this->tambah($sebelum, $dana, $pajak, $henti)]);
        $t->catatan('Susunan mengikuti lima kategori PSAK 118 yang berlaku 1 Januari 2027. Kategori tiap akun bisa diubah di Bagan akun. Cocokkan dengan auditor sebelum dipakai sebagai laporan resmi.');

        return $t;
    }

    public function labaRugiBulanan(): Tabel
    {
        $t = new Tabel('Laba rugi per bulan', $this->s->rentang());
        $t->kolom('Akun');
        $kolom = [];
        for ($b = $this->s->dari->copy()->startOfMonth(); $b->lte($this->s->sampai) && count($kolom) < 24; $b->addMonth()) {
            $t->kolom($b->translatedFormat('M y'), 'uang');
            $kolom[] = $this->s->saldo($b->copy()->max($this->s->dari), $b->copy()->endOfMonth()->startOfDay()->min($this->s->sampai), true);
        }
        $bersih = $this->susunLabaRugi($t, $kolom, [$this->s->dari, $this->s->sampai]);
        $t->grafik = ['jenis' => 'batang', 'label' => array_column(array_slice($t->kolom, 1), 0), 'seri' => ['Laba bersih' => $bersih]];

        return $t;
    }

    public function perDimensi(): Tabel
    {
        $jenis = $this->s->get('dimensi', 'departemen');
        $kelas = ['departemen' => \App\Models\Departemen::class, 'proyek' => Proyek::class, 'cabang' => \App\Models\Cabang::class][$jenis] ?? \App\Models\Departemen::class;
        $t = new Tabel("Laba rugi per {$jenis}", $this->s->rentang());
        $t->kolom('Akun');
        $kolom = [];
        $q = fn () => JurnalBaris::where('posting', true)->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()])
            ->whereNotIn('jurnal_id', fn ($s) => $s->select('id')->from('jurnal')->where('jenis', 'penutup')->where('perusahaan_id', Konteks::id()));
        foreach ($kelas::orderBy('nama')->get() as $x) {
            $n = $q()->where("{$jenis}_id", $x->id)->groupBy('akun_id')->selectRaw('akun_id, SUM(debit-kredit) s')->pluck('s', 'akun_id')->map(fn ($v) => (int) $v)->all();
            if ($n) {
                $t->kolom($x->nama, 'uang');
                $kolom[] = $n;
            }
        }
        $t->kolom("Tanpa {$jenis}", 'uang')->kolom('Jumlah', 'uang');
        $kolom[] = $q()->whereNull("{$jenis}_id")->groupBy('akun_id')->selectRaw('akun_id, SUM(debit-kredit) s')->pluck('s', 'akun_id')->map(fn ($v) => (int) $v)->all();
        $kolom[] = $this->s->saldo($this->s->dari, $this->s->sampai, true);
        $this->susunLabaRugi($t, $kolom, [$this->s->dari, $this->s->sampai]);

        return $t;
    }

    public function arusKas(): Tabel
    {
        $t = new Tabel('Laporan arus kas', $this->s->rentang().', metode tidak langsung');
        $t->kolom('Uraian');
        $kolom = [];
        foreach ($this->s->periode() as [$label, $d, $s]) {
            $t->kolom($label, 'uang');
            $gerak = $this->s->saldo($d, $s, true);
            $akumulasi = array_keys(array_filter($this->akun->all(), fn ($a) => $a->tipe === 'akumulasi'));
            $kolom[] = [
                'gerak' => $gerak, 'laba' => $this->laba($gerak), 'laba_aset' => -array_sum(array_map(fn ($a) => $a->peran_sistem === 'laba_aset' ? ($gerak[$a->id] ?? 0) : 0, $this->akun->all())),
                'susut' => (int) $this->s->dimensi(JurnalBaris::where('posting', true)->whereIn('akun_id', $akumulasi)->whereBetween('tanggal', [$d->toDateString(), $s->toDateString()]))->sum('kredit'),
                'lepas' => (int) $this->s->dimensi(JurnalBaris::where('posting', true)->whereIn('akun_id', $akumulasi)->whereBetween('tanggal', [$d->toDateString(), $s->toDateString()]))->sum('debit'),
                'awal' => $this->kas($this->s->saldo(null, $d->copy()->subDay())), 'akhir' => $this->kas($this->s->saldo(null, $s)),
            ];
        }
        $ambil = fn (string $k) => array_column($kolom, $k);
        $gerak = $ambil('gerak');
        $per = [$this->s->dari, $this->s->sampai];
        $kelas = fn (string $k) => fn (Akun $a) => $a->arusKas() === $k && $a->kelompok() !== 'laba_rugi' && ! in_array($a->tipe, ['kas_bank', 'akumulasi'], true);
        $neraca = array_merge(Akun::tipeKelompok('aset'), Akun::tipeKelompok('kewajiban'), Akun::tipeKelompok('ekuitas'));

        $t->judul('Arus kas dari aktivitas operasi');
        $t->baris(['Laba bersih', ...$ambil('laba')], null, 1);
        $t->baris(['Penyusutan', ...$ambil('susut')], null, 1);
        $t->baris(['Laba rugi pelepasan aset', ...array_map(fn ($x) => -$x, $ambil('laba_aset'))], null, 1);
        $op = $this->tambah($ambil('laba'), $ambil('susut'), array_map(fn ($x) => -$x, $ambil('laba_aset')), $this->rinciArus($t, $neraca, $gerak, $per, $kelas('operasi')));
        $t->sub(['Kas bersih dari aktivitas operasi', ...$op]);
        $t->judul('Arus kas dari aktivitas investasi');
        $lepas = array_map(fn ($k) => $k['laba_aset'] - $k['lepas'], $kolom);
        if (array_filter($lepas)) {
            $t->baris(['Laba rugi dan akumulasi penyusutan aset yang dilepas', ...$lepas], null, 1);
        }
        $inv = $this->tambah($lepas, $this->rinciArus($t, $neraca, $gerak, $per, $kelas('investasi')));
        $t->sub(['Kas bersih dari aktivitas investasi', ...$inv]);
        $t->judul('Arus kas dari aktivitas pendanaan');
        $dana = $this->rinciArus($t, $neraca, $gerak, $per, $kelas('pendanaan'));
        $t->sub(['Kas bersih dari aktivitas pendanaan', ...$dana]);
        $t->sub(['Kenaikan (penurunan) kas', ...$naik = $this->tambah($op, $inv, $dana)]);
        $t->baris(['Kas awal periode', ...$ambil('awal')], null, 1);
        $t->total(['Kas akhir periode', ...$ambil('akhir')]);
        foreach ($kolom as $i => $k) {
            if ($k['awal'] + $naik[$i] !== $k['akhir']) {
                $t->catatan('PERHATIAN: arus kas tidak cocok dengan perubahan saldo kas. Selisih '.Uang::rp($k['akhir'] - $k['awal'] - $naik[$i]).'.');
            }
        }

        return $t;
    }

    private function kas(array $saldo): int
    {
        $n = 0;
        foreach ($saldo as $id => $x) {
            $n += $this->akun[$id]->tipe === 'kas_bank' ? $x : 0;
        }

        return $n;
    }

    private function rinciArus(Tabel $t, array $tipe, array $kolom, array $per, callable $saring): array
    {
        $jumlah = array_fill(0, count($kolom), 0);
        foreach ($this->akun as $a) {
            if (! in_array($a->tipe, $tipe, true) || ! $saring($a)) {
                continue;
            }
            $n = array_map(fn ($k) => -($k[$a->id] ?? 0), $kolom);
            $jumlah = $this->tambah($jumlah, $n);
            if (array_filter($n)) {
                $t->baris(['Perubahan '.$this->kecil($a->nama), ...$n], $this->url($a, ...$per), 1);
            }
        }

        return $jumlah;
    }

    public function arusKasLangsung(): Tabel
    {
        $t = new Tabel('Laporan arus kas', $this->s->rentang().', metode langsung');
        $t->kolom('Uraian')->kolom('Masuk', 'uang')->kolom('Keluar', 'uang')->kolom('Bersih', 'uang');
        $idKas = $this->akun->where('tipe', 'kas_bank')->keys();
        $jurnalKas = JurnalBaris::where('posting', true)->whereIn('akun_id', $idKas)->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()])->distinct()->select('jurnal_id');
        $lawan = $this->s->dimensi(JurnalBaris::whereIn('jurnal_id', $jurnalKas)->whereNotIn('akun_id', $idKas))->groupBy('akun_id')->selectRaw('akun_id, SUM(debit) d, SUM(kredit) k')->get();
        $label = function (Akun $a): array {
            return match (true) {
                in_array($a->peran_sistem, ['piutang', 'uang_muka_jual', 'piutang_giro', 'ppn_keluaran', 'pendapatan_dimuka'], true) || $a->tipe === 'pendapatan' => ['operasi', 'Penerimaan dari pelanggan'],
                in_array($a->peran_sistem, ['utang', 'uang_muka_beli', 'utang_giro', 'ppn_masukan'], true) || in_array($a->tipe, ['hpp', 'persediaan'], true) => ['operasi', 'Pembayaran kepada pemasok'],
                in_array($a->peran_sistem, ['utang_gaji', 'beban_gaji', 'beban_tunjangan', 'utang_bpjs', 'piutang_karyawan'], true) => ['operasi', 'Pembayaran kepada karyawan'],
                str_starts_with((string) $a->peran_sistem, 'utang_p') || in_array($a->peran_sistem, ['pph25', 'pph_dimuka', 'beban_pajak'], true) => ['operasi', 'Pembayaran pajak'],
                $a->tipe === 'beban' => ['operasi', 'Pembayaran beban usaha'],
                in_array($a->tipe, ['aset_tetap', 'aset_lain', 'akumulasi'], true) || $a->peran_sistem === 'laba_aset' => ['investasi', 'Pembelian dan penjualan aset'],
                $a->tipe === 'kewajiban_panjang' => ['pendanaan', 'Pinjaman diterima dan dibayar'],
                $a->tipe === 'ekuitas' => ['pendanaan', 'Setoran dan pengambilan pemilik'],
                default => ['operasi', 'Penerimaan dan pembayaran lain'],
            };
        };
        $isi = [];
        foreach ($lawan as $l) {
            [$k, $n] = $label($this->akun[$l->akun_id]);
            $isi[$k][$n][0] = ($isi[$k][$n][0] ?? 0) + (int) $l->k;
            $isi[$k][$n][1] = ($isi[$k][$n][1] ?? 0) + (int) $l->d;
        }
        $semua = 0;
        foreach (['operasi', 'investasi', 'pendanaan'] as $k) {
            $t->judul("Aktivitas {$k}");
            $j = [0, 0];
            foreach ($isi[$k] ?? [] as $n => [$m, $b]) {
                $t->baris([$n, $m, -$b, $m - $b], null, 1);
                $j = [$j[0] + $m, $j[1] + $b];
            }
            $t->sub(["Kas bersih dari aktivitas {$k}", $j[0], -$j[1], $j[0] - $j[1]]);
            $semua += $j[0] - $j[1];
        }
        $awal = $this->kas($this->s->saldo(null, $this->s->dari->copy()->subDay()));
        $t->baris(['Kas awal periode', null, null, $awal], null, 1);
        $t->total(['Kas akhir periode', null, null, $awal + $semua]);

        return $t;
    }

    public function perubahanEkuitas(): Tabel
    {
        $p = Konteks::perusahaan();
        $t = new Tabel($p->standar === 'nonlaba' ? 'Laporan perubahan aset neto' : 'Laporan perubahan ekuitas', $this->s->rentang());
        $t->kolom('Komponen')->kolom('Saldo awal', 'uang')->kolom('Penambahan', 'uang')->kolom('Pengurangan', 'uang')->kolom('Laba periode', 'uang')->kolom('Saldo akhir', 'uang');
        $sebelum = $this->s->saldo(null, $this->s->dari->copy()->subDay());
        $gerak = $this->s->dimensi(JurnalBaris::where('posting', true)->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()])
            ->whereNotIn('jurnal_id', fn ($q) => $q->select('id')->from('jurnal')->where('jenis', 'penutup')->where('perusahaan_id', Konteks::id())))
            ->groupBy('akun_id')->selectRaw('akun_id, SUM(debit) d, SUM(kredit) k')->get()->keyBy('akun_id');
        $jml = [0, 0, 0, 0, 0];
        $isi = function (string $nama, array $n) use ($t, &$jml) {
            if (array_filter($n)) {
                $t->baris([$nama, ...$n], null, 1);
                $jml = $this->tambah($jml, $n);
            }
        };
        foreach ($this->akun->where('tipe', 'ekuitas') as $a) {
            $awal = -($sebelum[$a->id] ?? 0);
            $k = (int) ($gerak[$a->id]->k ?? 0);
            $d = (int) ($gerak[$a->id]->d ?? 0);
            $isi($a->nama, [$awal, $k, -$d, 0, $awal + $k - $d]);
        }
        $lalu = $this->laba($sebelum);
        $kini = $this->laba($this->s->saldo($this->s->dari, $this->s->sampai, true));
        $isi('Laba yang belum ditutup', [$lalu, 0, 0, $kini, $lalu + $kini]);
        $t->total(['Jumlah', ...$jml]);

        return $t;
    }

    public function neracaSaldo(): Tabel
    {
        $t = new Tabel('Neraca saldo', $this->s->rentang());
        foreach (['Akun' => 'teks', 'Awal debit' => 'uang', 'Awal kredit' => 'uang', 'Debit' => 'uang', 'Kredit' => 'uang', 'Akhir debit' => 'uang', 'Akhir kredit' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $awal = $this->s->saldo(null, $this->s->dari->copy()->subDay());
        $gerak = $this->s->dimensi(JurnalBaris::where('posting', true)->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()]))
            ->groupBy('akun_id')->selectRaw('akun_id, SUM(debit) d, SUM(kredit) k')->get()->keyBy('akun_id');
        $j = array_fill(0, 6, 0);
        foreach ($this->akun as $a) {
            $x = $awal[$a->id] ?? 0;
            $d = (int) ($gerak[$a->id]->d ?? 0);
            $k = (int) ($gerak[$a->id]->k ?? 0);
            $z = $x + $d - $k;
            $sel = [max($x, 0), max(-$x, 0), $d, $k, max($z, 0), max(-$z, 0)];
            if (array_filter($sel)) {
                $t->baris([$a->kode.' '.$a->nama, ...$sel], $this->url($a, $this->s->dari, $this->s->sampai), $a->induk_id ? 1 : 0);
                $j = $this->tambah($j, $sel);
            }
        }
        $t->total(['Jumlah', ...$j]);

        return $t;
    }

    public function bukuBesar(): Tabel
    {
        $t = new Tabel('Buku besar', $this->s->rentang());
        foreach (['Tanggal' => 'tanggal', 'Nomor' => 'teks', 'Keterangan' => 'teks', 'Kontak' => 'teks', 'Debit' => 'uang', 'Kredit' => 'uang', 'Saldo' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $awal = $this->s->saldo(null, $this->s->dari->copy()->subDay());
        $pilih = $this->s->id('akun_id');
        $daftar = $pilih ? $this->akun->filter(fn ($a) => $a->id === $pilih || $a->induk_id === $pilih) : $this->akun;
        $baris = $this->s->dimensi(JurnalBaris::with('jurnal', 'kontak')->where('posting', true)->whereIn('akun_id', $daftar->keys())
            ->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()]))->when($this->s->id('kontak_id'), fn ($q, $k) => $q->where('kontak_id', $k))
            ->orderBy('tanggal')->orderBy('id')->limit(20000)->get()->groupBy('akun_id');
        foreach ($daftar as $a) {
            $s = $awal[$a->id] ?? 0;
            $isi = $baris[$a->id] ?? collect();
            if (! $s && $isi->isEmpty()) {
                continue;
            }
            $f = $a->normalDebit() ? 1 : -1;
            $t->judul($a->kode.' '.$a->nama);
            $t->baris([null, null, 'Saldo awal', null, null, null, $f * $s], null, 1);
            $d = $k = 0;
            foreach ($isi as $b) {
                $s += $b->debit - $b->kredit;
                $d += $b->debit;
                $k += $b->kredit;
                $t->baris([$b->tanggal->toDateString(), $b->jurnal->nomor, $b->keterangan ?: $b->jurnal->keterangan, $b->kontak?->nama, $b->debit ?: null, $b->kredit ?: null, $f * $s], "/jurnal/{$b->jurnal_id}", 1);
            }
            $t->sub([null, null, 'Saldo akhir', null, $d, $k, $f * $s]);
        }

        return $t;
    }

    public function jurnal(): Tabel
    {
        $t = new Tabel('Daftar jurnal', $this->s->rentang());
        foreach (['Tanggal' => 'tanggal', 'Akun' => 'teks', 'Keterangan' => 'teks', 'Debit' => 'uang', 'Kredit' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $d = $k = 0;
        foreach (Jurnal::with('baris')->where('status', 'posting')->when($this->s->get('jenis'), fn ($q, $j) => $q->where('jenis', $j))
            ->whereBetween('tanggal', [$this->s->dari->toDateString(), $this->s->sampai->toDateString()])->orderBy('tanggal')->orderBy('id')->limit(5000)->get() as $j) {
            $t->baris([$j->tanggal->toDateString(), $j->nomor, $j->keterangan, null, null], "/jurnal/{$j->id}", 0, 'judul');
            foreach ($j->baris as $b) {
                $a = $this->akun[$b->akun_id];
                $t->baris([null, ($b->kredit ? '    ' : '').$a->kode.' '.$a->nama, $b->keterangan, $b->debit ?: null, $b->kredit ?: null], null, 1);
                $d += $b->debit;
                $k += $b->kredit;
            }
        }
        $t->total(['Jumlah', null, null, $d, $k]);

        return $t;
    }

    public function rasio(): Tabel
    {
        $t = new Tabel('Rasio keuangan', 'Per '.$this->s->sampai->translatedFormat('j F Y'));
        $t->kolom('Rasio');
        $per = $this->s->periode();
        $hit = [];
        foreach ($per as [$label, $d, $s]) {
            $t->kolom($label, 'teks');
            $n = $this->s->saldo(null, $s);
            $g = $this->s->saldo($d, $s, true);
            $j = fn (array $x, array $tipe, int $f = 1) => $f * array_sum(array_map(fn ($a) => in_array($a->tipe, $tipe, true) ? ($x[$a->id] ?? 0) : 0, $this->akun->all()));
            $hari = $d->diffInDays($s) + 1;
            $hit[] = [
                'lancar' => $j($n, ['kas_bank', 'piutang', 'persediaan', 'aset_lancar']), 'utangLancar' => $j($n, ['utang', 'kewajiban_lancar'], -1), 'kas' => $j($n, ['kas_bank']), 'stok' => $j($n, ['persediaan']),
                'piutang' => $j($n, ['piutang']), 'utang' => $j($n, ['utang'], -1), 'aset' => $j($n, Akun::tipeKelompok('aset')), 'kewajiban' => $j($n, Akun::tipeKelompok('kewajiban'), -1),
                'jual' => $j($g, ['pendapatan'], -1), 'hpp' => $j($g, ['hpp']), 'beban' => $j($g, ['beban']), 'laba' => $this->laba($g), 'bunga' => $j($g, ['beban_lain']), 'hari' => $hari,
            ];
        }
        $bagi = fn ($a, $b, $f = 1) => $b ? $a / $b * $f : null;
        $kali = fn ($x) => $x === null ? '-' : number_format($x, 2, ',', '.').' kali';
        $persen = fn ($x) => $x === null ? '-' : number_format($x * 100, 1, ',', '.').'%';
        $hari = fn ($x) => $x === null ? '-' : number_format($x, 0, ',', '.').' hari';
        $isi = fn (string $n, callable $f) => $t->baris([$n, ...array_map($f, $hit)], null, 1);
        $t->judul('Likuiditas');
        $isi('Rasio lancar (aset lancar / kewajiban lancar)', fn ($h) => $kali($bagi($h['lancar'], $h['utangLancar'])));
        $isi('Rasio cepat (tanpa persediaan)', fn ($h) => $kali($bagi($h['lancar'] - $h['stok'], $h['utangLancar'])));
        $isi('Rasio kas', fn ($h) => $kali($bagi($h['kas'], $h['utangLancar'])));
        $t->judul('Laba');
        $isi('Margin kotor', fn ($h) => $persen($bagi($h['jual'] - $h['hpp'], $h['jual'])));
        $isi('Margin bersih', fn ($h) => $persen($bagi($h['laba'], $h['jual'])));
        $isi('Laba terhadap aset, disetahunkan', fn ($h) => $persen($bagi($h['laba'] * 365 / $h['hari'], $h['aset'])));
        $isi('Laba terhadap ekuitas, disetahunkan', fn ($h) => $persen($bagi($h['laba'] * 365 / $h['hari'], $h['aset'] - $h['kewajiban'])));
        $t->judul('Perputaran');
        $isi('Lama piutang tertagih', fn ($h) => $hari($bagi($h['piutang'] * $h['hari'], $h['jual'])));
        $isi('Lama utang dibayar', fn ($h) => $hari($bagi($h['utang'] * $h['hari'], $h['hpp'])));
        $isi('Lama persediaan terjual', fn ($h) => $hari($bagi($h['stok'] * $h['hari'], $h['hpp'])));
        $t->judul('Utang');
        $isi('Kewajiban terhadap aset', fn ($h) => $persen($bagi($h['kewajiban'], $h['aset'])));
        $isi('Kewajiban terhadap ekuitas', fn ($h) => $kali($bagi($h['kewajiban'], $h['aset'] - $h['kewajiban'])));
        $t->judul('Titik impas');
        $isi('Penjualan minimal agar tidak rugi', function ($h) use ($bagi) {
            $margin = $bagi($h['jual'] - $h['hpp'], $h['jual']);

            return $margin > 0 ? Uang::rp((int) round(($h['beban'] + $h['bunga']) / $margin)) : '-';
        });

        return $t;
    }

    public function anggaran(): Tabel
    {
        $t = new Tabel('Anggaran dan realisasi', $this->s->rentang());
        $t->kolom('Akun')->kolom('Anggaran', 'uang')->kolom('Realisasi', 'uang')->kolom('Selisih', 'uang')->kolom('Terpakai', 'persen');
        $a = $this->s->id('anggaran_id') ? Anggaran::find($this->s->id('anggaran_id')) : Anggaran::where('aktif', true)->where('tahun', $this->s->sampai->year)->first();
        if (! $a) {
            return $t->catatan('Belum ada anggaran untuk tahun ini. Buat di Akuntansi, Anggaran.');
        }
        $s = new Saringan(['departemen_id' => $a->departemen_id, 'proyek_id' => $a->proyek_id] + $this->s->isi);
        $nyata = $s->saldo($s->dari, $s->sampai, true);
        $rencana = $a->baris()->whereBetween('bulan', [$s->dari->year < $a->tahun ? 1 : $s->dari->month, $s->sampai->year > $a->tahun ? 12 : $s->sampai->month])->groupBy('akun_id')->selectRaw('akun_id, SUM(jumlah) j')->pluck('j', 'akun_id');
        $t->sub .= ', '.$a->nama;
        $laba = [0, 0];
        foreach (['pendapatan' => 'Pendapatan', 'hpp' => 'Beban pokok penjualan', 'beban' => 'Beban usaha', 'pendapatan_lain' => 'Pendapatan lain', 'beban_lain' => 'Beban lain', 'pajak_penghasilan' => 'Pajak penghasilan'] as $tipe => $judul) {
            $f = in_array($tipe, ['pendapatan', 'pendapatan_lain'], true) ? -1 : 1;
            $j = [0, 0];
            $isi = [];
            foreach ($this->akun->where('tipe', $tipe) as $x) {
                $r = (int) ($rencana[$x->id] ?? 0);
                $n = $f * ($nyata[$x->id] ?? 0);
                if ($r || $n) {
                    $isi[] = [$x, $r, $n];
                    $j = [$j[0] + $r, $j[1] + $n];
                }
            }
            if ($isi) {
                $t->judul($judul);
                foreach ($isi as [$x, $r, $n]) {
                    $t->baris([$x->kode.' '.$x->nama, $r, $n, $r - $n, $r ? Uang::kaliBagi($n, 1000000, $r) : null], $this->url($x, $s->dari, $s->sampai), 1);
                }
                $t->sub(["Jumlah {$this->kecil($judul)}", $j[0], $j[1], $j[0] - $j[1], $j[0] ? Uang::kaliBagi($j[1], 1000000, $j[0]) : null]);
            }
            $laba = [$laba[0] - $f * $j[0], $laba[1] - $f * $j[1]];
        }
        $t->total(['Laba bersih', $laba[0], $laba[1], $laba[0] - $laba[1], null]);

        return $t;
    }

    /** Perkiraan kas dari faktur terbuka, angsuran, dan transaksi berulang. */
    public function proyeksiKas(): Tabel
    {
        $t = new Tabel('Proyeksi arus kas', '12 minggu mulai '.today()->translatedFormat('j F Y'));
        $t->kolom('Minggu')->kolom('Tagihan masuk', 'uang')->kolom('Tagihan keluar', 'uang')->kolom('Angsuran dan rutin', 'uang')->kolom('Perkiraan saldo', 'uang');
        $saldo = $this->kas($this->s->saldo(null, today()));
        $t->baris(['Saldo hari ini', null, null, null, $saldo], null, 0, 'sub');
        $buka = fn (array $j) => Dokumen::whereIn('jenis', $j)->whereIn('status', Dokumen::TERBUKA)->get(['jatuh_tempo', 'total_dasar', 'terbayar_dasar']);
        $masuk = $buka(['faktur_jual']);
        $keluar = $buka(['faktur_beli', 'biaya']);
        $angsur = PinjamanAngsuran::with('pinjaman')->whereNull('dibayar_pada')->whereIn('pinjaman_id', Pinjaman::pluck('id'))->get();
        $rutin = \App\Models\Berulang::where('aktif', true)->get();
        $label = $garis = [];
        for ($i = 0; $i < 12; $i++) {
            $a = today()->addWeeks($i);
            $b = $a->copy()->addDays(6);
            $di = fn ($tgl) => $tgl && ($i === 0 ? $tgl->lte($b) : $tgl->betweenIncluded($a, $b));
            $m = $masuk->filter(fn ($d) => $di($d->jatuh_tempo))->sum(fn ($d) => $d->total_dasar - $d->terbayar_dasar);
            $k = $keluar->filter(fn ($d) => $di($d->jatuh_tempo))->sum(fn ($d) => $d->total_dasar - $d->terbayar_dasar);
            $r = $angsur->filter(fn ($x) => $di($x->jatuh_tempo))->sum(fn ($x) => ($x->pinjaman->arah === 'utang' ? -1 : 1) * ($x->pokok + $x->bunga));
            foreach ($rutin as $x) {
                for ($tgl = $x->berikutnya->copy(), $n = 0; $n < 60 && $tgl->lte($b); $n++) {
                    if ($di($tgl)) {
                        $r += (['faktur_jual' => 1, 'kas_masuk' => 1, 'biaya' => -1, 'faktur_beli' => -1][$x->jenis] ?? 0) * (int) ($x->isi['total'] ?? 0);
                    }
                    $tgl = \App\Akuntansi\MesinBerulang::maju($tgl, $x->frekuensi, $x->setiap);
                }
            }
            $saldo += $m - $k + $r;
            $label[] = $a->translatedFormat('j M');
            $garis[] = $saldo;
            $t->baris([$a->translatedFormat('j M').' - '.$b->translatedFormat('j M'), $m, -$k, $r, $saldo], null, 1);
        }
        $t->grafik = ['jenis' => 'garis', 'label' => $label, 'seri' => ['Perkiraan saldo' => $garis]];
        $t->catatan('Faktur yang sudah lewat tempo dianggap dibayar minggu ini. Penjualan baru belum dihitung.');

        return $t;
    }

    public function konsolidasi(string $jenis): Tabel
    {
        $induk = Konteks::perusahaan();
        $grup = collect([$induk])->merge($induk->anak()->get());
        // Hanya perusahaan yang memang diikuti pengguna ini.
        if (auth()->check()) {
            $milik = auth()->user()->keanggotaan()->pluck('perusahaan_id');
            $grup = $grup->filter(fn ($p) => $milik->contains($p->id))->values();
        }
        $t = new Tabel($jenis === 'neraca' ? 'Neraca konsolidasi' : 'Laba rugi konsolidasi', $jenis === 'neraca' ? 'Per '.$this->s->sampai->translatedFormat('j F Y') : $this->s->rentang());
        $t->kolom('Akun');
        $data = [];
        $nama = [];
        $npwp = $grup->pluck('npwp')->filter()->all();
        $eliminasi = [];
        foreach ($grup as $i => $p) {
            $t->kolom($p->nama, 'uang');
            Konteks::untuk($p, function () use (&$data, &$nama, &$eliminasi, $i, $jenis, $npwp) {
                $s = $jenis === 'neraca' ? $this->s->saldo(null, $this->s->sampai) : $this->s->saldo($this->s->dari, $this->s->sampai, true);
                foreach (Akun::all() as $a) {
                    $nama[$a->kode] ??= [$a->nama, $a->tipe];
                    $data[$a->kode][$i] = ($data[$a->kode][$i] ?? 0) + ($s[$a->id] ?? 0);
                }
                if ($jenis === 'neraca' && $npwp) {
                    $grupKontak = Kontak::whereIn('npwp', $npwp)->pluck('id');
                    foreach (JurnalBaris::with('akun')->where('posting', true)->whereIn('kontak_id', $grupKontak)->where('tanggal', '<=', $this->s->sampai->toDateString())->whereHas('akun', fn ($q) => $q->whereIn('peran_sistem', ['piutang', 'utang']))->get() as $b) {
                        $eliminasi[$b->akun->kode] = ($eliminasi[$b->akun->kode] ?? 0) - ($b->debit - $b->kredit);
                    }
                }
            });
        }
        $t->kolom('Eliminasi', 'uang')->kolom('Konsolidasi', 'uang');
        ksort($nama);
        $n = $grup->count();
        $bagian = $jenis === 'neraca'
            ? [['Aset', Akun::tipeKelompok('aset'), 1], ['Kewajiban', Akun::tipeKelompok('kewajiban'), -1], ['Ekuitas', ['ekuitas'], -1]]
            : [['Pendapatan', ['pendapatan'], -1], ['Beban pokok penjualan', ['hpp'], 1], ['Beban usaha', ['beban'], 1], ['Pendapatan lain', ['pendapatan_lain'], -1], ['Beban lain', ['beban_lain'], 1], ['Pajak penghasilan', ['pajak_penghasilan'], 1]];
        $laba = array_fill(0, $n + 2, 0);
        $jumlahKanan = array_fill(0, $n + 2, 0);
        foreach ($bagian as [$judul, $tipe, $f]) {
            $j = array_fill(0, $n + 2, 0);
            $t->judul($judul);
            foreach ($nama as $kode => [$nm, $tp]) {
                if (! in_array($tp, $tipe, true)) {
                    continue;
                }
                $sel = [];
                for ($i = 0; $i < $n; $i++) {
                    $sel[] = $f * ($data[$kode][$i] ?? 0);
                }
                $sel[] = $f * ($eliminasi[$kode] ?? 0);
                $sel[] = array_sum($sel);
                if (array_filter($sel)) {
                    $t->baris(["{$kode} {$nm}", ...$sel], null, 1);
                    $j = $this->tambah($j, $sel);
                }
            }
            if ($jenis === 'neraca' && $judul === 'Ekuitas') {
                $sel = [];
                for ($i = 0; $i < $n; $i++) {
                    $sel[] = -array_sum(array_map(fn ($k) => Akun::TIPE[$nama[$k][1]][1] === 'laba_rugi' ? ($data[$k][$i] ?? 0) : 0, array_keys($nama)));
                }
                $sel[] = 0;
                $sel[] = array_sum($sel);
                $t->baris(['Laba belum ditutup', ...$sel], null, 1);
                $j = $this->tambah($j, $sel);
            }
            $t->sub(["Jumlah {$this->kecil($judul)}", ...$j]);
            $laba = $this->tambah($laba, array_map(fn ($x) => -$f * $x, $j));
            if ($judul !== 'Aset') {
                $jumlahKanan = $this->tambah($jumlahKanan, $j);
            }
        }
        $jenis === 'neraca' ? $t->total(['Jumlah kewajiban dan ekuitas', ...$jumlahKanan]) : $t->total(['Laba bersih', ...$laba]);
        $t->catatan('Eliminasi hanya untuk piutang dan utang usaha antar perusahaan yang kontaknya memakai NPWP perusahaan grup. Penjualan antar perusahaan dan laba stok yang belum terealisasi dieliminasi dengan jurnal manual.');

        return $t;
    }

    /** Catatan atas laporan keuangan, disusun dari pengaturan dan saldo. */
    public function calk(): Tabel
    {
        $p = Konteks::perusahaan();
        $t = new Tabel('Catatan atas laporan keuangan', $this->s->rentang());
        $t->kolom('Uraian')->kolom('Jumlah', 'uang');
        $std = Perusahaan::STANDAR[$p->standar];
        $n = 0;
        $poin = function (string $judul, array $isi) use ($t, &$n) {
            $t->judul(++$n.'. '.$judul);
            foreach ($isi as $x) {
                $t->baris([$x, null], null, 1);
            }
        };
        $poin('Umum', array_filter(["{$p->nama} berbentuk ".mb_strtolower(Perusahaan::BENTUK[$p->bentuk_usaha]).' dengan kegiatan '.mb_strtolower(Perusahaan::BIDANG[$p->bidang]).'.', $p->alamat ? "Alamat: {$p->alamat} {$p->kota}." : null]));
        $poin('Dasar penyusunan', ["Laporan keuangan disusun menurut {$std}, dengan dasar akrual dan mata uang {$p->mata_uang}."]);
        $poin('Kebijakan akuntansi', [
            'Persediaan dicatat dengan metode '.($p->metode_hpp === 'fifo' ? 'masuk pertama keluar pertama (FIFO)' : 'rata-rata bergerak').'.',
            'Aset tetap dicatat sebesar harga perolehan dikurangi akumulasi penyusutan. Metode yang dipakai: '.(Aset::distinct()->pluck('metode')->map(fn ($m) => mb_strtolower(MesinAset::METODE[$m]))->implode(', ') ?: 'garis lurus').'.',
            'Pendapatan diakui saat barang diserahkan atau jasa diberikan. Beban diakui saat terjadi.',
            'Transaksi mata uang asing dicatat dengan kurs tanggal transaksi.',
        ]);
        $s = $this->s->saldo(null, $this->s->sampai);
        foreach (['Kas dan setara kas' => ['kas_bank'], 'Piutang usaha' => ['piutang'], 'Persediaan' => ['persediaan'], 'Aset tetap' => ['aset_tetap', 'akumulasi'], 'Utang usaha' => ['utang'], 'Kewajiban lain' => ['kewajiban_lancar', 'kewajiban_panjang']] as $judul => $tipe) {
            $f = in_array($tipe[0], ['utang', 'kewajiban_lancar'], true) ? -1 : 1;
            $t->judul(++$n.'. '.$judul);
            $j = 0;
            foreach ($this->akun->whereIn('tipe', $tipe) as $a) {
                if ($x = $f * ($s[$a->id] ?? 0)) {
                    $t->baris([$a->nama, $x], null, 1);
                    $j += $x;
                }
            }
            $t->sub(['Jumlah', $j]);
        }
        if ($c = $p->setelan('calk')) {
            $poin('Catatan lain', preg_split('/\R/', trim($c)));
        }
        $t->catatan('Kerangka catatan ini perlu dibaca dan dilengkapi sebelum dipakai. Tambahan teks bisa ditulis di Pengaturan, Perusahaan.');

        return $t;
    }
}
