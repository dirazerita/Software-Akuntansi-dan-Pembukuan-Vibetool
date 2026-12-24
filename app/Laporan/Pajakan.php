<?php

namespace App\Laporan;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinAset;
use App\Akuntansi\Tarif;
use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\Aset;
use App\Models\CatatanWaktu;
use App\Models\Dokumen;
use App\Models\DokumenBaris;
use App\Models\Pajak;
use App\Models\Perusahaan;
use App\Models\Proyek;
use App\Models\SlipGaji;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Laporan pajak, aset, gaji, dan proyek. */
final class Pajakan
{
    public function __construct(private Saringan $s) {}

    private function per(): array
    {
        return [$this->s->dari->toDateString(), $this->s->sampai->toDateString()];
    }

    /** PPN keluaran dan masukan per faktur: bahan SPT Masa PPN. */
    public function ppn(): Tabel
    {
        $t = new Tabel('PPN keluaran dan masukan', $this->s->rentang());
        foreach (['Tanggal' => 'tanggal', 'Dokumen' => 'teks', 'Lawan transaksi' => 'teks', 'NPWP' => 'teks', 'Kode' => 'teks', 'Nomor faktur pajak' => 'teks', 'DPP' => 'uang', 'DPP nilai lain' => 'uang', 'PPN' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $hasil = [];
        foreach (['Pajak keluaran' => ['faktur_jual', 'retur_jual', 'kas_masuk'], 'Pajak masukan' => ['faktur_beli', 'biaya', 'retur_beli']] as $judul => $jenis) {
            $t->judul($judul);
            $j = [0, 0, 0];
            foreach ($this->barisPajak($jenis, 'ppn') as $b) {
                $f = str_starts_with($b['dok']->jenis, 'retur') ? -1 : 1;
                $n = [$f * $b['dpp'], $f * $b['lain'], $f * $b['pajak']];
                $d = $b['dok'];
                $t->baris([$d->tanggal->toDateString(), $d->nomor, $d->namaKontak(), $d->kontak?->npwp, $d->kode_transaksi ?? $b['ref']->kode_transaksi, $d->nomor_faktur_pajak, ...$n], "/dokumen/{$d->id}", 1);
                $j = array_map(fn ($a, $c) => $a + $c, $j, $n);
            }
            $t->sub(['Jumlah '.mb_strtolower($judul), null, null, null, null, null, ...$j]);
            $hasil[] = $j[2];
        }
        $pkp = Konteks::perusahaan()->pkp;
        $kurang = $hasil[0] - ($pkp ? $hasil[1] : 0);
        $t->total([$kurang >= 0 ? 'PPN kurang bayar' : 'PPN lebih bayar', null, null, null, null, null, null, null, abs($kurang)]);
        $t->catatan('Setor dan lapor paling lambat akhir bulan berikutnya. Nomor faktur pajak diberikan Coretax saat faktur diunggah, lalu bisa diisi di fakturnya.');
        if (! $pkp) {
            $t->catatan('Perusahaan belum PKP: PPN pembelian menjadi bagian harga barang atau biaya dan tidak dikreditkan.');
        }

        return $t;
    }

    /** Pajak per dokumen, digabung per jenis pajak. */
    private function barisPajak(array $jenis, string $jenisPajak, bool $potong = false): array
    {
        $k = $potong ? 'potong_id' : 'pajak_id';
        $ref = Pajak::when($jenisPajak !== '*', fn ($q) => $q->where('jenis', $jenisPajak))->where('pemotongan', $potong)->get()->keyBy('id');
        $isi = [];
        foreach (DokumenBaris::whereIn($k, $ref->keys())->whereHas('dokumen', fn ($q) => $q->whereIn('jenis', $jenis)->whereIn('status', Dokumen::SAH)->whereBetween('tanggal', $this->per()))->with('dokumen.kontak')->get() as $b) {
            $d = $b->dokumen;
            $kunci = "{$d->id}:{$b->$k}";
            $r = $ref[$b->$k];
            $isi[$kunci] ??= ['dok' => $d, 'ref' => $r, 'dpp' => 0, 'lain' => 0, 'pajak' => 0];
            $dpp = Uang::keDasar($b->dpp, $d->kurs);
            $isi[$kunci]['dpp'] += $dpp;
            $isi[$kunci]['lain'] += Uang::kaliBagi($dpp, $r->dpp_pembilang, $r->dpp_penyebut);
            $isi[$kunci]['pajak'] += Uang::keDasar($potong ? $b->potongan : $b->pajak, $d->kurs);
        }
        usort($isi, fn ($a, $b) => [$a['dok']->tanggal->toDateString(), $a['dok']->id] <=> [$b['dok']->tanggal->toDateString(), $b['dok']->id]);

        return $isi;
    }

    /** Pemotongan PPh: yang kita potong dari pemasok dan yang dipotong pelanggan. */
    public static function pemotongan(string $arah, string $dari, string $sampai): array
    {
        $s = new self(new Saringan(['dari' => $dari, 'sampai' => $sampai]));
        $hasil = [];
        foreach ($s->barisPajak($arah === 'beli' ? ['faktur_beli', 'biaya'] : ['faktur_jual', 'kas_masuk'], '*', true) as $b) {
            $hasil[] = ['tanggal' => $b['dok']->tanggal, 'nomor' => $b['dok']->nomor, 'kontak' => $b['dok']->kontak, 'nama' => $b['dok']->namaKontak(), 'pajak' => $b['ref'], 'dpp' => $b['dpp'], 'nilai' => $b['pajak'], 'url' => "/dokumen/{$b['dok']->id}"];
        }
        $alok = \App\Models\PembayaranAlokasi::with('pembayaran.kontak', 'dokumen')->whereNotNull('potong_id')->whereHas('pembayaran', fn ($q) => $q->where('status', 'posting')->where('arah', $arah === 'beli' ? 'bayar' : 'terima')->whereBetween('tanggal', [$dari, $sampai]))->get();
        $ref = Pajak::whereIn('id', $alok->pluck('potong_id'))->get()->keyBy('id');
        foreach ($alok as $a) {
            $r = $ref[$a->potong_id];
            $n = Uang::keDasar($a->potongan, $a->pembayaran->kurs);
            $hasil[] = ['tanggal' => $a->pembayaran->tanggal, 'nomor' => $a->pembayaran->nomor, 'kontak' => $a->pembayaran->kontak, 'nama' => $a->pembayaran->kontak?->nama, 'pajak' => $r,
                'dpp' => $r->tarif ? Uang::kaliBagi($n, 1000000 * $r->dpp_penyebut, $r->tarif * $r->dpp_pembilang) : 0, 'nilai' => $n, 'url' => "/pembayaran/{$a->pembayaran_id}"];
        }
        usort($hasil, fn ($a, $b) => $a['tanggal'] <=> $b['tanggal']);

        return $hasil;
    }

    public function pph(): Tabel
    {
        $t = new Tabel('Pemotongan PPh', $this->s->rentang());
        foreach (['Tanggal' => 'tanggal', 'Dokumen' => 'teks', 'Kontak' => 'teks', 'NPWP' => 'teks', 'Jenis pajak' => 'teks', 'Kode objek' => 'teks', 'DPP' => 'uang', 'Tarif' => 'persen', 'PPh' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        foreach (['beli' => 'Dipotong perusahaan dari pemasok (disetor)', 'jual' => 'Dipotong pelanggan (kredit pajak atau final)'] as $arah => $judul) {
            $t->judul($judul);
            $j = [0, 0];
            foreach (self::pemotongan($arah, ...$this->per()) as $x) {
                $t->baris([$x['tanggal']->toDateString(), $x['nomor'], $x['nama'], $x['kontak']?->npwp, $x['pajak']->nama, $x['pajak']->kode_objek, $x['dpp'], $x['pajak']->tarif, $x['nilai']], $x['url'], 1);
                $j = [$j[0] + $x['dpp'], $j[1] + $x['nilai']];
            }
            $t->sub(['Jumlah', null, null, null, null, null, $j[0], null, $j[1]]);
        }
        $t->catatan('Setor paling lambat tanggal 15 dan lapor paling lambat tanggal 20 bulan berikutnya. Cocokkan kode objek pajak dengan daftar terbaru di Coretax.');

        return $t;
    }

    /** PPh final UMKM 0,5% per bulan, dengan bebas Rp500 juta untuk orang pribadi. */
    public function umkm(): Tabel
    {
        $p = Konteks::perusahaan();
        $tahun = $this->s->sampai->year;
        $t = new Tabel('PPh final UMKM 0,5%', "Tahun pajak {$tahun}");
        $t->kolom('Bulan')->kolom('Peredaran bruto', 'uang')->kolom('Kumulatif', 'uang')->kolom('Bagian bebas', 'uang')->kolom('Kena pajak', 'uang')->kolom('PPh 0,5%', 'uang');
        [$boleh, $alasan] = self::statusUmkm($p, $tahun);
        $u = Tarif::data('umkm');
        $bebas = $p->bentuk_usaha === 'orang_pribadi' ? $u['bebas_op_omzet_sd'] * 100 : 0;
        $omzet = DB::table('jurnal_baris as b')->join('akun as a', 'a.id', '=', 'b.akun_id')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->where('b.perusahaan_id', $p->id)->where('b.posting', true)
            ->where('a.tipe', 'pendapatan')->where('a.koreksi_fiskal', '!=', 'final')->where('j.jenis', '!=', 'penutup')->whereBetween('b.tanggal', ["{$tahun}-01-01", "{$tahun}-12-31"])
            ->groupByRaw('SUBSTR(b.tanggal, 6, 2)')->selectRaw('SUBSTR(b.tanggal, 6, 2) bln, SUM(b.kredit - b.debit) n')->pluck('n', 'bln');
        $kum = 0;
        $j = [0, 0, 0, 0];
        for ($b = 1; $b <= 12; $b++) {
            $n = max(0, (int) ($omzet[str_pad((string) $b, 2, '0', STR_PAD_LEFT)] ?? 0));
            $gratis = max(0, min($n, $bebas - $kum));
            $kum += $n;
            $pjk = intdiv(Uang::persen($n - $gratis, (int) ($u['tarif'] * 10000)), 100) * 100;
            $t->baris([Carbon::create($tahun, $b)->translatedFormat('F'), $n, $kum, $gratis, $n - $gratis, $pjk]);
            $j = [$j[0] + $n, $j[1] + $gratis, $j[2] + $n - $gratis, $j[3] + $pjk];
        }
        $t->total(['Jumlah', $j[0], $kum, $j[1], $j[2], $j[3]]);
        $t->catatan($alasan);
        if ($kum > $u['omzet_maks'] * 100 * 0.8) {
            $t->catatan($kum > $u['omzet_maks'] * 100 ? 'Omzet sudah melewati Rp4,8 miliar. Mulai tahun pajak berikutnya tarif umum yang dipakai, dan perusahaan wajib menjadi PKP.' : 'Omzet sudah lebih dari 80% batas Rp4,8 miliar.');
        }

        return $t;
    }

    /** Boleh tidaknya memakai tarif 0,5% menurut PP 55/2022 sebagaimana diubah PP 20/2026. */
    public static function statusUmkm(Perusahaan $p, int $tahun): array
    {
        $daftar = $p->tanggal_terdaftar;
        $akhir = fn (int $n) => $daftar ? $daftar->year + $n - 1 : null;

        return match ($p->bentuk_usaha) {
            'orang_pribadi' => [true, 'Orang pribadi: tidak ada batas waktu, omzet sampai Rp500 juta setahun bebas (PP 55/2022 stdd PP 20/2026). Jasa pekerjaan bebas tidak termasuk.'],
            'pt_perorangan' => [true, 'PT perorangan: tidak ada batas waktu (PP 20/2026), tanpa bagian bebas Rp500 juta.'],
            'koperasi' => [! $daftar || $tahun <= $akhir(4), $daftar ? "Koperasi: sampai tahun pajak {$akhir(4)} (4 tahun sejak terdaftar). Koperasi lama punya aturan peralihan sampai 2029." : 'Isi tanggal terdaftar NPWP untuk menghitung batas waktu koperasi (4 tahun).'],
            'yayasan' => [false, 'Yayasan memakai ketentuan umum. Mintalah nasihat konsultan pajak untuk sumbangan dan sisa lebih.'],
            default => match (true) {
                ! $daftar => [true, 'Isi tanggal terdaftar NPWP di Pengaturan untuk memastikan hak memakai tarif 0,5%.'],
                $daftar->toDateString() >= '2026-04-22' => [false, 'Badan ini terdaftar sejak 22 April 2026, jadi tidak boleh memakai tarif 0,5% (PP 20/2026). Pakai laporan PPh badan.'],
                default => (function () use ($p, $akhir, $tahun) {
                    $n = $p->bentuk_usaha === 'pt' ? 3 : 4;

                    return [$tahun <= $akhir($n), ($tahun <= $akhir($n) ? 'Masih boleh' : 'Sudah tidak boleh')." memakai tarif 0,5%: masa {$n} tahun berakhir di tahun pajak {$akhir($n)} (PP 55/2022 Pasal 59)."];
                })(),
            },
        };
    }

    /** Rekonsiliasi fiskal dan perkiraan PPh badan Pasal 31E. */
    public function fiskal(): Tabel
    {
        $p = Konteks::perusahaan();
        $tahun = $this->s->sampai->year;
        $s = new Saringan(['dari' => $p->awalTahunBuku($this->s->sampai)->toDateString(), 'sampai' => $this->s->sampai->toDateString()]);
        $t = new Tabel('Rekonsiliasi fiskal dan PPh badan', $s->rentang());
        $t->kolom('Uraian')->kolom('Komersial', 'uang')->kolom('Koreksi', 'uang')->kolom('Fiskal', 'uang');
        $saldo = $s->saldo($s->dari, $s->sampai, true);
        $akun = Akun::whereIn('tipe', Akun::tipeKelompok('laba_rugi'))->orderBy('kode')->get();
        $laba = $koreksi = $omzet = 0;
        foreach (['Penghasilan' => ['pendapatan', 'pendapatan_lain'], 'Biaya' => ['hpp', 'beban', 'beban_lain']] as $judul => $tipe) {
            $t->judul($judul);
            $j = [0, 0];
            foreach ($akun->whereIn('tipe', $tipe) as $a) {
                $n = -($saldo[$a->id] ?? 0);
                if (! $n) {
                    continue;
                }
                $k = $a->koreksi_fiskal === 'tidak' ? 0 : -Uang::kaliBagi($n, $a->koreksi_persen, 1000000);
                $t->baris([$a->kode.' '.$a->nama, $n, $k ?: null, $n + $k], null, 1);
                $j = [$j[0] + $n, $j[1] + $k];
                $omzet += $a->tipe === 'pendapatan' ? $n + $k : 0;
            }
            $t->sub(['Jumlah '.mb_strtolower($judul), $j[0], $j[1], $j[0] + $j[1]]);
            $laba += $j[0];
            $koreksi += $j[1];
        }
        $susutBuku = 0;
        $susutFiskal = 0;
        foreach (Aset::whereNotNull('kelompok_fiskal')->get() as $a) {
            $susutBuku += (int) $a->riwayat()->where('jenis', 'penyusutan')->whereBetween('tanggal', [$s->dari->toDateString(), $s->sampai->toDateString()])->sum('jumlah');
            $susutFiskal += MesinAset::fiskal($a, $tahun);
        }
        if ($susutBuku !== $susutFiskal) {
            $t->baris(['Beda penyusutan komersial dan fiskal', null, $susutBuku - $susutFiskal, null], null, 1);
            $koreksi += $susutBuku - $susutFiskal;
        }
        $rugi = (int) $p->setelan("rugi_fiskal.{$tahun}", 0);
        $neto = $laba + $koreksi;
        $t->sub(['Laba sebelum pajak', $laba, $koreksi, $neto]);
        if ($rugi) {
            $t->baris(['Kompensasi kerugian tahun lalu', null, null, -min($rugi, max(0, $neto))], null, 1);
            $neto -= min($rugi, max(0, $neto));
        }
        $pkp = max(0, intdiv($neto, 100000) * 100000);
        [$pajak, $porsi] = self::pphBadan($pkp, max(0, $omzet));
        $t->baris(['Penghasilan kena pajak, dibulatkan ke ribuan', null, null, $pkp], null, 0, 'sub');
        $t->baris(['Bagian yang dapat fasilitas Pasal 31E', null, null, $porsi], null, 1);
        $t->baris(['PPh terutang', null, null, $pajak], null, 0, 'sub');
        $dimuka = $this->saldoPeran(['pph_dimuka'], $s);
        $pph25 = $this->saldoPeran(['pph25'], $s);
        $t->baris(['Kredit pajak PPh 22 dan 23', null, null, -$dimuka], null, 1)->baris(['Angsuran PPh 25', null, null, -$pph25], null, 1);
        $t->total([$pajak - $dimuka - $pph25 >= 0 ? 'PPh kurang bayar (Pasal 29)' : 'PPh lebih bayar', null, null, abs($pajak - $dimuka - $pph25)]);
        $t->baris(['Perkiraan angsuran PPh 25 per bulan tahun depan', null, null, max(0, intdiv($pajak - $dimuka, 12))]);
        $t->catatan('Perkiraan untuk bahan SPT, dengan tarif 22% dan fasilitas Pasal 31E. Atur koreksi per akun di Bagan akun. Periksa kembali dengan konsultan pajak sebelum melapor.');
        if ($p->bentuk_usaha === 'orang_pribadi') {
            $t->catatan('Usaha perorangan memakai tarif Pasal 17 orang pribadi atau PPh final UMKM, bukan perhitungan badan ini.');
        }

        return $t;
    }

    private function saldoPeran(array $peran, Saringan $s): int
    {
        $x = $s->saldo(null, $s->sampai);

        return array_sum(array_map(fn ($id) => $x[$id] ?? 0, Akun::whereIn('peran_sistem', $peran)->pluck('id')->all()));
    }

    /** @return array{0:int,1:int} pajak dan bagian PKP yang mendapat potongan tarif */
    public static function pphBadan(int $pkp, int $omzet): array
    {
        $b = Tarif::data('badan');
        $e = $b['pasal31e'];
        $porsi = match (true) {
            $omzet <= $e['porsi_omzet'] * 100 => $pkp,
            $omzet <= $e['omzet_maks'] * 100 => Uang::kaliBagi($pkp, $e['porsi_omzet'] * 100, $omzet),
            default => 0,
        };

        return [Uang::persen($porsi, $e['tarif_fasilitas'] * 10000) + Uang::persen($pkp - $porsi, $b['tarif'] * 10000), $porsi];
    }

    public function pph21(): Tabel
    {
        $t = new Tabel('PPh Pasal 21 karyawan', $this->s->rentang());
        foreach (['Bulan' => 'teks', 'Karyawan' => 'teks', 'NIK atau NPWP' => 'teks', 'PTKP' => 'teks', 'Bruto' => 'uang', 'PPh 21' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $j = [0, 0];
        foreach ($this->slip() as $s) {
            $t->baris([Carbon::create($s->penggajian->tahun, $s->penggajian->bulan)->translatedFormat('F Y').($s->penggajian->jenis === 'thr' ? ' (THR)' : ''), $s->karyawan->nama, $s->karyawan->npwp ?? $s->karyawan->nik, $s->rincian['ptkp'], $s->bruto_pajak, $s->pph21]);
            $j = [$j[0] + $s->bruto_pajak, $j[1] + $s->pph21];
        }

        return $t->total(['Jumlah', null, null, null, ...$j]);
    }

    private function slip()
    {
        return SlipGaji::with('karyawan.departemen', 'penggajian')->whereHas('penggajian', fn ($q) => $q->where('status', 'posting')
            ->whereRaw('tahun * 100 + bulan BETWEEN ? AND ?', [$this->s->dari->format('Ym'), $this->s->sampai->format('Ym')]))->get()->sortBy(fn ($s) => [$s->penggajian->tahun, $s->penggajian->bulan, $s->karyawan->nama]);
    }

    public function gaji(): Tabel
    {
        $t = new Tabel('Rekap gaji', $this->s->rentang());
        foreach (['Karyawan' => 'teks', 'Departemen' => 'teks', 'Pendapatan' => 'uang', 'Potongan' => 'uang', 'BPJS karyawan' => 'uang', 'PPh 21' => 'uang', 'Kasbon' => 'uang', 'Diterima' => 'uang', 'BPJS perusahaan' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $j = array_fill(0, 7, 0);
        foreach ($this->slip()->groupBy('karyawan_id') as $g) {
            $n = array_map(fn ($k) => $g->sum($k), ['pendapatan', 'potongan', 'bpjs_karyawan', 'pph21', 'kasbon', 'bersih', 'bpjs_perusahaan']);
            $t->baris([$g->first()->karyawan->nama, $g->first()->karyawan->departemen?->nama, ...$n]);
            $j = array_map(fn ($a, $b) => $a + $b, $j, $n);
        }

        return $t->total(['Jumlah', null, ...$j]);
    }

    public function bpjs(): Tabel
    {
        $t = new Tabel('Iuran BPJS', $this->s->rentang());
        $t->kolom('Karyawan');
        foreach (['Kesehatan perusahaan', 'JKK', 'JKM', 'JHT perusahaan', 'JP perusahaan', 'Kesehatan karyawan', 'JHT karyawan', 'JP karyawan', 'Jumlah'] as $k) {
            $t->kolom($k, 'uang');
        }
        $j = array_fill(0, 9, 0);
        foreach ($this->slip()->groupBy('karyawan_id') as $g) {
            $n = array_map(fn ($k) => $g->sum(fn ($s) => $s->rincian['bpjs'][$k] ?? 0), ['kes', 'jkk', 'jkm', 'jht', 'jp', 'kes_k', 'jht_k', 'jp_k']);
            $n[] = array_sum($n);
            if ($n[8]) {
                $t->baris([$g->first()->karyawan->nama, ...$n]);
                $j = array_map(fn ($a, $b) => $a + $b, $j, $n);
            }
        }

        return $t->total(['Jumlah', ...$j]);
    }

    public function aset(): Tabel
    {
        $t = new Tabel('Daftar aset tetap', 'Per '.$this->s->sampai->translatedFormat('j F Y'));
        foreach (['Kode' => 'teks', 'Aset' => 'teks', 'Tanggal beli' => 'tanggal', 'Harga perolehan' => 'uang', 'Penyusutan periode ini' => 'uang', 'Akumulasi' => 'uang', 'Nilai buku' => 'uang', 'Status' => 'teks'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $j = [0, 0, 0, 0];
        foreach (Aset::where('tanggal_beli', '<=', $this->s->sampai->toDateString())->orderBy('kode')->get()->groupBy(fn ($a) => $a->kategori ?: 'Tanpa kategori') as $k => $g) {
            $t->judul($k);
            foreach ($g as $a) {
                $kini = (int) $a->riwayat()->where('jenis', 'penyusutan')->whereBetween('tanggal', $this->per())->sum('jumlah');
                $lepas = $a->dilepas_pada && $a->dilepas_pada->lte($this->s->sampai);
                $akm = $a->akumulasi - (int) $a->riwayat()->where('jenis', 'penyusutan')->where('tanggal', '>', $this->s->sampai->toDateString())->sum('jumlah');
                $n = $lepas ? [0, $kini, 0, 0] : [$a->harga, $kini, $akm, $a->harga - $akm];
                $t->baris([$a->kode, $a->nama, $a->tanggal_beli->toDateString(), ...$n, $lepas ? 'Dilepas' : 'Aktif'], "/aset/{$a->id}", 1);
                $j = array_map(fn ($x, $y) => $x + $y, $j, $n);
            }
        }

        return $t->total(['Jumlah', null, null, ...$j, null]);
    }

    public function penyusutanFiskal(): Tabel
    {
        $tahun = $this->s->sampai->year;
        $t = new Tabel('Penyusutan fiskal', "Tahun pajak {$tahun}, menurut PMK 72/2023");
        foreach (['Aset' => 'teks', 'Kelompok' => 'teks', 'Metode' => 'teks', 'Tanggal beli' => 'tanggal', 'Harga perolehan' => 'uang', 'Sampai tahun lalu' => 'uang', 'Tahun ini' => 'uang', 'Nilai sisa fiskal' => 'uang'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $j = [0, 0, 0, 0];
        foreach (Aset::whereNotNull('kelompok_fiskal')->orderBy('tanggal_beli')->get() as $a) {
            $harga = (int) ($a->riwayat()->where('jenis', 'perolehan')->value('jumlah') ?? $a->harga);
            $lalu = 0;
            for ($y = $a->tanggal_beli->year; $y < $tahun; $y++) {
                $lalu += MesinAset::fiskal($a, $y);
            }
            $kini = MesinAset::fiskal($a, $tahun);
            $n = [$harga, $lalu, $kini, $harga - $lalu - $kini];
            $t->baris([$a->nama, MesinAset::KELOMPOK[$a->kelompok_fiskal] ?? $a->kelompok_fiskal, $a->metode_fiskal === 'saldo_menurun' ? 'Saldo menurun' : 'Garis lurus', $a->tanggal_beli->toDateString(), ...$n], "/aset/{$a->id}");
            $j = array_map(fn ($x, $y) => $x + $y, $j, $n);
        }

        return $t->total(['Jumlah', null, null, null, ...$j]);
    }

    public function proyek(): Tabel
    {
        $t = new Tabel('Laba per proyek', 'Sejak mulai sampai '.$this->s->sampai->translatedFormat('j F Y'));
        foreach (['Proyek' => 'teks', 'Pelanggan' => 'teks', 'Nilai kontrak' => 'uang', 'Sudah ditagih' => 'uang', 'Anggaran biaya' => 'uang', 'Biaya nyata' => 'uang', 'Biaya terpakai' => 'persen', 'Laba' => 'uang', 'Jam kerja' => 'teks'] as $k => $tp) {
            $t->kolom($k, $tp);
        }
        $lr = DB::table('jurnal_baris as b')->join('akun as a', 'a.id', '=', 'b.akun_id')->join('jurnal as x', 'x.id', '=', 'b.jurnal_id')->where('b.perusahaan_id', Konteks::id())->where('b.posting', true)->where('x.jenis', '!=', 'penutup')->whereNotNull('b.proyek_id')
            ->where('b.tanggal', '<=', $this->s->sampai->toDateString())->whereIn('a.tipe', Akun::tipeKelompok('laba_rugi'))->groupBy('b.proyek_id')
            ->selectRaw("b.proyek_id, SUM(CASE WHEN a.tipe IN ('pendapatan','pendapatan_lain') THEN b.kredit - b.debit ELSE 0 END) masuk, SUM(CASE WHEN a.tipe NOT IN ('pendapatan','pendapatan_lain') THEN b.debit - b.kredit ELSE 0 END) biaya")->get()->keyBy('proyek_id');
        $jam = CatatanWaktu::groupBy('proyek_id')->selectRaw('proyek_id, SUM(menit) m')->pluck('m', 'proyek_id');
        $j = [0, 0, 0, 0, 0];
        foreach (Proyek::with('kontak')->orderBy('nama')->get() as $p) {
            $m = (int) ($lr[$p->id]->masuk ?? 0);
            $b = (int) ($lr[$p->id]->biaya ?? 0);
            $t->baris([$p->nama, $p->kontak?->nama, $p->nilai_kontrak, $m, $p->anggaran_biaya, $b, $p->anggaran_biaya ? Uang::kaliBagi($b, 1000000, $p->anggaran_biaya) : null, $m - $b, number_format(($jam[$p->id] ?? 0) / 60, 1, ',', '.')], "/proyek/{$p->id}");
            $j = array_map(fn ($x, $y) => $x + $y, $j, [$p->nilai_kontrak, $m, $p->anggaran_biaya, $b, $m - $b]);
        }

        return $t->total(['Jumlah', null, $j[0], $j[1], $j[2], $j[3], null, $j[4], null]);
    }

    public function waktu(): Tabel
    {
        $t = new Tabel('Catatan waktu kerja', $this->s->rentang());
        $t->kolom('Tanggal', 'tanggal')->kolom('Proyek')->kolom('Pekerja')->kolom('Uraian')->kolom('Jam')->kolom('Nilai', 'uang')->kolom('Ditagih');
        $m = $n = 0;
        foreach (CatatanWaktu::with('proyek', 'user')->whereBetween('tanggal', $this->per())->when($this->s->id('proyek_id'), fn ($q, $p) => $q->where('proyek_id', $p))->orderBy('tanggal')->get() as $c) {
            $v = Uang::kaliBagi($c->tarif, $c->menit, 60);
            $t->baris([$c->tanggal->toDateString(), $c->proyek->nama, $c->pekerja ?? $c->user?->name, $c->uraian, number_format($c->menit / 60, 2, ',', '.'), $v, $c->dokumen_id ? 'Sudah' : ($c->dapat_ditagih ? 'Belum' : 'Tidak')]);
            $m += $c->menit;
            $n += $v;
        }

        return $t->total(['Jumlah', null, null, null, number_format($m / 60, 2, ',', '.'), $n, null]);
    }
}
