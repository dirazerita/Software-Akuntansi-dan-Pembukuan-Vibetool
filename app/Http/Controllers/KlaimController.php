<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\Persetujuan;
use App\Akuntansi\Uang;
use App\Models\Dokumen;
use App\Models\Kontak;
use App\Models\Lampiran;
use App\Models\Pemberitahuan;
use App\Models\Proyek;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Karyawan mengajukan uang yang sudah dipakainya untuk usaha. Klaim menjadi draf Biaya sampai diperiksa bagian keuangan. */
class KlaimController extends Dasar
{
    private function milikSaya()
    {
        return Dokumen::where('jenis', 'biaya')->where('dibuat_oleh', auth()->id())->where('meta->klaim', true);
    }

    public function index()
    {
        $data = $this->milikSaya()->with('baris.akun')->latest('id')->paginate(30);

        return view('klaim', [
            'data' => $data, 'nota' => Lampiran::where('sumber_type', 'Dokumen')->whereIn('sumber_id', $data->pluck('id'))->get()->keyBy('sumber_id'),
            'akun' => collect(self::akun(['beban', 'beban_lain']))->pluck('label', 'id'), 'proyek' => Proyek::where('aktif', true)->orderBy('nama')->pluck('nama', 'id'),
        ]);
    }

    public function simpan(Request $r)
    {
        $r->merge($this->uang($r, 'jumlah'));
        $d = $r->validate([
            'tanggal' => 'required|date|before_or_equal:today', 'akun_id' => 'required|integer', 'jumlah' => 'required|integer|min:100', 'keterangan' => 'required|string|max:255', 'proyek_id' => 'nullable|integer',
            'nota' => 'nullable|file|max:15360|mimes:jpg,jpeg,png,webp,pdf',
        ], ['nota.mimes' => 'Nota berupa foto atau PDF.', 'nota.max' => 'Ukuran nota paling besar 15 MB.', 'tanggal.before_or_equal' => 'Tanggalnya belum terjadi.']);
        if (! in_array((int) $d['akun_id'], array_column(self::akun(['beban', 'beban_lain']), 'id'), true)) {
            throw new GalatAkuntansi('Pilih jenis biayanya.');
        }
        $u = $r->user();
        $dok = DB::transaction(function () use ($d, $u) {
            $k = Kontak::where('karyawan', true)->where('email', $u->email)->first() ?? Kontak::create(['nama' => $u->name, 'email' => $u->email, 'karyawan' => true]);
            $x = MesinDokumen::simpan([
                'jenis' => 'biaya', 'tanggal' => $d['tanggal'], 'kontak_id' => $k->id, 'proyek_id' => $d['proyek_id'] ?? null, 'catatan' => "Klaim dari {$u->name}",
                'baris' => [['akun_id' => (int) $d['akun_id'], 'deskripsi' => $d['keterangan'], 'qty' => 10000, 'harga' => $d['jumlah']]],
            ], false);
            $x->update(['meta' => ($x->meta ?? []) + ['klaim' => true]]);
            if (Persetujuan::perlu($x)) {
                Persetujuan::minta($x);
                $x->update(['status' => 'menunggu']);
            } else {
                Pemberitahuan::create(['jenis' => 'persetujuan', 'judul' => "Klaim {$u->name} perlu diperiksa", 'isi' => $d['keterangan'].', '.Uang::rp($d['jumlah']), 'tautan' => "/dokumen/{$x->id}"]);
            }

            return $x;
        });
        if ($f = $r->file('nota')) {
            Lampiran::create(['sumber_type' => 'Dokumen', 'sumber_id' => $dok->id, 'nama' => mb_substr($f->getClientOriginalName(), 0, 200), 'berkas' => $f->store('lampiran/'.Konteks::id()), 'mime' => $f->getMimeType(), 'ukuran' => $f->getSize(), 'user_id' => $u->id]);
        }

        return $this->selesai('/klaim', 'Klaim dikirim untuk diperiksa.');
    }

    public function nota(int $id)
    {
        $l = Lampiran::where('sumber_type', 'Dokumen')->where('sumber_id', $this->milikSaya()->findOrFail($id)->id)->firstOrFail();
        abort_unless(Storage::exists($l->berkas), 404);

        return Storage::response($l->berkas, $l->nama, ['Content-Type' => $l->mime]);
    }

    /** Kabar untuk karyawan: apa yang terjadi pada klaimnya. */
    public static function status(Dokumen $d): array
    {
        return match (true) {
            in_array($d->status, ['draf', 'menunggu'], true) => ['Sedang diperiksa', 'kuning'], $d->status === 'lunas' => ['Sudah diganti', 'hijau'], in_array($d->status, ['ditolak', 'batal'], true) => ['Ditolak', 'merah'],
            default => ['Disetujui, belum dibayar', 'biru'],
        };
    }
}
