<?php

namespace App\Http\Controllers;

use App\Akuntansi\Konteks;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\MesinPembayaran;
use App\Akuntansi\Uang;
use App\Laporan\Laporan;
use App\Models\Akun;
use App\Models\Dokumen;
use App\Models\Kontak;
use App\Models\Produk;
use Illuminate\Http\Request;

/** API REST. Uang dan jumlah dikirim dan diterima sebagai teks desimal biasa, misalnya "1250000.50". */
class ApiController extends Dasar
{
    private static function qty(int $n): string
    {
        return rtrim(rtrim(sprintf('%s%d.%04d', $n < 0 ? '-' : '', intdiv(abs($n), 10000), abs($n) % 10000), '0'), '.');
    }

    private function izin(string $i): void
    {
        abort_unless(Konteks::boleh($i), 403, 'Peran pemilik kunci tidak punya izin untuk ini.');
    }

    private function halaman($q, callable $bentuk): array
    {
        $p = $q->paginate(min(200, max(1, (int) request('per_halaman', 50))));

        return ['data' => $p->getCollection()->map($bentuk)->all(), 'halaman' => $p->currentPage(), 'jumlah_halaman' => $p->lastPage(), 'jumlah' => $p->total()];
    }

    public function saya(): array
    {
        $u = Konteks::perusahaan();

        return ['perusahaan' => ['id' => $u->id, 'nama' => $u->nama, 'mata_uang' => $u->mata_uang, 'pkp' => $u->pkp], 'peran' => Konteks::anggota()->peran->nama];
    }

    private static function bentukKontak(Kontak $k): array
    {
        return $k->only('id', 'kode', 'nama', 'pelanggan', 'pemasok', 'email', 'telepon', 'alamat', 'kota', 'npwp', 'nik', 'termin_hari', 'aktif') + ['batas_kredit' => Uang::polos($k->batas_kredit)];
    }

    public function kontak(Request $r)
    {
        $this->izin('kontak.lihat');

        return $this->halaman(Kontak::when($r->q, fn ($q, $c) => $q->where('nama', 'like', "%{$c}%"))->orderBy('id'), self::bentukKontak(...));
    }

    public function simpanKontak(Request $r, ?int $id = null)
    {
        $this->izin('kontak.buat');
        $d = $r->validate(['kode' => 'nullable|string|max:40', 'nama' => ($id ? 'sometimes|' : '').'required|string|max:255', 'pelanggan' => 'boolean', 'pemasok' => 'boolean', 'email' => 'nullable|email', 'telepon' => 'nullable|string|max:40', 'alamat' => 'nullable|string|max:1000', 'kota' => 'nullable|string|max:120', 'npwp' => 'nullable|digits_between:15,16', 'nik' => 'nullable|digits:16', 'termin_hari' => 'integer|between:0,3650', 'batas_kredit' => 'numeric|min:0', 'aktif' => 'boolean']);
        if (isset($d['batas_kredit'])) {
            $d['batas_kredit'] = Uang::urai((float) $d['batas_kredit']);
        }
        if (($d['kode'] ?? null) && Kontak::where('kode', $d['kode'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
            throw new \App\Akuntansi\GalatAkuntansi('Kode kontak sudah dipakai.');
        }
        $k = $id ? tap(Kontak::findOrFail($id))->update($d) : Kontak::create($d + ['kode' => \App\Akuntansi\Nomor::berikut('kontak'), 'pelanggan' => ! ($d['pemasok'] ?? false)]);

        return response()->json(self::bentukKontak($k->fresh()), $id ? 200 : 201);
    }

    public function produk(Request $r)
    {
        $this->izin('persediaan.lihat');

        return $this->halaman(Produk::when($r->q, fn ($q, $c) => $q->where(fn ($x) => $x->where('nama', 'like', "%{$c}%")->orWhere('kode', $c)->orWhere('barcode', $c)))->orderBy('id'), fn ($p) => $p->only('id', 'kode', 'barcode', 'nama', 'varian', 'jenis', 'satuan', 'aktif') + ['harga_jual' => Uang::polos($p->harga_jual), 'harga_beli' => Uang::polos($p->harga_beli), 'stok' => self::qty($p->stok), 'nilai_stok' => Uang::polos($p->nilai_stok)]);
    }

    public function daftarAkun()
    {
        $this->izin('akuntansi.lihat');

        return ['data' => Akun::orderBy('kode')->get()->map(fn ($a) => $a->only('id', 'kode', 'nama', 'tipe', 'induk_id', 'aktif') + ['saldo' => Uang::polos(MesinJurnal::saldo($a->id))])];
    }

    private static function bentukDokumen(Dokumen $d, bool $rinci = false): array
    {
        $h = $d->only('id', 'jenis', 'nomor', 'kontak_id', 'mata_uang', 'referensi', 'status') + ['tanggal' => $d->tanggal->toDateString(), 'jatuh_tempo' => $d->jatuh_tempo?->toDateString(), 'kontak' => $d->namaKontak(), 'dpp' => Uang::polos($d->dpp), 'pajak' => Uang::polos($d->pajak), 'total' => Uang::polos($d->total), 'sisa' => Uang::polos($d->sisa())];

        return $rinci ? $h + ['baris' => $d->baris->map(fn ($b) => $b->only('id', 'produk_id', 'akun_id', 'deskripsi', 'satuan', 'pajak_id') + ['qty' => self::qty($b->qty), 'harga' => Uang::polos($b->harga), 'jumlah' => Uang::polos($b->jumlah), 'dpp' => Uang::polos($b->dpp), 'pajak' => Uang::polos($b->pajak)])->all()] : $h;
    }

    public function dokumen(Request $r, string $jenis)
    {
        DokumenController::izin($jenis, 'lihat');
        $r->validate(['dari' => 'nullable|date', 'sampai' => 'nullable|date']);

        return $this->halaman(Dokumen::with('kontak')->where('jenis', $jenis)->when($r->status, fn ($q, $s) => $q->where('status', $s))->when($r->dari, fn ($q) => $q->where('tanggal', '>=', $r->date('dari')->toDateString()))->when($r->sampai, fn ($q) => $q->where('tanggal', '<=', $r->date('sampai')->toDateString()))->orderByDesc('id'), fn ($d) => self::bentukDokumen($d));
    }

    public function lihatDokumen(string $jenis, int $id)
    {
        DokumenController::izin($jenis, 'lihat');

        return self::bentukDokumen(Dokumen::with('kontak', 'baris')->where('jenis', $jenis)->findOrFail($id), true);
    }

    public function buatDokumen(Request $r, string $jenis)
    {
        DokumenController::izin($jenis, 'buat');
        $d = MesinDokumen::simpan(['jenis' => $jenis] + DokumenController::olah(DokumenController::periksa($r)), ! $r->boolean('draf'));

        return response()->json(self::bentukDokumen($d->fresh(['kontak', 'baris']), true), 201);
    }

    public function batalDokumen(Request $r, string $jenis, int $id)
    {
        DokumenController::izin($jenis, 'hapus');
        $d = Dokumen::where('jenis', $jenis)->findOrFail($id);
        MesinDokumen::batal($d, $r->input('alasan'));

        return self::bentukDokumen($d->fresh(['kontak', 'baris']));
    }

    public function bayar(Request $r)
    {
        $this->izin('kas.buat');
        $d = $r->validate(['arah' => 'required|in:terima,bayar', 'tanggal' => 'required|date', 'kontak_id' => 'nullable|integer', 'akun_kas_id' => 'required|integer', 'metode' => 'nullable|string|max:30', 'referensi' => 'nullable|string|max:100', 'uang_muka' => 'nullable|numeric|min:0', 'biaya_admin' => 'nullable|numeric|min:0', 'alokasi' => 'array|max:200', 'alokasi.*.dokumen_id' => 'required|integer', 'alokasi.*.jumlah' => 'required|numeric|gt:0']);
        if (in_array($d['metode'] ?? '', ['nota', 'uang_muka', 'giro'], true)) {
            throw new \App\Akuntansi\GalatAkuntansi('Metode ini hanya bisa dipakai di aplikasi.');
        }
        foreach (['uang_muka', 'biaya_admin'] as $k) {
            $d[$k] = Uang::urai((float) ($d[$k] ?? 0));
        }
        $d['alokasi'] = array_map(fn ($a) => ['dokumen_id' => $a['dokumen_id'], 'jumlah' => Uang::urai((float) $a['jumlah'])], $d['alokasi'] ?? []);
        $b = MesinPembayaran::simpan($d);

        return response()->json(['id' => $b->id, 'nomor' => $b->nomor, 'tanggal' => $b->tanggal->toDateString(), 'jumlah' => Uang::polos($b->jumlah)], 201);
    }

    public function jurnal(Request $r)
    {
        $this->izin('akuntansi.buat');
        $d = $r->validate(['tanggal' => 'required|date', 'keterangan' => 'nullable|string|max:1000', 'baris' => 'required|array|min:2|max:300', 'baris.*.akun_id' => 'required|integer', 'baris.*.debit' => 'nullable|numeric|min:0', 'baris.*.kredit' => 'nullable|numeric|min:0', 'baris.*.keterangan' => 'nullable|string|max:500']);
        $j = MesinJurnal::tulis(['tanggal' => $d['tanggal'], 'jenis' => 'umum', 'keterangan' => $d['keterangan'] ?? ''], array_map(fn ($b) => ['akun_id' => Akun::findOrFail($b['akun_id'])->id, 'debit' => Uang::urai((float) ($b['debit'] ?? 0)), 'kredit' => Uang::urai((float) ($b['kredit'] ?? 0)), 'keterangan' => $b['keterangan'] ?? null], $d['baris']));

        return response()->json(['id' => $j->id, 'nomor' => $j->nomor, 'tanggal' => $j->tanggal->toDateString()], 201);
    }

    public function laporan(Request $r, string $kunci)
    {
        $i = Laporan::info($kunci)['izin'];
        abort_unless(Konteks::boleh("{$i}.lihat") || ($i !== 'gaji' && Konteks::boleh('laporan.lihat')), 403, 'Peran pemilik kunci tidak punya izin untuk ini.');
        $r->validate(['dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        $t = Laporan::buat($kunci, $r->query());
        $nilai = fn ($v, $tipe) => $v === null ? null : match ($tipe) { 'uang' => Uang::polos((int) $v), 'qty', 'persen' => self::qty((int) $v), default => $v };

        return ['judul' => $t->judul, 'keterangan' => $t->sub, 'kolom' => array_map(fn ($k) => ['label' => $k[0], 'tipe' => $k[1]], $t->kolom), 'baris' => array_map(fn ($b) => ['jenis' => $b['jenis'], 'tingkat' => $b['level'], 'nilai' => array_map(fn ($i) => $nilai($b['sel'][$i] ?? null, $t->kolom[$i][1]), array_keys($t->kolom))], $t->baris), 'catatan' => $t->catatan];
    }
}
