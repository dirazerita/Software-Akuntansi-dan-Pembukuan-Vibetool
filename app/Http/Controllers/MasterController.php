<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\Nomor;
use App\Akuntansi\Tarif;
use App\Akuntansi\Uang;
use App\Models as M;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Data induk dengan pola sama: daftar, cari, tambah, ubah, hapus.
 * Kolom isian: [nama, label, tipe, opsi]. Tipe: teks, area, uang, qty, persen, kurs, bulat, tanggal, centang, pilih, email, rahasia.
 */
class MasterController extends Dasar
{
    public static function definisi(string $k): array
    {
        $akun = fn (?array $t = null) => fn () => collect(self::akun($t))->pluck('label', 'id');
        $kontak = fn (string $j) => fn () => M\Kontak::where($j, true)->where('aktif', true)->orderBy('nama')->pluck('nama', 'id');
        $semua = [
            'kontak' => ['Kontak', 'kontak', M\Kontak::class, 'kontak', ['nama', 'kode', 'email', 'telepon', 'npwp'], ['kode' => 'Kode', 'nama' => 'Nama', 'telepon' => 'Telepon', 'kota' => 'Kota'], [
                ['nama', 'Nama', 'teks', ['wajib' => 1, 'lebar' => 2]], ['kode', 'Kode', 'teks', ['petunjuk' => 'Kosongkan agar dibuat otomatis']],
                ['pelanggan', 'Pelanggan', 'centang'], ['pemasok', 'Pemasok', 'centang'], ['karyawan', 'Karyawan', 'centang'], ['sales', 'Tenaga penjual', 'centang'],
                ['penanggung_jawab', 'Nama orang yang dihubungi', 'teks'], ['kategori', 'Kategori', 'teks'], ['email', 'Email', 'email'], ['telepon', 'Telepon atau WhatsApp', 'teks'], ['kota', 'Kota', 'teks'],
                ['alamat', 'Alamat tagihan', 'area', ['lebar' => 3]], ['alamat_kirim', 'Alamat pengiriman', 'area', ['lebar' => 3]],
                ['npwp', 'NPWP (16 digit)', 'teks', ['aturan' => 'nullable|digits_between:15,16']], ['nik', 'NIK', 'teks', ['aturan' => 'nullable|digits:16']], ['nitku', 'NITKU (22 digit)', 'teks', ['aturan' => 'nullable|digits:22']],
                ['termin_hari', 'Jatuh tempo setelah (hari)', 'bulat'], ['batas_kredit', 'Batas kredit', 'uang', ['petunjuk' => '0 berarti tanpa batas']], ['level_harga_id', 'Level harga', 'pilih', ['dari' => fn () => M\LevelHarga::pluck('nama', 'id')]],
                ['sales_id', 'Tenaga penjual tetap', 'pilih', ['dari' => $kontak('sales')]], ['komisi_persen', 'Komisi, bila ia tenaga penjual (%)', 'persen'],
                ['bahasa', 'Bahasa faktur dan portal', 'pilih', ['dari' => ['en' => 'English'], 'kosong' => 'Bahasa Indonesia']], ['catatan', 'Catatan', 'area', ['lebar' => 3]], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ], ['entitas' => 'kontak', 'lihat' => '/kontak/']],
            'gudang' => ['Gudang', 'gudang', M\Gudang::class, 'persediaan', ['nama', 'kode'], ['kode' => 'Kode', 'nama' => 'Nama', 'jenis' => 'Jenis'], [
                ['nama', 'Nama', 'teks', ['wajib' => 1]], ['kode', 'Kode', 'teks'], ['jenis', 'Jenis', 'pilih', ['dari' => ['biasa' => 'Gudang sendiri', 'konsinyasi' => 'Titipan di tempat lain (konsinyasi)'], 'wajib' => 1]],
                ['cabang_id', 'Cabang', 'pilih', ['dari' => fn () => M\Cabang::pluck('nama', 'id')]], ['alamat', 'Alamat', 'area', ['lebar' => 3]], ['utama', 'Gudang utama', 'centang'], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ]],
            'kategori' => ['Kategori produk', 'kategori', M\KategoriProduk::class, 'persediaan', ['nama'], ['nama' => 'Nama'], [
                ['nama', 'Nama', 'teks', ['wajib' => 1]], ['akun_penjualan_id', 'Akun penjualan', 'pilih', ['dari' => $akun(['pendapatan'])]], ['akun_hpp_id', 'Akun beban pokok', 'pilih', ['dari' => $akun(['hpp', 'beban'])]], ['akun_persediaan_id', 'Akun persediaan', 'pilih', ['dari' => $akun(['persediaan'])]],
            ]],
            'level-harga' => ['Level harga', 'level-harga', M\LevelHarga::class, 'persediaan', ['nama'], ['nama' => 'Nama', 'diskon_persen' => 'Diskon'], [
                ['nama', 'Nama', 'teks', ['wajib' => 1]], ['diskon_persen', 'Diskon dari harga jual (%)', 'persen', ['petunjuk' => 'Harga khusus per produk bisa diatur di halaman produk']], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ]],
            'cabang' => ['Cabang', 'cabang', M\Cabang::class, 'pengaturan', ['nama', 'kode'], ['kode' => 'Kode', 'nama' => 'Nama'], [['nama', 'Nama', 'teks', ['wajib' => 1]], ['kode', 'Kode', 'teks'], ['alamat', 'Alamat', 'area', ['lebar' => 3]], ['aktif', 'Aktif', 'centang', ['awal' => 1]]]],
            'departemen' => ['Departemen', 'departemen', M\Departemen::class, 'pengaturan', ['nama', 'kode'], ['kode' => 'Kode', 'nama' => 'Nama'], [['nama', 'Nama', 'teks', ['wajib' => 1]], ['kode', 'Kode', 'teks'], ['aktif', 'Aktif', 'centang', ['awal' => 1]]]],
            'proyek' => ['Proyek', 'proyek', M\Proyek::class, 'proyek', ['nama', 'kode'], ['kode' => 'Kode', 'nama' => 'Nama', 'nilai_kontrak' => 'Nilai kontrak', 'status' => 'Status'], [
                ['nama', 'Nama', 'teks', ['wajib' => 1, 'lebar' => 2]], ['kode', 'Kode', 'teks'], ['kontak_id', 'Pelanggan', 'pilih', ['dari' => $kontak('pelanggan')]], ['mulai', 'Mulai', 'tanggal'], ['selesai', 'Target selesai', 'tanggal'],
                ['nilai_kontrak', 'Nilai kontrak', 'uang'], ['anggaran_biaya', 'Anggaran biaya (RAB)', 'uang'], ['retensi_persen', 'Retensi (%)', 'persen'],
                ['status', 'Status', 'pilih', ['dari' => ['rencana' => 'Rencana', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'batal' => 'Batal'], 'wajib' => 1, 'awal' => 'berjalan']], ['catatan', 'Catatan', 'area', ['lebar' => 3]], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ], ['lihat' => '/proyek/']],
            'pajak' => ['Jenis pajak', 'jenis-pajak', M\Pajak::class, 'pajak', ['nama'], ['nama' => 'Nama', 'tarif' => 'Tarif', 'kode_transaksi' => 'Kode', 'dasar_hukum' => 'Dasar'], [
                ['nama', 'Nama', 'teks', ['wajib' => 1, 'lebar' => 2]], ['jenis', 'Jenis', 'pilih', ['dari' => ['ppn' => 'PPN', 'pph23' => 'PPh 23', 'pph42' => 'PPh 4 ayat 2', 'pph22' => 'PPh 22', 'lain' => 'Lainnya'], 'wajib' => 1]],
                ['tarif', 'Tarif (%)', 'persen', ['wajib' => 1]], ['dpp_pembilang', 'DPP nilai lain, pembilang', 'bulat', ['awal' => 1, 'petunjuk' => 'PPN umum: 11']], ['dpp_penyebut', 'DPP nilai lain, penyebut', 'bulat', ['awal' => 1, 'petunjuk' => 'PPN umum: 12']],
                ['pemotongan', 'Pajak pemotongan (mengurangi yang dibayar)', 'centang'], ['akun_jual_id', 'Akun saat menjual', 'pilih', ['dari' => $akun(), 'wajib' => 1]], ['akun_beli_id', 'Akun saat membeli', 'pilih', ['dari' => $akun(), 'wajib' => 1]],
                ['kode_transaksi', 'Kode transaksi faktur pajak', 'pilih', ['dari' => fn () => collect(Tarif::data('ppn.kode_transaksi'))->map(fn ($v, $k) => "{$k} {$v}")]], ['kode_objek', 'Kode objek pajak', 'teks'], ['dasar_hukum', 'Dasar hukum', 'teks'], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ]],
            'kurs' => ['Kurs mata uang', 'kurs', M\Kurs::class, 'akuntansi', ['mata_uang'], ['tanggal' => 'Tanggal', 'mata_uang' => 'Mata uang', 'nilai' => 'Kurs'], [
                ['mata_uang', 'Kode mata uang', 'teks', ['wajib' => 1, 'aturan' => 'required|alpha|size:3', 'petunjuk' => 'Misalnya USD, SGD, CNY']], ['tanggal', 'Berlaku mulai', 'tanggal', ['wajib' => 1]], ['nilai', 'Nilai dalam rupiah', 'kurs', ['wajib' => 1]],
            ]],
            'aturan-bank' => ['Aturan mutasi bank', 'aturan-bank', M\AturanBank::class, 'kas', ['nama', 'mengandung'], ['urutan' => 'Urutan', 'nama' => 'Nama', 'mengandung' => 'Kata kunci'], [
                ['nama', 'Nama', 'teks', ['wajib' => 1]], ['mengandung', 'Bila keterangan mengandung', 'teks', ['wajib' => 1, 'petunjuk' => 'Beberapa kata kunci dipisah tanda |']], ['arah', 'Arah', 'pilih', ['dari' => ['keduanya' => 'Masuk dan keluar', 'masuk' => 'Uang masuk', 'keluar' => 'Uang keluar'], 'wajib' => 1]],
                ['akun_id', 'Catat ke akun', 'pilih', ['dari' => $akun(), 'wajib' => 1]], ['kontak_id', 'Kontak', 'pilih', ['dari' => fn () => M\Kontak::orderBy('nama')->pluck('nama', 'id')]], ['urutan', 'Urutan', 'bulat', ['awal' => 10]], ['otomatis', 'Langsung catat saat impor', 'centang'], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ]],
            'karyawan' => ['Karyawan', 'karyawan', M\Karyawan::class, 'gaji', ['nama', 'nip', 'jabatan'], ['nip' => 'NIP', 'nama' => 'Nama', 'jabatan' => 'Jabatan', 'gaji_pokok' => 'Gaji pokok'], [
                ['nama', 'Nama', 'teks', ['wajib' => 1, 'lebar' => 2]], ['nip', 'Nomor induk', 'teks'], ['nik', 'NIK', 'teks', ['aturan' => 'nullable|digits:16']], ['npwp', 'NPWP', 'teks', ['aturan' => 'nullable|digits_between:15,16']], ['jabatan', 'Jabatan', 'teks'], ['departemen_id', 'Departemen', 'pilih', ['dari' => fn () => M\Departemen::pluck('nama', 'id')]],
                ['status_kerja', 'Status kerja', 'pilih', ['dari' => ['tetap' => 'Pegawai tetap', 'kontrak' => 'Tidak tetap, dibayar bulanan', 'harian' => 'Harian, dibayar bulanan', 'bukan_pegawai' => 'Bukan pegawai (tenaga lepas)'], 'wajib' => 1]],
                ['masuk', 'Mulai bekerja', 'tanggal', ['wajib' => 1]], ['keluar', 'Berhenti bekerja', 'tanggal'], ['ptkp', 'Status PTKP', 'pilih', ['dari' => array_combine($x = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'], $x), 'wajib' => 1]],
                ['gaji_pokok', 'Gaji pokok sebulan, atau upah sehari', 'uang', ['wajib' => 1]], ['metode_pajak', 'PPh 21', 'pilih', ['dari' => ['gross' => 'Dipotong dari gaji', 'gross_up' => 'Diberi tunjangan pajak (gross up)', 'net' => 'Ditanggung perusahaan'], 'wajib' => 1]],
                ['upah_bpjs', 'Upah dasar BPJS', 'uang', ['petunjuk' => '0 berarti gaji pokok ditambah tunjangan tetap']], ['bpjs_kesehatan', 'Ikut BPJS Kesehatan', 'centang', ['awal' => 1]], ['bpjs_ketenagakerjaan', 'Ikut BPJS Ketenagakerjaan', 'centang', ['awal' => 1]], ['jaminan_pensiun', 'Ikut Jaminan Pensiun', 'centang', ['awal' => 1]],
                ['risiko_jkk', 'Risiko kerja (JKK)', 'pilih', ['dari' => ['sangat_rendah' => 'Sangat rendah 0,24%', 'rendah' => 'Rendah 0,54%', 'sedang' => 'Sedang 0,89%', 'tinggi' => 'Tinggi 1,27%', 'sangat_tinggi' => 'Sangat tinggi 1,74%'], 'wajib' => 1]],
                ['bank', 'Bank', 'teks'], ['rekening', 'Nomor rekening', 'teks'], ['email', 'Email', 'email'], ['telepon', 'Telepon', 'teks'], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ], ['lihat' => '/karyawan/']],
            'komponen-gaji' => ['Komponen gaji', 'komponen-gaji', M\KomponenGaji::class, 'gaji', ['nama'], ['nama' => 'Nama', 'jenis' => 'Jenis', 'jumlah' => 'Jumlah'], [
                ['nama', 'Nama', 'teks', ['wajib' => 1]], ['jenis', 'Jenis', 'pilih', ['dari' => ['tunjangan' => 'Tunjangan', 'potongan' => 'Potongan'], 'wajib' => 1]], ['dasar', 'Cara hitung', 'pilih', ['dari' => ['tetap' => 'Tetap tiap bulan', 'hadir' => 'Per hari hadir'], 'wajib' => 1]],
                ['jumlah', 'Jumlah', 'uang', ['wajib' => 1]], ['kena_pajak', 'Kena PPh 21', 'centang', ['awal' => 1]], ['semua_karyawan', 'Berlaku untuk semua karyawan', 'centang'], ['akun_id', 'Akun', 'pilih', ['dari' => $akun()]], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ]],
            'kolom-kustom' => ['Kolom tambahan', 'kolom-kustom', M\KolomKustom::class, 'pengaturan', ['nama'], ['entitas' => 'Dipakai di', 'nama' => 'Nama', 'tipe' => 'Tipe'], [
                ['nama', 'Nama kolom', 'teks', ['wajib' => 1]], ['kunci', 'Kunci (huruf kecil)', 'teks', ['wajib' => 1, 'aturan' => 'required|alpha_dash|max:40']], ['entitas', 'Dipakai di', 'pilih', ['dari' => ['dokumen' => 'Dokumen jual dan beli', 'kontak' => 'Kontak', 'produk' => 'Produk'], 'wajib' => 1]],
                ['tipe', 'Tipe isian', 'pilih', ['dari' => ['teks' => 'Teks', 'angka' => 'Angka', 'tanggal' => 'Tanggal'], 'wajib' => 1]], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ]],
            'persetujuan' => ['Aturan persetujuan', 'aturan-persetujuan', M\AturanPersetujuan::class, 'pengaturan', ['jenis'], ['jenis' => 'Dokumen', 'minimal' => 'Mulai nilai', 'tingkat' => 'Tingkat'], [
                ['jenis', 'Dokumen', 'pilih', ['dari' => collect(M\Dokumen::JENIS)->map(fn ($j) => $j['label'])->all(), 'wajib' => 1]], ['minimal', 'Berlaku mulai nilai', 'uang'], ['tingkat', 'Tingkat persetujuan', 'bulat', ['awal' => 1, 'petunjuk' => 'Tingkat 1 menyetujui lebih dulu']],
                ['peran_id', 'Disetujui oleh peran', 'pilih', ['dari' => fn () => M\Peran::pluck('nama', 'id'), 'wajib' => 1]], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ]],
            'target' => ['Target penjualan', 'target', M\TargetPenjualan::class, 'penjualan', [], ['tahun' => 'Tahun', 'bulan' => 'Bulan', 'jumlah' => 'Target'], [
                ['sales_id', 'Tenaga penjual', 'pilih', ['dari' => $kontak('sales'), 'wajib' => 1]], ['tahun', 'Tahun', 'bulat', ['wajib' => 1, 'awal' => (int) date('Y')]], ['bulan', 'Bulan (1-12)', 'bulat', ['wajib' => 1, 'aturan' => 'required|integer|between:1,12']], ['jumlah', 'Target', 'uang', ['wajib' => 1]],
            ]],
            'akun' => ['Akun', 'akun', M\Akun::class, 'akuntansi', ['nama', 'kode'], [], [
                ['kode', 'Kode', 'teks', ['wajib' => 1]], ['nama', 'Nama', 'teks', ['wajib' => 1]], ['alias', 'Nama lain (bahasa asing)', 'teks'], ['tipe', 'Tipe', 'pilih', ['dari' => collect(M\Akun::TIPE)->map(fn ($t) => $t[0])->all(), 'wajib' => 1]],
                ['induk_id', 'Rincian dari akun', 'pilih', ['dari' => fn () => M\Akun::whereNull('induk_id')->orderBy('kode')->get()->mapWithKeys(fn ($a) => [$a->id => $a->namaLengkap()])]], ['mata_uang', 'Mata uang khusus', 'teks', ['petunjuk' => 'Untuk rekening valas, misalnya USD', 'aturan' => 'nullable|alpha|size:3']],
                ['nomor_rekening', 'Nomor rekening', 'teks', ['petunjuk' => 'Tampil di faktur bila akun bank']], ['arus_kas', 'Kelompok arus kas', 'pilih', ['dari' => ['operasi' => 'Operasi', 'investasi' => 'Investasi', 'pendanaan' => 'Pendanaan']]],
                ['kategori_118', 'Kategori PSAK 118', 'pilih', ['dari' => ['operasi' => 'Operasi', 'investasi' => 'Investasi', 'pendanaan' => 'Pendanaan', 'pajak' => 'Pajak penghasilan', 'dihentikan' => 'Operasi yang dihentikan']]],
                ['koreksi_fiskal', 'Koreksi fiskal', 'pilih', ['dari' => M\Akun::KOREKSI, 'wajib' => 1]], ['koreksi_persen', 'Bagian yang dikoreksi (%)', 'persen', ['awal' => 1000000]], ['keterangan', 'Keterangan', 'area', ['lebar' => 3]], ['aktif', 'Aktif', 'centang', ['awal' => 1]],
            ], ['kembali' => '/akun']],
        ];
        abort_unless(isset($semua[$k]), 404);
        [$judul, $alamat, $model, $izin, $cari, $kolom, $isian] = $semua[$k];

        return ['kunci' => $k, 'judul' => $judul, 'alamat' => $alamat, 'model' => $model, 'izin' => $izin, 'cari' => $cari, 'kolom' => $kolom, 'isian' => $isian] + ($semua[$k][7] ?? []) + ['lihat' => null, 'kembali' => "/data/{$k}", 'entitas' => null];
    }

    private function def(string $k, string $aksi = 'lihat'): array
    {
        $d = self::definisi($k);
        abort_unless(Konteks::boleh("{$d['izin']}.{$aksi}"), 403, 'Peran Anda tidak punya izin untuk ini.');

        return $d;
    }

    public function index(Request $r, string $k)
    {
        $d = $this->def($k);
        $q = $d['model']::query();
        if ($c = trim((string) $r->q)) {
            $q->where(fn ($x) => collect($d['cari'])->each(fn ($f) => $x->orWhere($f, 'like', "%{$c}%")));
        }
        if ($k === 'kontak' && in_array($r->jenis, ['pelanggan', 'pemasok', 'karyawan', 'sales'], true)) {
            $q->where($r->jenis, true);
        }
        $k === 'kurs' ? $q->orderByDesc('tanggal') : $q->orderBy(array_key_exists('nama', $d['kolom']) ? 'nama' : 'id');

        return view('master.index', ['d' => $d, 'data' => $q->paginate(50)->withQueryString()]);
    }

    public function form(string $k, ?int $id = null)
    {
        $d = $this->def($k, 'buat');
        $m = $id ? $d['model']::findOrFail($id) : new $d['model'];
        if (! $id) {
            foreach ($d['isian'] as $f) {
                if (isset($f[3]['awal'])) {
                    $m->{$f[0]} = $f[3]['awal'];
                }
                if (request()->filled($f[0])) {
                    $m->{$f[0]} = request($f[0]);
                }
            }
        }

        return view('master.form', ['d' => $d, 'm' => $m, 'kustom' => $d['entitas'] ? M\KolomKustom::where('entitas', $d['entitas'])->where('aktif', true)->get() : collect()]);
    }

    public function simpan(Request $r, string $k, ?int $id = null)
    {
        $d = $this->def($k, 'buat');
        $aturan = [];
        foreach ($d['isian'] as [$n, , $t]) {
            $o = collect($d['isian'])->firstWhere(0, $n)[3] ?? [];
            $w = isset($o['wajib']) ? 'required' : 'nullable';
            if (isset($o['aturan'])) {
                $aturan[$n] = $o['aturan'];
            } elseif ($t === 'pilih') {
                $dari = $o['dari'] ?? [];
                $aturan[$n] = [$w, Rule::in(collect(is_callable($dari) ? $dari() : $dari)->keys()->map(fn ($x) => (string) $x)->all())];
            } else {
                $aturan[$n] = match ($t) { 'email' => "{$w}|email|max:255", 'tanggal' => "{$w}|date", 'bulat' => "{$w}|integer|min:0|max:99999", 'area' => "{$w}|string|max:5000", 'centang' => 'nullable', default => "{$w}|string|max:255" };
            }
        }
        $r->validate($aturan, [], collect($d['isian'])->pluck(1, 0)->map(fn ($x) => mb_strtolower(\App\Support\Bahasa::t($x)))->all());
        $isi = [];
        foreach ($d['isian'] as [$n, , $t]) {
            $v = $r->input($n);
            $isi[$n] = match ($t) {
                'uang' => Uang::urai($v), 'qty', 'persen', 'kurs' => Uang::urai($v, 10000), 'bulat' => (int) $v, 'centang' => (bool) $v, default => $v === '' ? null : $v,
            };
        }
        $m = $id ? $d['model']::findOrFail($id) : new $d['model'];
        $this->sesuaikan($k, $isi, $m);
        if ($d['entitas'] && $r->has('kustom')) {
            $isi['kustom'] = array_filter((array) $r->input('kustom'), fn ($x) => $x !== null && $x !== '');
        }
        try {
            $m->fill($isi)->save();
        } catch (QueryException $e) {
            throw new GalatAkuntansi('Data yang sama sudah ada. Pakai kode atau tanggal lain.');
        }
        if ($r->expectsJson()) {
            return ['id' => $m->id, 'label' => $m->nama ?? $m->kode];
        }

        return $this->selesai($d['lihat'] ? $d['lihat'].$m->id : $d['kembali'], "{$d['judul']} disimpan.");
    }

    private function sesuaikan(string $k, array &$isi, $m): void
    {
        if ($k === 'kontak') {
            $isi['kode'] ??= $m->kode ?? Nomor::berikut('kontak');
            if (! $isi['pelanggan'] && ! $isi['pemasok'] && ! $isi['karyawan'] && ! $isi['sales']) {
                $isi['pelanggan'] = true;
            }
        }
        if (in_array($k, ['kurs', 'akun'], true)) {
            $isi['mata_uang'] = isset($isi['mata_uang']) ? strtoupper($isi['mata_uang']) : null;
        }
        if ($k === 'pajak') {
            $isi['dpp_pembilang'] = max(1, $isi['dpp_pembilang']);
            $isi['dpp_penyebut'] = max(1, $isi['dpp_penyebut']);
        }
        if ($k === 'akun') {
            if ($isi['induk_id'] && ($isi['induk_id'] == $m->id || M\Akun::find($isi['induk_id'])->tipe !== $isi['tipe'])) {
                throw new GalatAkuntansi('Akun induk harus bertipe sama dan bukan dirinya sendiri.');
            }
            if ($isi['induk_id'] && M\JurnalBaris::where('akun_id', $isi['induk_id'])->exists()) {
                throw new GalatAkuntansi('Akun induk itu sudah punya transaksi, jadi tidak bisa diberi rincian.');
            }
            if ($m->exists && $isi['tipe'] !== $m->tipe && M\JurnalBaris::where('akun_id', $m->id)->exists() && M\Akun::TIPE[$isi['tipe']][1] !== $m->kelompok()) {
                throw new GalatAkuntansi('Akun ini sudah punya transaksi. Tipenya hanya bisa diganti dalam kelompok yang sama.');
            }
        }
        if ($k === 'gudang' && $isi['utama']) {
            M\Gudang::where('utama', true)->update(['utama' => false]);
        }
        if ($k === 'karyawan' && $isi['gaji_pokok'] < 0) {
            throw new GalatAkuntansi('Gaji tidak boleh negatif.');
        }
    }

    public function hapus(string $k, int $id)
    {
        $d = $this->def($k, 'hapus');
        $m = $d['model']::findOrFail($id);
        if ($m instanceof M\Akun && $m->peran_sistem) {
            throw new GalatAkuntansi('Akun ini dipakai otomatis oleh aplikasi. Ganti dulu perannya di Pengaturan, Akun bawaan.');
        }
        try {
            $m->delete();
        } catch (QueryException) {
            throw new GalatAkuntansi("{$d['judul']} ini sudah dipakai di transaksi, jadi tidak bisa dihapus. Nonaktifkan saja.");
        }

        return $this->selesai($d['kembali'], "{$d['judul']} dihapus.");
    }

    /** Tulis nilai untuk isian formulir. */
    public static function tampil(mixed $v, string $t): string
    {
        return match (true) {
            $v === null => '', $t === 'uang' => Uang::tulis((int) $v), in_array($t, ['qty', 'persen', 'kurs'], true) => Uang::tulisQty((int) $v),
            $t === 'tanggal' => \Illuminate\Support\Carbon::parse($v)->toDateString(), default => (string) $v,
        };
    }
}
