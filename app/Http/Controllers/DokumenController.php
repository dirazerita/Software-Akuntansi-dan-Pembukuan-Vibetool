<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\Nomor;
use App\Akuntansi\Persetujuan;
use App\Akuntansi\Peta;
use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\Dokumen;
use App\Models\Integrasi;
use App\Models\JejakAudit;
use App\Models\Jurnal;
use App\Models\KolomKustom;
use App\Models\Kontak;
use App\Models\Kurs;
use App\Models\Lampiran;
use App\Models\Proyek;
use App\Models\CatatanWaktu;
use App\Support\Cetak;
use App\Support\Penerima;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DokumenController extends Dasar
{
    public static function izin(string $jenis, string $aksi): void
    {
        abort_unless(isset(Dokumen::JENIS[$jenis]), 404);
        abort_unless(Konteks::boleh(Dokumen::modul($jenis).'.'.$aksi), 403, 'Peran Anda tidak punya izin untuk ini.');
    }

    public function index(Request $r, string $jenis)
    {
        self::izin($jenis, 'lihat');
        $q = Dokumen::with('kontak', 'akunKas')->where('jenis', $jenis);
        if ($c = trim((string) $r->q)) {
            $q->where(fn ($x) => $x->where('nomor', 'like', "%{$c}%")->orWhere('referensi', 'like', "%{$c}%")->orWhere('nama_kontak', 'like', "%{$c}%")->orWhereHas('kontak', fn ($k) => $k->where('nama', 'like', "%{$c}%")));
        }
        match ($r->status) {
            'lewat' => $q->whereIn('status', Dokumen::TERBUKA)->where('jatuh_tempo', '<', today()->toDateString()), 'terbuka' => $q->whereIn('status', Dokumen::TERBUKA), null, '' => null, default => $q->where('status', $r->status),
        };
        $r->dari && $q->where('tanggal', '>=', $r->date('dari')->toDateString());
        $r->sampai && $q->where('tanggal', '<=', $r->date('sampai')->toDateString());
        $info = Dokumen::JENIS[$jenis];
        $ringkas = null;
        if (in_array($jenis, ['faktur_jual', 'faktur_beli', 'biaya'], true)) {
            $b = Dokumen::where('jenis', $jenis)->whereIn('status', Dokumen::TERBUKA);
            $sisa = DB::raw('total_dasar - terbayar_dasar');
            $ringkas = [
                ['Belum dibayar', (int) (clone $b)->sum($sisa), '?status=terbuka'], ['Lewat jatuh tempo', (int) (clone $b)->where('jatuh_tempo', '<', today()->toDateString())->sum($sisa), '?status=lewat'],
                ['Jatuh tempo 7 hari lagi', (int) (clone $b)->whereBetween('jatuh_tempo', [today()->toDateString(), today()->addDays(7)->toDateString()])->sum($sisa), null],
            ];
        }

        return view('dokumen.index', ['jenis' => $jenis, 'info' => $info, 'data' => $q->orderByDesc('tanggal')->orderByDesc('id')->paginate(40)->withQueryString(), 'ringkas' => $ringkas]);
    }

    public function form(Request $r, string $jenis)
    {
        self::izin($jenis, 'buat');
        $awal = ['jenis' => $jenis, 'tanggal' => today()->toDateString()];
        if ($r->asal) {
            $asal = Dokumen::findOrFail($r->asal);
            self::izin($asal->jenis, 'lihat');
            if (! in_array($jenis, $asal->info('lanjut'), true) || ! in_array($asal->status, Dokumen::SAH, true)) {
                throw new GalatAkuntansi('Dokumen ini tidak bisa dilanjutkan ke jenis itu.');
            }
            $awal = MesinDokumen::salinUntuk($asal, $jenis, $r->termin ? Uang::urai($r->termin, 10000) : null) + $awal;
            if (! $awal['baris']) {
                throw new GalatAkuntansi('Semua barang di dokumen ini sudah dilanjutkan.');
            }
            if ($jenis === 'faktur_jual' && $asal->jenis === 'pesanan_jual' && $asal->proyek?->retensi_persen) {
                $n = Uang::persen($asal->dpp, $asal->proyek->retensi_persen);
                $awal['baris'][] = ['akun_id' => Peta::id('piutang_retensi'), 'deskripsi' => 'Retensi '.Uang::tulisQty($asal->proyek->retensi_persen).'%', 'harga' => -Uang::persen($n, $r->termin ? Uang::urai($r->termin, 10000) : 1000000)];
            }
        } elseif ($r->salin) {
            $s = Dokumen::with('baris')->findOrFail($r->salin);
            self::izin($s->jenis, 'lihat');
            $awal = ['jenis' => $jenis, 'asal_id' => null, 'nomor_faktur_pajak' => null, 'baris' => $s->baris->map(fn ($b) => ['asal_baris_id' => null] + $b->toArray())->all()] + MesinDokumen::salinUntuk($s, $jenis) + $awal;
        } elseif ($r->kontak) {
            $k = Kontak::findOrFail($r->kontak);
            $awal += ['kontak_id' => $k->id, 'sales_id' => $k->sales_id];
        }
        if ($r->proyek && $r->waktu) {
            $awal = $this->dariWaktu(Proyek::findOrFail($r->proyek)) + $awal;
        }
        if ($r->uang_muka && $jenis === 'faktur_jual') {
            $awal['baris'] = [['akun_id' => Peta::id('uang_muka_jual'), 'deskripsi' => 'Uang muka', 'harga' => 0]];
        }

        return $this->tampilForm($awal, null);
    }

    /** Faktur dari catatan waktu proyek yang belum ditagih. */
    private function dariWaktu(Proyek $p): array
    {
        $baris = CatatanWaktu::with('user')->where('proyek_id', $p->id)->where('dapat_ditagih', true)->whereNull('dokumen_id')->get()->groupBy(fn ($c) => ($c->pekerja ?? $c->user?->name).'|'.$c->tarif)
            ->map(fn ($g) => ['akun_id' => Peta::id('pendapatan_jasa'), 'deskripsi' => 'Jasa '.explode('|', ($g[0]->pekerja ?? $g[0]->user?->name))[0].', '.$g->min('tanggal')->translatedFormat('j M').' - '.$g->max('tanggal')->translatedFormat('j M'), 'qty' => Uang::kaliBagi($g->sum('menit'), 10000, 60), 'satuan' => 'jam', 'harga' => $g[0]->tarif])->values()->all();
        if (! $baris) {
            throw new GalatAkuntansi('Tidak ada jam kerja yang belum ditagih di proyek ini.');
        }

        return ['kontak_id' => $p->kontak_id, 'proyek_id' => $p->id, 'baris' => $baris, 'meta' => ['waktu_proyek' => $p->id]];
    }

    public function ubah(int $id)
    {
        $d = Dokumen::with('baris')->findOrFail($id);
        self::izin($d->jenis, 'buat');
        if ($d->status === 'batal') {
            throw new GalatAkuntansi('Dokumen yang sudah batal tidak bisa diubah. Salin saja menjadi yang baru.');
        }

        return $this->tampilForm($d->toArray() + ['baris' => $d->baris->toArray()], $d);
    }

    private function tampilForm(array $awal, ?Dokumen $d)
    {
        $jenis = $awal['jenis'];
        $info = Dokumen::JENIS[$jenis];
        $produk = \App\Models\Produk::with('satuanLain')->whereIn('id', array_filter(array_column($awal['baris'] ?? [], 'produk_id')))->get()->keyBy('id');
        $akunRef = Akun::whereIn('id', array_filter(array_column($awal['baris'] ?? [], 'akun_id')))->get()->keyBy('id');
        $u = fn ($n) => ($n ?? 0) / 100;
        $q = fn ($n) => ($n ?? 0) / 10000;
        $awal['baris'] = array_map(function ($b) use ($produk, $akunRef, $u, $q) {
            $p = $produk[$b['produk_id'] ?? 0] ?? null;
            $a = $akunRef[$b['akun_id'] ?? 0] ?? null;

            return [
                'produk_id' => $p?->id ?? '', 'akun_id' => $a?->id ?? '', 'asal_baris_id' => $b['asal_baris_id'] ?? null, 'label' => $p ? $p->kode.' '.$p->namaLengkap() : ($a ? 'Akun '.$a->namaLengkap() : ''), 'deskripsi' => $b['deskripsi'] ?? '',
                'qty' => $q($b['qty'] ?? 10000), 'satuan' => $b['satuan'] ?? $p?->satuan ?? '', 'satuanAda' => $p ? [$p->satuan, ...$p->satuanLain->pluck('satuan')] : [], 'harga' => $u($b['harga'] ?? 0),
                'diskon_persen' => $q($b['diskon_persen'] ?? 0), 'diskon' => ($b['diskon_persen'] ?? 0) ? 0 : $u($b['diskon'] ?? 0), 'pajak_id' => $b['pajak_id'] ?? '', 'potong_id' => $b['potong_id'] ?? '', 'gudang_id' => $b['gudang_id'] ?? '',
                'departemen_id' => $b['departemen_id'] ?? '', 'proyek_id' => $b['proyek_id'] ?? '', 'batch' => $b['batch'] ?? '', 'kedaluwarsa' => isset($b['kedaluwarsa']) ? substr($b['kedaluwarsa'], 0, 10) : '', 'seri' => $b['seri'] ?? '',
                'lacak' => $p?->lacak ?? 'tidak', 'stok' => $p?->berstok() ? $p->stok / 10000 : null, 'rinci' => ($p?->lacak ?? 'tidak') !== 'tidak',
            ];
        }, $awal['baris'] ?? []);
        $usaha = Konteks::perusahaan();
        $kontak = ($awal['kontak_id'] ?? null) ? Kontak::find($awal['kontak_id']) : null;
        $data = [
            'id' => $d?->id, 'jenis' => $jenis, 'nomor' => $d?->nomor ?? '', 'tanggal' => substr($awal['tanggal'] ?? today()->toDateString(), 0, 10), 'jatuh_tempo' => $d?->jatuh_tempo?->toDateString() ?? ($kontak ? today()->addDays($kontak->termin_hari)->toDateString() : ''),
            'kontak_id' => $awal['kontak_id'] ?? '', 'kontak_label' => $kontak?->nama ?? '', 'nama_kontak' => $awal['nama_kontak'] ?? '', 'asal_id' => $awal['asal_id'] ?? null, 'gudang_id' => $awal['gudang_id'] ?? self::gudang()->keys()->first(),
            'akun_kas_id' => $awal['akun_kas_id'] ?? ($jenis === 'kas_masuk' || $jenis === 'biaya' && ! $d ? Peta::id('kas') : ''), 'sales_id' => $awal['sales_id'] ?? '', 'departemen_id' => $awal['departemen_id'] ?? '', 'proyek_id' => $awal['proyek_id'] ?? '', 'cabang_id' => $awal['cabang_id'] ?? '',
            'mata_uang' => $awal['mata_uang'] ?? $usaha->mata_uang, 'kurs' => $q($awal['kurs'] ?? 10000), 'termasuk_pajak' => (bool) ($awal['termasuk_pajak'] ?? $usaha->setelan('harga_termasuk_pajak', false)), 'diskon_persen' => $q($awal['diskon_persen'] ?? 0),
            'diskon' => ($awal['diskon_persen'] ?? 0) ? 0 : $u($awal['diskon'] ?? 0), 'ongkir' => $u($awal['ongkir'] ?? 0), 'referensi' => $awal['referensi'] ?? '', 'kode_transaksi' => $awal['kode_transaksi'] ?? '', 'nomor_faktur_pajak' => $d?->nomor_faktur_pajak ?? '',
            'alasan' => $awal['alasan'] ?? '', 'catatan' => $awal['catatan'] ?? '', 'syarat' => $awal['syarat'] ?? ($info['sisi'] === 'jual' ? $usaha->setelan('faktur.syarat', '') : ''), 'kustom' => (object) ($awal['kustom'] ?? []), 'meta' => $awal['meta'] ?? null, 'baris' => $awal['baris'], 'tempoManual' => (bool) $d,
        ];
        $pajak = self::pajak();
        $potong = self::pajak(true);

        return view('dokumen.form', [
            'jenis' => $jenis, 'info' => $info, 'd' => $d, 'data' => $data, 'pajak' => $pajak, 'potong' => $potong, 'gudang' => self::gudang(), 'sales' => self::sales(), 'dimensi' => self::dimensi(),
            'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'contohNomor' => Nomor::contoh($jenis), 'mataUang' => Kurs::distinct()->orderBy('mata_uang')->pluck('mata_uang')->prepend($usaha->mata_uang)->unique(),
            'pajakBawaan' => $usaha->pkp ? $pajak->firstWhere('kode_transaksi', '04')?->id : null, 'kustom' => KolomKustom::where('entitas', 'dokumen')->where('aktif', true)->get(),
            'pajakJs' => $pajak->concat($potong)->map(fn ($p) => ['id' => $p->id, 'nama' => $p->nama, 'tarif' => $p->tarif / 10000, 'p' => $p->dpp_pembilang, 'q' => $p->dpp_penyebut])->values(),
        ]);
    }

    /** Ubah angka dari formulir atau API ke satuan simpan. */
    public static function olah(array $x): array
    {
        $uang = fn ($n) => Uang::urai(is_numeric($n) ? (float) $n : $n);
        $skala = fn ($n) => Uang::urai(is_numeric($n) ? (float) $n : $n, 10000);
        foreach (['diskon', 'ongkir'] as $k) {
            $x[$k] = $uang($x[$k] ?? 0);
        }
        foreach (['diskon_persen', 'kurs'] as $k) {
            $x[$k] = $skala($x[$k] ?? 0);
        }
        $x['baris'] = array_map(fn ($b) => ['qty' => $skala($b['qty'] ?? 1), 'harga' => $uang($b['harga'] ?? 0), 'diskon' => $uang($b['diskon'] ?? 0), 'diskon_persen' => $skala($b['diskon_persen'] ?? 0)] + $b, array_values($x['baris'] ?? []));

        return $x;
    }

    public static function periksa(Request $r): array
    {
        return $r->validate([
            'tanggal' => 'required|date', 'jatuh_tempo' => 'nullable|date|after_or_equal:tanggal', 'nomor' => 'nullable|string|max:60', 'kontak_id' => 'nullable|integer', 'nama_kontak' => 'nullable|string|max:255', 'asal_id' => 'nullable|integer', 'gudang_id' => 'nullable|integer', 'akun_kas_id' => 'nullable|integer',
            'sales_id' => 'nullable|integer', 'departemen_id' => 'nullable|integer', 'proyek_id' => 'nullable|integer', 'cabang_id' => 'nullable|integer', 'mata_uang' => 'nullable|string|size:3', 'kurs' => 'nullable|numeric|min:0', 'termasuk_pajak' => 'nullable|boolean',
            'diskon_persen' => 'nullable|numeric|between:0,100', 'diskon' => 'nullable|numeric|min:0', 'ongkir' => 'nullable|numeric|min:0', 'referensi' => 'nullable|string|max:100', 'kode_transaksi' => 'nullable|string|max:2', 'nomor_faktur_pajak' => 'nullable|string|max:30', 'alasan' => 'nullable|string|max:255',
            'catatan' => 'nullable|string|max:5000', 'syarat' => 'nullable|string|max:5000', 'kustom' => 'nullable|array', 'meta' => 'nullable|array:waktu_proyek,tanpa_stok', 'baris' => 'required|array|min:1|max:300', 'baris.*.produk_id' => 'nullable|integer', 'baris.*.akun_id' => 'nullable|integer', 'baris.*.asal_baris_id' => 'nullable|integer', 'baris.*.deskripsi' => 'nullable|string|max:1000',
            'baris.*.qty' => 'required|numeric|gt:0|max:99999999', 'baris.*.satuan' => 'nullable|string|max:20', 'baris.*.harga' => 'required|numeric|between:-9999999999999,9999999999999', 'baris.*.diskon' => 'nullable|numeric|min:0', 'baris.*.diskon_persen' => 'nullable|numeric|between:0,100', 'baris.*.pajak_id' => 'nullable|integer', 'baris.*.potong_id' => 'nullable|integer',
            'baris.*.gudang_id' => 'nullable|integer', 'baris.*.departemen_id' => 'nullable|integer', 'baris.*.proyek_id' => 'nullable|integer', 'baris.*.batch' => 'nullable|string|max:60', 'baris.*.kedaluwarsa' => 'nullable|date', 'baris.*.seri' => 'nullable|string|max:5000',
        ], ['jatuh_tempo.after_or_equal' => 'Jatuh tempo tidak boleh sebelum tanggal dokumen.', 'baris.required' => 'Isi paling sedikit satu baris.', 'baris.*.qty.gt' => 'Jumlah barang harus lebih dari nol.']);
    }

    public function simpan(Request $r, string $jenis)
    {
        self::izin($jenis, 'buat');
        $d = MesinDokumen::simpan(['jenis' => $jenis] + self::olah(self::periksa($r)), $r->boolean('posting'));
        if ($p = $d->meta['waktu_proyek'] ?? null) {
            CatatanWaktu::where('proyek_id', $p)->where('dapat_ditagih', true)->whereNull('dokumen_id')->update(['dokumen_id' => $d->id]);
        }

        return ['ke' => "/dokumen/{$d->id}"];
    }

    public function perbarui(Request $r, int $id)
    {
        $d = Dokumen::findOrFail($id);
        self::izin($d->jenis, 'buat');
        if ($d->status === 'batal') {
            throw new GalatAkuntansi('Dokumen yang sudah batal tidak bisa diubah.');
        }
        MesinDokumen::simpan(['jenis' => $d->jenis] + self::olah(self::periksa($r)), $r->boolean('posting'), $d);

        return ['ke' => "/dokumen/{$id}"];
    }

    public function lihat(int $id)
    {
        $d = Dokumen::with('baris.produk', 'baris.akun', 'baris.pajakRef', 'baris.potongRef', 'kontak', 'asal', 'lanjutan', 'gudang', 'akunKas', 'sales', 'proyek', 'departemen', 'cabang', 'pembuat', 'alokasi.pembayaran')->findOrFail($id);
        self::izin($d->jenis, 'lihat');

        return view('dokumen.lihat', [
            'd' => $d, 'giliran' => $d->status === 'menunggu' ? Persetujuan::giliran($d) : null, 'bolehPutus' => $d->status === 'menunggu' && Persetujuan::bolehPutuskan($d),
            'jurnal' => Konteks::boleh('akuntansi.lihat') ? Jurnal::with('baris.akun')->where('sumber_type', 'Dokumen')->where('sumber_id', $id)->where('status', 'posting')->get() : collect(),
            'jejak' => JejakAudit::where('objek', 'Dokumen')->where('objek_id', $id)->latest('id')->limit(20)->get(), 'lampiran' => Lampiran::where('sumber_type', 'Dokumen')->where('sumber_id', $id)->get(),
            'daring' => Integrasi::whereIn('jenis', ['midtrans', 'xendit'])->where('aktif', true)->exists(), 'surel' => Penerima::surelSiap(), 'pesanWa' => Penerima::pesan($d), 'nomorWa' => Penerima::nomorWa($d->kontak?->telepon),
        ]);
    }

    public function aksi(Request $r, int $id, string $aksi)
    {
        $d = Dokumen::findOrFail($id);
        self::izin($d->jenis, ['batal' => 'hapus', 'hapus' => 'hapus', 'setujui' => 'lihat', 'tolak' => 'lihat'][$aksi] ?? 'buat');
        $pesan = 'Tersimpan.';
        switch ($aksi) {
            case 'sahkan':
                MesinDokumen::ajukan($d);
                $pesan = $d->fresh()->status === 'menunggu' ? 'Dikirim untuk disetujui.' : 'Dokumen sudah dicatat.';
                break;
            case 'batal':
                MesinDokumen::batal($d, $r->input('alasan'));
                $pesan = 'Dokumen dibatalkan. Jurnalnya tidak lagi dihitung.';
                break;
            case 'hapus':
                if (! in_array($d->status, ['draf', 'ditolak'], true)) {
                    throw new GalatAkuntansi('Hanya draf yang bisa dihapus. Batalkan dokumen yang sudah dicatat.');
                }
                CatatanWaktu::where('dokumen_id', $d->id)->update(['dokumen_id' => null]);
                $d->delete();

                return $this->selesai("/dokumen/daftar/{$d->jenis}", 'Draf dihapus.');
            case 'setujui':
            case 'tolak':
                Persetujuan::putuskan($d, $aksi === 'setujui', $r->input('catatan'));
                $pesan = $aksi === 'setujui' ? 'Persetujuan dicatat.' : 'Dokumen ditolak.';
                break;
            case 'surel':
                Penerima::surel($d, (string) $r->input('ke'));
                $pesan = 'Email dikirim.';
                break;
            case 'wa':
                Penerima::wa($d);
                $pesan = 'Pesan WhatsApp dikirim.';
                break;
            case 'pakai_harga':
                $harga = $d->meta['tawaran']['harga'] ?? throw new GalatAkuntansi('Pemasok belum mengisi harga.');
                if ($d->jenis !== 'permintaan_harga' || ! in_array($d->status, Dokumen::TERBUKA, true)) {
                    throw new GalatAkuntansi('Permintaan harga ini sudah ditutup.');
                }
                $isi = $d->only('tanggal', 'jatuh_tempo', 'kontak_id', 'nama_kontak', 'asal_id', 'gudang_id', 'departemen_id', 'proyek_id', 'cabang_id', 'mata_uang', 'kurs', 'referensi', 'catatan', 'syarat', 'termasuk_pajak', 'meta', 'nomor', 'kustom');
                $isi['baris'] = $d->baris->map(fn ($b) => ['harga' => $harga[$b->id] ?? $b->harga] + $b->only('produk_id', 'akun_id', 'asal_baris_id', 'deskripsi', 'qty', 'satuan', 'pajak_id', 'gudang_id', 'departemen_id', 'proyek_id'))->all();
                $d->load('baris');
                $urut = $d->baris->pluck('id')->all();
                MesinDokumen::simpan(['jenis' => $d->jenis] + $isi, true, $d);
                // Baris ditulis ulang, jadi harga pemasok dipetakan ke baris yang baru.
                $baru = $d->fresh('baris');
                $t = $baru->meta['tawaran'];
                $t['harga'] = collect($baru->baris)->mapWithKeys(fn ($b, $i) => [$b->id => $harga[$urut[$i] ?? 0] ?? null])->filter()->all();
                $baru->update(['meta' => array_merge($baru->meta, ['tawaran' => $t])]);

                return redirect("/dokumen/baru/pesanan_beli?asal={$d->id}")->with('pesan', 'Harga pemasok dipakai. Periksa lalu simpan pesanannya.');
            case 'nsfp':
                $d->update($r->validate(['nomor_faktur_pajak' => 'nullable|string|max:30', 'kode_transaksi' => 'nullable|string|max:2']));
                break;
            default:
                abort(404);
        }

        return back()->with('pesan', $pesan);
    }

    public function cetak(Request $r, int $id)
    {
        $d = Dokumen::findOrFail($id);
        self::izin($d->jenis, 'lihat');

        return Cetak::dokumen($d, $r->query('ukuran', 'a4'), $r->boolean('unduh'));
    }

    /** Cetak beberapa faktur sekaligus. */
    public function massal(Request $r)
    {
        $id = array_filter(array_map('intval', (array) $r->input('id')));
        $dok = Dokumen::whereIn('id', $id)->get();
        if ($dok->isEmpty()) {
            throw new GalatAkuntansi('Centang dulu dokumennya.');
        }
        $dok->each(fn ($d) => self::izin($d->jenis, $r->aksi === 'cetak' ? 'lihat' : 'buat'));
        if ($r->aksi === 'cetak') {
            return Cetak::banyak($dok);
        }
        if ($r->aksi === 'sahkan') {
            $n = 0;
            foreach ($dok->where('status', 'draf') as $d) {
                MesinDokumen::ajukan($d);
                $n++;
            }

            return back()->with('pesan', "{$n} dokumen diproses.");
        }
        abort(404);
    }
}
