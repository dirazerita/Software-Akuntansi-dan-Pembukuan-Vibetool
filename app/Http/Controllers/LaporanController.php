<?php

namespace App\Http\Controllers;

use App\Akuntansi\Konteks;
use App\Laporan\Laporan;
use App\Laporan\Rakitan;
use App\Laporan\Saringan;
use App\Models\Anggaran;
use App\Models\Jurnal;
use App\Models\Kontak;
use App\Models\LaporanTersimpan;
use App\Models\Produk;
use App\Support\Ekspor;
use Illuminate\Http\Request;

class LaporanController extends Dasar
{
    public function index()
    {
        $daftar = [];
        foreach (Laporan::daftar() as $g => $isi) {
            foreach ($isi as $k => $x) {
                if (Konteks::boleh(Laporan::info($k)['izin'].'.lihat') || Konteks::boleh('laporan.lihat') && Laporan::info($k)['izin'] !== 'gaji') {
                    $daftar[$g][$k] = $x;
                }
            }
        }

        return view('laporan.index', ['daftar' => $daftar, 'tersimpan' => LaporanTersimpan::latest('id')->get()]);
    }

    private function izin(string $k, mixed $rakit = null): array
    {
        $i = Laporan::info($k);
        if ($k === 'rakitan') {
            $i['izin'] = Rakitan::izin(Rakitan::rapikan($rakit));
        }
        abort_unless(Konteks::boleh($i['izin'].'.lihat') || ($i['izin'] !== 'gaji' && Konteks::boleh('laporan.lihat')), 403, 'Peran Anda tidak punya izin melihat laporan ini.');

        return $i;
    }

    public function tampil(Request $r, string $k)
    {
        $i = $this->izin($k, $r->input('rakit'));
        $s = $r->only(['dari', 'sampai', 'banding', 'jumlah_banding', 'departemen_id', 'proyek_id', 'cabang_id', 'kontak_id', 'sales_id', 'produk_id', 'gudang_id', 'kategori_id', 'akun_id', 'sisi', 'jenis', 'basis', 'dimensi', 'anggaran_id', 'nol', 'rakit']);
        $r->validate(['dari' => 'nullable|date', 'sampai' => 'nullable|date', 'rakit' => 'nullable|string|max:8000']);
        $t = Laporan::buat($k, $s);
        $nama = str_replace('_', '-', $k).'-'.now()->format('Ymd');
        switch ($r->unduh) {
            case 'xlsx':
                return response(Ekspor::excel($t), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => "attachment; filename=\"{$nama}.xlsx\""]);
            case 'csv':
                return response(Ekspor::csv($t), 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => "attachment; filename=\"{$nama}.csv\""]);
            case 'pdf':
                return response(Ekspor::pdf($t), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$nama}.pdf\""]);
        }
        $x = new Saringan($s);
        $p = $i['saringan'];

        return view('laporan.tampil', ['tersimpan' => $r->tersimpan ? LaporanTersimpan::where('laporan', $k)->find($r->tersimpan) : null, 'k' => $k, 'i' => $i, 't' => $t, 's' => $x, 'dimensi' => self::dimensi(),
            'pilihan' => ['kontak' => in_array('kontak', $p) ? Kontak::orderBy('nama')->pluck('nama', 'id') : [], 'sales' => in_array('sales', $p) ? self::sales() : [], 'gudang' => in_array('gudang', $p) ? self::gudang() : [], 'produk' => in_array('produk', $p) ? Produk::where('jenis', 'barang')->orderBy('nama')->limit(3000)->get()->mapWithKeys(fn ($x) => [$x->id => $x->kode.' '.$x->namaLengkap()]) : [],
                'akun' => in_array('akun', $p) ? \App\Models\Akun::orderBy('kode')->get()->mapWithKeys(fn ($a) => [$a->id => $a->namaLengkap()]) : [], 'kategori' => in_array('kategori', $p) ? \App\Models\KategoriProduk::pluck('nama', 'id') : [], 'anggaran' => in_array('anggaran', $p) ? Anggaran::pluck('nama', 'id') : [], 'jenis' => Jurnal::JENIS]]);
    }

    public function simpan(Request $r, string $k)
    {
        $saringan = array_filter(json_decode((string) $r->saringan, true) ?: []);
        unset($saringan['tersimpan']);
        $this->izin($k, $saringan['rakit'] ?? null);
        $r->validate(['nama' => 'required|string|max:120', 'jadwal' => 'nullable|in:harian,mingguan,bulanan', 'penerima' => 'nullable|required_with:jadwal|string|max:500'], ['penerima.required_with' => 'Isi email penerima untuk laporan terjadwal.']);
        $isi = ['nama' => $r->nama, 'laporan' => $k, 'saringan' => $saringan, 'jadwal' => $r->jadwal ?: null, 'penerima' => $r->penerima, 'berikutnya' => $r->jadwal ? today()->addDay()->toDateString() : null];
        if ($r->timpa) {
            abort_unless(Konteks::boleh('laporan.buat'), 403);
            LaporanTersimpan::where('laporan', $k)->findOrFail($r->timpa)->update($isi);
        } else {
            LaporanTersimpan::create($isi + ['user_id' => auth()->id()]);
        }

        return $this->selesai('/laporan', 'Laporan disimpan.');
    }

    public function hapus(int $id)
    {
        LaporanTersimpan::findOrFail($id)->delete();

        return back()->with('pesan', 'Laporan tersimpan dihapus.');
    }
}
