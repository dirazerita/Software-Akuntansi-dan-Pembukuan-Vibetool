<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Models\Akun;
use App\Models\JejakAudit;
use App\Models\Perusahaan;
use App\Models\Sambungan;
use App\Sambungan\Bank\Snap;
use App\Sambungan\Daftar;
use App\Sambungan\Pelaksana;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Sambungan ke bank, toko daring, dan pajak dengan akun milik pengguna. */
class SambunganController extends Dasar
{
    public const JEDA = ['15' => 'Tiap 15 menit', '60' => 'Tiap jam', '180' => 'Tiap 3 jam', '360' => 'Tiap 6 jam', '1440' => 'Sekali sehari'];

    public function index()
    {
        return view('sambungan.index', ['ada' => Sambungan::with('akun')->orderBy('id')->get()->groupBy('golongan')]);
    }

    public function form(Request $r, ?string $golongan = null, ?string $penyedia = null, ?int $id = null)
    {
        $s = $id ? Sambungan::findOrFail($id) : new Sambungan(['golongan' => $golongan, 'penyedia' => $penyedia]);
        abort_unless(isset(Daftar::penyedia($s->golongan)[$s->penyedia]), 404);

        return view('sambungan.form', ['s' => $s, 'k' => Daftar::kelas($s->golongan, $s->penyedia), 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'pilihan' => session('pilihan_sambungan', []),
            'publik' => $s->penyedia === 'snap' && ($s->isi['kunci_pribadi'] ?? '') ? Snap::publik($s->isi['kunci_pribadi']) : null]);
    }

    public function simpan(Request $r, ?string $golongan = null, ?string $penyedia = null, ?int $id = null)
    {
        $s = $id ? Sambungan::findOrFail($id) : new Sambungan(['golongan' => $golongan, 'penyedia' => $penyedia, 'kode' => Str::random(40)]);
        $k = Daftar::penyedia($s->golongan)[$s->penyedia] ?? abort(404);
        $r->validate(['nama' => 'required|string|max:120', 'akun_id' => 'nullable|integer', 'mulai' => 'nullable|date|before_or_equal:today', 'jeda' => 'nullable|in:'.implode(',', array_keys(self::JEDA))]);
        $lama = $s->isi ?? [];
        // Isian lain, seperti token toko, diurus oleh penyedianya sendiri.
        $isi = $lama;
        foreach ($k::isian() as $x) {
            [$n, , $t] = $x;
            if ($t === 'centang') {
                $isi[$n] = $r->boolean($n);

                continue;
            }
            $v = trim((string) $r->input($n));
            if (in_array($t, ['rahasia', 'kunci'], true) && $v === '') {
                continue;
            }
            if (is_array($t) && $v !== '' && ! isset($t[$v])) {
                throw new GalatAkuntansi('Pilihan itu tidak dikenal.');
            }
            $isi[$n] = mb_substr($v, 0, $t === 'kunci' ? 8000 : 1000);
        }
        if ($s->golongan !== 'pajak' && $r->filled('akun_id')) {
            Akun::kas()->findOrFail($r->akun_id);
        }
        $meta = ($s->meta ?? []);
        if ($r->filled('mulai')) {
            $meta['mulai'] = $r->mulai;
        }
        $meta['mulai'] ??= today()->toDateString();
        $meta['jeda'] = (int) ($r->jeda ?: ($meta['jeda'] ?? 60));
        foreach (['cocokkan', 'catat', 'percobaan'] as $c) {
            if ($r->has($c)) {
                $meta[$c] = $r->boolean($c);
            }
        }
        $s->fill(['nama' => $r->nama, 'akun_id' => $r->akun_id ?: null, 'isi' => $isi, 'meta' => $meta, 'aktif' => false]);
        $aktif = $r->boolean('aktif');
        if ($aktif) {
            if ($kurang = Daftar::lengkap($s)) {
                $s->save();

                return redirect("/sambungan/{$s->id}")->with('galat', "Tersimpan, tetapi belum aktif. Isi {$kurang} dulu.");
            }
            if ($s->golongan === 'toko' && ! Daftar::buat($s)->sudahMasuk()) {
                $s->save();

                return redirect("/sambungan/{$s->id}")->with('galat', 'Tersimpan, tetapi belum aktif. Masuk ke '.$k::LABEL.' dulu.');
            }
            if ($s->golongan === 'bank' && ! $s->akun_id) {
                throw new GalatAkuntansi('Pilih akun kas atau bank tempat mutasinya dicatat.');
            }
        }
        $s->fill(['aktif' => $aktif, 'galat' => null])->save();
        JejakAudit::catat($id ? 'ubah' : 'buat', $s, null, ['nama' => $s->nama, 'penyedia' => $s->penyedia, 'aktif' => $aktif]);

        return $this->selesai("/sambungan/{$s->id}", $aktif ? "{$s->nama} aktif." : "{$s->nama} disimpan dan belum aktif.");
    }

    public function aksi(Request $r, int $id, string $aksi)
    {
        $s = Sambungan::findOrFail($id);
        switch ($aksi) {
            case 'uji':
                return back()->with('pesan', $s->penyedia()->uji());
            case 'daftar':
                $p = $s->penyedia()->pilihan();

                return back()->with($p ? ['pilihan_sambungan' => $p, 'pesan' => count($p).' pilihan ditemukan. Pilih salah satu, lalu simpan.'] : ['galat' => 'Belum ada yang bisa dipilih di akun itu.']);
            case 'kunci':
                abort_unless($s->penyedia === 'snap', 404);
                $s->simpanIsi(['kunci_pribadi' => Snap::kunciBaru()['pribadi']]);

                return back()->with('pesan', 'Pasangan kunci baru dibuat. Kirim kunci publiknya ke bank.');
            case 'hapus':
                JejakAudit::catat('hapus', $s, ['nama' => $s->nama, 'penyedia' => $s->penyedia], null);
                $s->delete();

                return $this->selesai('/sambungan', 'Sambungan dihapus. Data yang sudah masuk tetap ada.');
        }
        abort(404);
    }

    /** Antar pengguna ke halaman izin marketplace. */
    public function masuk(int $id)
    {
        $s = Sambungan::findOrFail($id);
        abort_unless($s->golongan === 'toko', 404);
        if ($kurang = Daftar::lengkap($s)) {
            throw new GalatAkuntansi("Isi {$kurang} dulu, lalu simpan.");
        }
        session(['tanda_toko' => [$id, $t = Str::random(32)]]);

        return redirect()->away($s->penyedia()->alamatMasuk(url("/sambungan/{$id}/kembali"), $t));
    }

    /** Kembali dari halaman izin. Di aplikasi komputer, alamatnya bisa ditempel sendiri. */
    public function kembali(Request $r, int $id)
    {
        $s = Sambungan::findOrFail($id);
        $q = $r->query();
        if ($r->isMethod('post')) {
            $r->validate(['alamat' => 'required|string|max:2000']);
            parse_str((string) parse_url(trim($r->alamat), PHP_URL_QUERY), $q);
        }
        $tanda = session()->pull('tanda_toko');
        if (! $tanda || $tanda[0] !== $id || ! hash_equals($tanda[1], (string) ($q['tanda'] ?? $q['state'] ?? ''))) {
            return redirect("/sambungan/{$id}")->with('galat', 'Izin dari marketplace tidak cocok dengan permintaan Anda. Ulangi dari tombol Masuk.');
        }
        $s->penyedia()->terimaMasuk(array_filter($q, 'is_scalar'));
        $s->fresh()->update(['aktif' => true, 'galat' => null]);

        return $this->selesai("/sambungan/{$id}", $s->label().' terhubung dan aktif.');
    }

    /** Ambil sekarang; boleh oleh yang mengurus kas atau penjualan. */
    public function tarik(int $id)
    {
        $s = Sambungan::findOrFail($id);
        abort_unless(Konteks::boleh(['bank' => 'kas.buat', 'toko' => 'penjualan.buat', 'pajak' => 'pajak.buat'][$s->golongan]), 403);

        return back()->with('pesan', Pelaksana::sinkron($s));
    }

    /** Layanan luar memberi tahu ada data baru. Isinya tidak dipercaya; data tetap diambil sendiri dari layanan itu. */
    public function kabar(Request $r, string $kode)
    {
        $s = Konteks::tanpaBatas(fn () => Sambungan::where('kode', $kode)->where('aktif', true)->first());
        if (! $s) {
            return response()->json(['ok' => false], 404);
        }

        return Konteks::untuk(Perusahaan::findOrFail($s->perusahaan_id), function () use ($s, $r) {
            if (! $s->penyedia()->kabarSah($r)) {
                return response()->json(['ok' => false], 403);
            }
            $id = $s->id;
            $usaha = $s->perusahaan_id;
            // Jawab dulu, supaya layanan luar tidak menunggu dan mengulang.
            app()->terminating(fn () => Konteks::untuk(Perusahaan::findOrFail($usaha), function () use ($id) {
                try {
                    Pelaksana::sinkron(Sambungan::findOrFail($id));
                } catch (GalatAkuntansi) {
                    // Sudah tercatat di sambungannya.
                }
            }));

            return response()->json(['ok' => true]);
        });
    }
}
