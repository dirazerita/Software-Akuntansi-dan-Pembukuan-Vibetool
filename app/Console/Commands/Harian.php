<?php

namespace App\Console\Commands;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinBerulang;
use App\Akuntansi\Uang;
use App\Laporan\Laporan;
use App\Laporan\Dagang;
use App\Models\Dokumen;
use App\Models\Giro;
use App\Models\Integrasi;
use App\Models\LaporanTersimpan;
use App\Models\Pemberitahuan;
use App\Models\Perusahaan;
use App\Support\Ekspor;
use App\Support\Penerima;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Pekerjaan rutin tiap pagi. Aman dijalankan berkali-kali pada hari yang sama. */
class Harian extends Command
{
    protected $signature = 'akuntansi:harian {--perusahaan=}';

    protected $description = 'Transaksi berulang, pengingat tagihan, laporan terjadwal, dan pemberitahuan';

    public function handle(): int
    {
        foreach (Perusahaan::when($this->option('perusahaan'), fn ($q, $id) => $q->whereKey($id))->get() as $p) {
            Konteks::untuk($p, function () use ($p) {
                foreach (['berulang', 'pengingat', 'laporan', 'kabar'] as $kerja) {
                    try {
                        $this->{$kerja}($p);
                    } catch (Throwable $e) {
                        report($e);
                        $this->error("{$p->nama}, {$kerja}: {$e->getMessage()}");
                    }
                }
            });
        }

        return self::SUCCESS;
    }

    private function berulang(Perusahaan $p): void
    {
        $n = MesinBerulang::jalankan();
        $n && $this->info("{$p->nama}: {$n} transaksi berulang dibuat.");
    }

    /** Kirim pengingat sesuai hari yang diatur: -3 berarti tiga hari sebelum jatuh tempo. */
    private function pengingat(Perusahaan $p): void
    {
        if (! $p->setelan('pengingat.aktif') || $p->contoh) {
            return;
        }
        $wa = Integrasi::where('jenis', 'whatsapp')->where('aktif', true)->exists();
        foreach ((array) $p->setelan('pengingat.hari', []) as $h) {
            foreach (Dokumen::with('kontak')->where('jenis', 'faktur_jual')->whereIn('status', Dokumen::TERBUKA)->where('jatuh_tempo', today()->subDays((int) $h)->toDateString())->get() as $d) {
                $kunci = "ingat:{$d->id}:{$h}";
                if (Pemberitahuan::where('kunci', $kunci)->exists()) {
                    continue;
                }
                try {
                    $lewat = match (true) {
                        $wa && (bool) $d->kontak?->telepon => tap('WhatsApp', fn () => Penerima::wa($d, true)), Penerima::surelSiap() && (bool) $d->kontak?->email => tap('email', fn () => Penerima::surel($d, $d->kontak->email, true)), default => null,
                    };
                    $isi = $lewat ? "Dikirim lewat {$lewat} ke {$d->namaKontak()}." : 'Belum terkirim: kontak tidak punya email atau nomor yang bisa dipakai.';
                } catch (GalatAkuntansi $e) {
                    $isi = "Gagal dikirim ke {$d->namaKontak()}: {$e->getMessage()}";
                }
                Pemberitahuan::create(['jenis' => 'pengingat', 'judul' => "Pengingat tagihan {$d->nomor}", 'isi' => mb_substr($isi, 0, 500), 'tautan' => "/dokumen/{$d->id}", 'kunci' => $kunci]);
            }
        }
    }

    private function laporan(Perusahaan $p): void
    {
        foreach (LaporanTersimpan::whereNotNull('jadwal')->where('berikutnya', '<=', today()->toDateString())->get() as $l) {
            [$dari, $sampai] = match ($l->jadwal) {
                'harian' => [today()->subDay(), today()->subDay()], 'mingguan' => [today()->subWeek()->startOfWeek(), today()->subWeek()->endOfWeek()], default => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            };
            $l->update(['berikutnya' => match ($l->jadwal) { 'harian' => today()->addDay(), 'mingguan' => today()->addWeek()->startOfWeek(), default => today()->addMonthNoOverflow()->startOfMonth() }]);
            $ke = array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $l->penerima)), fn ($x) => filter_var($x, FILTER_VALIDATE_EMAIL));
            if (! $ke || ! Penerima::surelSiap()) {
                Pemberitahuan::create(['jenis' => 'galat', 'judul' => "Laporan \"{$l->nama}\" tidak terkirim", 'isi' => $ke ? 'Email server belum diatur.' : 'Alamat email penerimanya kosong.', 'tautan' => '/laporan']);

                continue;
            }
            $t = Laporan::buat($l->laporan, ['dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString()] + ($l->saringan ?? []));
            Mail::raw("{$t->judul}\n{$t->sub}\n\nBerkas Excel dan PDF terlampir.", fn ($m) => $m->to($ke)->subject("{$t->judul} {$p->nama}")->attachData(Ekspor::excel($t), 'laporan.xlsx')->attachData(Ekspor::pdf($t), 'laporan.pdf', ['mime' => 'application/pdf']));
        }
    }

    private function kabar(Perusahaan $p): void
    {
        $hari = today()->toDateString();
        $sekali = function (string $kunci, string $judul, ?string $isi, string $tautan) {
            if (! Pemberitahuan::where('kunci', $kunci)->exists()) {
                Pemberitahuan::create(['jenis' => 'kabar', 'judul' => $judul, 'isi' => $isi, 'tautan' => $tautan, 'kunci' => $kunci]);
            }
        };
        $j = Dokumen::where('jenis', 'faktur_jual')->whereIn('status', Dokumen::TERBUKA)->where('jatuh_tempo', $hari);
        if ($n = (clone $j)->count()) {
            $sekali("tempo:{$hari}", "{$n} faktur jatuh tempo hari ini", Uang::rp((int) $j->sum(\DB::raw('total_dasar - terbayar_dasar'))), '/dokumen/daftar/faktur_jual?status=terbuka');
        }
        if ($n = Dokumen::whereIn('jenis', ['faktur_beli', 'biaya'])->whereIn('status', Dokumen::TERBUKA)->where('jatuh_tempo', $hari)->count()) {
            $sekali("bayar:{$hari}", "{$n} tagihan harus dibayar hari ini", null, '/dokumen/daftar/faktur_beli?status=terbuka');
        }
        if ($n = Giro::where('status', 'dipegang')->where('jatuh_tempo', $hari)->count()) {
            $sekali("giro:{$hari}", "{$n} giro jatuh tempo hari ini", null, '/giro');
        }
        foreach (Dagang::perluPesan() as [$b]) {
            $sekali("stok:{$b->id}:".today()->format('Y-m'), "Stok {$b->nama} di bawah batas", null, '/stok/pesan-ulang');
        }
    }
}
