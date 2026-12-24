<?php

namespace App\Http\Controllers;

use App\Akuntansi\Konteks;
use App\Akuntansi\PembuatPerusahaan;
use App\Models\Anggota;
use App\Models\Perusahaan;
use App\Support\DataContoh;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PerusahaanController extends Dasar
{
    public function form(Request $r)
    {
        return view('pengaturan.perusahaan-baru', ['punya' => Anggota::where('user_id', $r->user()->id)->with('perusahaan')->get()->pluck('perusahaan')]);
    }

    public function simpan(Request $r)
    {
        $d = $r->validate(['nama' => 'required|string|max:190', 'bentuk_usaha' => ['required', Rule::in(array_keys(Perusahaan::BENTUK))], 'bidang' => ['required', Rule::in(array_keys(Perusahaan::BIDANG))], 'bulan_awal' => 'required|integer|between:1,12', 'metode_hpp' => 'required|in:rata,fifo', 'tanggal_terdaftar' => 'nullable|date', 'induk_id' => 'nullable|integer']);
        if ($d['induk_id'] ?? null) {
            abort_unless(Anggota::where('user_id', $r->user()->id)->where('perusahaan_id', $d['induk_id'])->whereHas('peran', fn ($q) => $q->withoutGlobalScopes()->where('pemilik', true))->exists(), 403);
        }
        PembuatPerusahaan::buat($d + ['pkp' => $r->boolean('pkp')], $r->user());

        return $this->selesai('/', 'Buku perusahaan siap dipakai.');
    }

    public function contoh(Request $r)
    {
        set_time_limit(300);
        DataContoh::buat($r->user());

        return $this->selesai('/', 'Perusahaan contoh siap. Isinya data karangan, bebas diubah dan dihapus.');
    }

    public function ganti(Request $r, int $id)
    {
        $a = Anggota::where('user_id', $r->user()->id)->where('perusahaan_id', $id)->firstOrFail();
        abort_unless($a->berlaku(), 403, 'Akses Anda ke perusahaan ini sudah berakhir.');
        $r->user()->update(['perusahaan_terakhir_id' => $id]);

        return redirect('/');
    }

    /** Hapus seluruh buku perusahaan. Nama harus diketik ulang. */
    public function hapus(Request $r)
    {
        $p = Konteks::perusahaan();
        abort_unless(Konteks::anggota()->peran->pemilik, 403, 'Hanya pemilik yang bisa menghapus perusahaan.');
        if (trim((string) $r->nama) !== $p->nama) {
            return back()->with('galat', 'Nama yang diketik tidak sama. Perusahaan tidak dihapus.');
        }
        DB::transaction(fn () => \App\Support\Cadangan::kosongkan($p));

        return redirect('/')->with('pesan', "{$p->nama} dihapus.");
    }
}
