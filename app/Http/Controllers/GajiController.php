<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\MesinGaji;
use App\Akuntansi\Uang;
use App\Models\Absensi;
use App\Models\Jurnal;
use App\Models\Karyawan;
use App\Models\Kasbon;
use App\Models\KomponenGaji;
use App\Models\Penggajian;
use App\Models\SlipGaji;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class GajiController extends Dasar
{
    public function index()
    {
        return view('gaji.index', ['data' => Penggajian::withCount('slip')->orderByDesc('tahun')->orderByDesc('bulan')->paginate(24), 'karyawan' => Karyawan::where('aktif', true)->count()]);
    }

    public function buat(Request $r)
    {
        $r->validate(['periode' => 'required|date_format:Y-m', 'jenis' => 'required|in:gaji,thr', 'tanggal' => 'nullable|date']);
        [$t, $b] = explode('-', $r->periode);
        $p = MesinGaji::buat((int) $t, (int) $b, $r->jenis, $r->tanggal);

        return redirect("/gaji/{$p->id}");
    }

    public function lihat(int $id)
    {
        return view('gaji.lihat', ['p' => Penggajian::with('slip.karyawan')->findOrFail($id), 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'jurnal' => Jurnal::with('baris.akun')->where('sumber_type', 'Penggajian')->where('sumber_id', $id)->where('status', 'posting')->get()]);
    }

    public function aksi(Request $r, int $id, string $aksi)
    {
        $p = Penggajian::findOrFail($id);
        match ($aksi) {
            'hitung' => MesinGaji::isi($p), 'posting' => MesinGaji::posting($p), 'bayar' => MesinGaji::bayar($p, (int) $r->akun_kas_id, $r->input('tanggal') ?: today()->toDateString()), 'batal' => MesinGaji::batal($p), default => abort(404),
        };

        return Penggajian::whereKey($id)->exists() ? back()->with('pesan', 'Penggajian diperbarui.') : $this->selesai('/gaji', 'Draf penggajian dihapus.');
    }

    public function slip(int $id)
    {
        $s = SlipGaji::with('karyawan.departemen', 'penggajian.perusahaan')->findOrFail($id);
        Penggajian::findOrFail($s->penggajian_id);

        return Pdf::loadView('cetak.slip', ['semua' => [$s]])->setPaper('a5', 'portrait')->stream('slip-gaji.pdf');
    }

    public function semuaSlip(int $id)
    {
        Penggajian::findOrFail($id);

        return Pdf::loadView('cetak.slip', ['semua' => SlipGaji::with('karyawan.departemen', 'penggajian.perusahaan')->where('penggajian_id', $id)->get()])->setPaper('a5', 'portrait')->stream('slip-gaji.pdf');
    }

    /** Daftar transfer untuk diunggah ke internet banking (CSV umum). */
    public function berkasBank(int $id)
    {
        $p = Penggajian::with('slip.karyawan')->findOrFail($id);
        $f = fopen('php://temp', 'r+');
        fputcsv($f, ['Bank', 'Nomor rekening', 'Nama penerima', 'Jumlah', 'Berita'], ',', '"', '');
        foreach ($p->slip as $s) {
            fputcsv($f, [$s->karyawan->bank, $s->karyawan->rekening, $s->karyawan->nama, Uang::polos($s->bersih), 'Gaji '.sprintf('%02d-%d', $p->bulan, $p->tahun)], ',', '"', '');
        }
        rewind($f);

        return response(stream_get_contents($f), 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => "attachment; filename=\"transfer-gaji-{$p->tahun}-{$p->bulan}.csv\""]);
    }

    public function karyawan(int $id)
    {
        $k = Karyawan::with('komponen', 'departemen', 'kasbon')->findOrFail($id);

        return view('gaji.karyawan', ['k' => $k, 'komponen' => KomponenGaji::where('aktif', true)->orderBy('jenis', 'desc')->get(), 'slip' => SlipGaji::with('penggajian')->where('karyawan_id', $id)->latest('id')->limit(24)->get(), 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id')]);
    }

    public function simpanKomponen(Request $r, int $id)
    {
        $k = Karyawan::findOrFail($id);
        $k->komponen()->delete();
        foreach (KomponenGaji::whereIn('id', array_keys((array) $r->komponen))->get() as $c) {
            if (($v = $r->komponen[$c->id]) !== null && $v !== '') {
                $k->komponen()->create(['komponen_gaji_id' => $c->id, 'jumlah' => Uang::urai($v)]);
            }
        }

        return back()->with('pesan', 'Komponen gaji disimpan.');
    }

    public function absensi(Request $r)
    {
        $bulan = Carbon::parse(($r->bulan ?: today()->format('Y-m')).'-01');
        $isi = Absensi::whereBetween('tanggal', [$bulan->toDateString(), $bulan->copy()->endOfMonth()->toDateString()])->get()->groupBy('karyawan_id')->map(fn ($g) => $g->keyBy(fn ($a) => $a->tanggal->day));

        return view('gaji.absensi', ['bulan' => $bulan, 'karyawan' => Karyawan::where('aktif', true)->orderBy('nama')->get(), 'isi' => $isi, 'hari' => $r->integer('hari') ?: (today()->isSameMonth($bulan) ? today()->day : 1)]);
    }

    public function simpanAbsensi(Request $r)
    {
        $r->validate(['tanggal' => 'required|date', 'absen' => 'required|array', 'absen.*.status' => 'nullable|in:hadir,dinas,izin,sakit,cuti,alpa,libur']);
        $sah = Karyawan::pluck('id')->all();
        foreach ($r->absen as $id => $a) {
            if (! in_array((int) $id, $sah, true)) {
                continue;
            }
            if (! ($a['status'] ?? '')) {
                Absensi::where('karyawan_id', $id)->where('tanggal', $r->tanggal)->delete();

                continue;
            }
            Absensi::updateOrCreate(['karyawan_id' => $id, 'tanggal' => $r->tanggal], ['status' => $a['status'], 'masuk' => ($a['masuk'] ?? null) ?: null, 'pulang' => ($a['pulang'] ?? null) ?: null, 'lembur_menit' => max(0, (int) round((float) str_replace(',', '.', $a['lembur'] ?? 0) * 60)), 'catatan' => $a['catatan'] ?? null]);
        }

        return back()->with('pesan', 'Absensi '.Carbon::parse($r->tanggal)->translatedFormat('j F Y').' disimpan.');
    }

    public function kasbon()
    {
        return view('gaji.kasbon', ['data' => Kasbon::with('karyawan')->orderBy('status')->latest('tanggal')->paginate(40), 'karyawan' => Karyawan::where('aktif', true)->orderBy('nama')->pluck('nama', 'id'), 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id')]);
    }

    public function simpanKasbon(Request $r)
    {
        $r->validate(['karyawan_id' => 'required|integer', 'tanggal' => 'required|date', 'jumlah' => 'required', 'akun_kas_id' => 'required|integer', 'keterangan' => 'nullable|string|max:255']);
        if (! Karyawan::whereKey($r->karyawan_id)->exists()) {
            throw new GalatAkuntansi('Karyawan tidak ditemukan.');
        }
        MesinGaji::kasbon($r->only('karyawan_id', 'tanggal', 'akun_kas_id', 'keterangan') + $this->uang($r, 'jumlah', 'cicilan'));

        return back()->with('pesan', 'Kasbon dicatat dan akan dipotong dari gaji.');
    }
}
