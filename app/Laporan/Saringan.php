<?php

namespace App\Laporan;

use App\Akuntansi\Konteks;
use App\Models\JurnalBaris;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class Saringan
{
    public Carbon $dari;

    public Carbon $sampai;

    public function __construct(public array $isi = [])
    {
        $p = Konteks::perusahaan();
        $this->sampai = Carbon::parse($isi['sampai'] ?? today())->startOfDay();
        $this->dari = Carbon::parse(($isi['dari'] ?? null) ?: $p->awalTahunBuku($this->sampai))->startOfDay();
        if ($this->dari->gt($this->sampai)) {
            $this->dari = $this->sampai->copy()->startOfMonth();
        }
    }

    public function get(string $k, mixed $bawaan = null): mixed
    {
        return ($this->isi[$k] ?? '') === '' ? $bawaan : $this->isi[$k];
    }

    public function id(string $k): ?int
    {
        return $this->get($k) ? (int) $this->get($k) : null;
    }

    public function rentang(): string
    {
        return $this->dari->translatedFormat('j M Y').' sampai '.$this->sampai->translatedFormat('j M Y');
    }

    public function dimensi($q, string $t = '')
    {
        foreach (['departemen_id', 'proyek_id', 'cabang_id'] as $k) {
            if ($v = $this->id($k)) {
                $q->where($t.$k, $v);
            }
        }

        return $q;
    }

    /** Periode pembanding: [[label, dari, sampai], ...] dimulai dari periode utama. */
    public function periode(): array
    {
        $hasil = [[$this->label($this->dari, $this->sampai), $this->dari, $this->sampai]];
        $n = max(1, min(12, (int) $this->get('jumlah_banding', 1)));
        $cara = $this->get('banding');
        $sebulan = $this->dari->day === 1 && $this->sampai->isSameDay($this->sampai->copy()->endOfMonth());
        for ($i = 1; $i <= $n && $cara; $i++) {
            if ($cara === 'tahun') {
                $d = $this->dari->copy()->subYearsNoOverflow($i);
                $s = $this->sampai->copy()->subYearsNoOverflow($i);
            } else {
                $bulan = ($this->sampai->year - $this->dari->year) * 12 + $this->sampai->month - $this->dari->month + 1;
                $d = $sebulan ? $this->dari->copy()->subMonthsNoOverflow($bulan * $i) : $this->dari->copy()->subDays(($this->dari->diffInDays($this->sampai) + 1) * $i);
                $s = $sebulan ? $d->copy()->addMonthsNoOverflow($bulan - 1)->endOfMonth()->startOfDay() : $d->copy()->addDays($this->dari->diffInDays($this->sampai));
            }
            $hasil[] = [$this->label($d, $s), $d, $s];
        }

        return $hasil;
    }

    private function label(Carbon $d, Carbon $s): string
    {
        if ($d->day === 1 && $s->isSameDay($s->copy()->endOfMonth())) {
            return $d->isSameMonth($s) ? $s->translatedFormat('M Y') : ($d->year === $s->year ? $d->translatedFormat('M').' - '.$s->translatedFormat('M Y') : $d->translatedFormat('M Y').' - '.$s->translatedFormat('M Y'));
        }

        return $d->translatedFormat('j M y').' - '.$s->translatedFormat('j M y');
    }

    /** Saldo (debit - kredit) per akun. $dari null = sejak awal. */
    public function saldo(?Carbon $dari, Carbon $sampai, bool $tanpaPenutup = false): array
    {
        $q = JurnalBaris::where('jurnal_baris.posting', true)->where('jurnal_baris.tanggal', '<=', $sampai->toDateString());
        if ($dari) {
            $q->where('jurnal_baris.tanggal', '>=', $dari->toDateString());
        }
        if ($tanpaPenutup) {
            $q->whereNotIn('jurnal_baris.jurnal_id', fn ($s) => $s->select('id')->from('jurnal')->where('perusahaan_id', Konteks::id())->where('jenis', 'penutup'));
        }
        $this->dimensi($q, 'jurnal_baris.');

        return $q->groupBy('jurnal_baris.akun_id')->select('jurnal_baris.akun_id', DB::raw('SUM(debit - kredit) as s'))->pluck('s', 'akun_id')->map(fn ($x) => (int) $x)->all();
    }
}
