<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\MesinKas;
use App\Akuntansi\MesinMutasi;
use App\Akuntansi\MesinPembayaran;
use App\Akuntansi\Peta;
use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\CatatanUtang;
use App\Models\Dokumen;
use App\Models\Giro;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\Kontak;
use App\Models\MutasiBank;
use App\Models\Pembayaran;
use App\Models\Rekonsiliasi;
use App\Models\TransferKas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KasController extends Dasar
{
    public function index()
    {
        $akun = Akun::kas()->whereDoesntHave('anak')->orderBy('kode')->get()->map(function ($a) {
            $q = JurnalBaris::where('akun_id', $a->id)->where('posting', true);

            return [
                'akun' => $a, 'saldo' => MesinJurnal::saldo($a->id), 'asing' => $a->mata_uang && $a->mata_uang !== Konteks::perusahaan()->mata_uang ? (int) (clone $q)->sum('nilai_asing') : null,
                'belum' => MutasiBank::where('akun_id', $a->id)->where('status', 'baru')->count(), 'rekon' => Rekonsiliasi::where('akun_id', $a->id)->latest('tanggal')->first(),
            ];
        });

        return view('kas.index', ['akun' => $akun, 'transfer' => TransferKas::with('dari', 'ke')->latest('tanggal')->latest('id')->limit(10)->get(), 'pilihan' => collect(self::akun(['kas_bank']))->pluck('label', 'id')]);
    }

    public function transfer(Request $r)
    {
        $r->validate(['tanggal' => 'required|date', 'dari_akun_id' => 'required|integer', 'ke_akun_id' => 'required|integer|different:dari_akun_id', 'jumlah' => 'required', 'keterangan' => 'nullable|string|max:500'], ['ke_akun_id.different' => 'Akun asal dan tujuan harus berbeda.']);
        $t = MesinKas::transfer($this->uang($r, 'jumlah', 'jumlah_diterima', 'biaya_admin') + $r->only('tanggal', 'dari_akun_id', 'ke_akun_id', 'keterangan'));

        return back()->with('pesan', "Transfer {$t->nomor} dicatat.");
    }

    public function hapusTransfer(int $id)
    {
        MesinKas::hapusTransfer(TransferKas::findOrFail($id));

        return back()->with('pesan', 'Transfer dihapus.');
    }

    // ---------- Pembayaran ----------

    public function pembayaran(Request $r)
    {
        return view('pembayaran.index', ['data' => Pembayaran::with('kontak', 'akunKas')->where('metode', '!=', 'nota')->when(in_array($r->arah, ['terima', 'bayar'], true), fn ($q) => $q->where('arah', $r->arah))
            ->when($r->q, fn ($q, $c) => $q->where(fn ($x) => $x->where('nomor', 'like', "%{$c}%")->orWhere('referensi', 'like', "%{$c}%")->orWhereHas('kontak', fn ($k) => $k->where('nama', 'like', "%{$c}%"))))->latest('tanggal')->latest('id')->paginate(40)->withQueryString()]);
    }

    public function formBayar(Request $r, string $arah)
    {
        abort_unless(in_array($arah, ['terima', 'bayar'], true), 404);
        $dok = $r->dokumen ? Dokumen::findOrFail($r->dokumen) : null;
        $kontak = Kontak::find($dok?->kontak_id ?? $r->kontak);
        $jenis = $arah === 'terima' ? ['faktur_jual', 'retur_jual'] : ['faktur_beli', 'biaya', 'retur_beli'];
        $mata = $dok?->mata_uang ?? $r->mata_uang ?? Konteks::perusahaan()->mata_uang;
        $tagihan = $kontak ? Dokumen::where('kontak_id', $kontak->id)->whereIn('jenis', $jenis)->whereIn('status', Dokumen::TERBUKA)->where('mata_uang', $mata)->orderBy('jatuh_tempo')->get() : collect();

        return view('pembayaran.form', [
            'arah' => $arah, 'kontak' => $kontak, 'tagihan' => $tagihan, 'dok' => $dok, 'mata' => $mata, 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'potong' => self::pajak(true),
            'uangMuka' => $kontak ? MesinPembayaran::saldoUangMuka($kontak->id, $arah) : 0,
        ]);
    }

    public function simpanBayar(Request $r, string $arah)
    {
        abort_unless(in_array($arah, ['terima', 'bayar'], true), 404);
        $r->validate(['tanggal' => 'required|date', 'kontak_id' => 'nullable|integer', 'metode' => 'required|in:'.implode(',', array_diff(array_keys(Pembayaran::METODE), ['daring'])), 'referensi' => 'nullable|string|max:100', 'catatan' => 'nullable|string|max:2000', 'giro_nomor' => 'required_if:metode,giro|nullable|string|max:60', 'giro_jatuh_tempo' => 'required_if:metode,giro|nullable|date']);
        $alok = [];
        foreach ((array) $r->input('alokasi') as $id => $a) {
            $n = Uang::urai($a['jumlah'] ?? 0);
            if ($n) {
                $alok[] = ['dokumen_id' => (int) $id, 'jumlah' => $n, 'diskon' => Uang::urai($a['diskon'] ?? 0), 'potongan' => Uang::urai($a['potongan'] ?? 0), 'potong_id' => ($a['potong_id'] ?? null) ?: null];
            }
        }
        $b = MesinPembayaran::simpan($this->uang($r, 'biaya_admin', 'uang_muka') + ['arah' => $arah, 'alokasi' => $alok, 'kurs' => Uang::urai($r->kurs, 10000)] + $r->only('tanggal', 'kontak_id', 'metode', 'akun_kas_id', 'mata_uang', 'referensi', 'catatan', 'giro_nomor', 'giro_bank', 'giro_jatuh_tempo'));

        return $this->selesai("/pembayaran/{$b->id}", $arah === 'terima' ? 'Penerimaan dicatat.' : 'Pembayaran dicatat.');
    }

    public function lihatBayar(int $id)
    {
        $b = Pembayaran::with('alokasi.dokumen', 'alokasi.potongRef', 'kontak', 'akunKas', 'giro')->findOrFail($id);

        return view('pembayaran.lihat', ['b' => $b, 'jurnal' => Jurnal::with('baris.akun')->where('sumber_type', 'Pembayaran')->where('sumber_id', $id)->where('status', 'posting')->get()]);
    }

    public function batalBayar(int $id)
    {
        $b = Pembayaran::findOrFail($id);
        MesinPembayaran::batal($b);

        return back()->with('pesan', "Pembayaran {$b->nomor} dibatalkan.");
    }

    public function kuitansi(int $id)
    {
        $b = Pembayaran::with('alokasi.dokumen', 'kontak', 'perusahaan')->findOrFail($id);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('cetak.kuitansi', ['b' => $b])->setPaper('a5', 'landscape')->stream("kuitansi-{$b->id}.pdf");
    }

    /** Bayar banyak faktur pemasok sekaligus dalam satu kali simpan. */
    public function massal(Request $r)
    {
        $tagihan = Dokumen::with('kontak')->whereIn('jenis', ['faktur_beli', 'biaya'])->whereIn('status', Dokumen::TERBUKA)->whereNotNull('kontak_id')->where('mata_uang', Konteks::perusahaan()->mata_uang)->orderBy('jatuh_tempo')->get();
        if ($r->isMethod('get')) {
            return view('pembayaran.massal', ['tagihan' => $tagihan, 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id')]);
        }
        $r->validate(['tanggal' => 'required|date', 'akun_kas_id' => 'required|integer', 'pilih' => 'required|array'], ['pilih.required' => 'Centang faktur yang akan dibayar.']);
        $pilih = $tagihan->whereIn('id', array_map('intval', $r->pilih));
        DB::transaction(function () use ($pilih, $r) {
            foreach ($pilih->groupBy('kontak_id') as $k => $g) {
                MesinPembayaran::simpan(['arah' => 'bayar', 'tanggal' => $r->tanggal, 'kontak_id' => $k, 'akun_kas_id' => $r->akun_kas_id, 'metode' => 'transfer', 'alokasi' => $g->map(fn ($d) => ['dokumen_id' => $d->id, 'jumlah' => $d->sisa()])->all()]);
            }
        });

        return $this->selesai('/pembayaran?arah=bayar', $pilih->count().' faktur dibayar ke '.$pilih->groupBy('kontak_id')->count().' pemasok.');
    }

    public function giro()
    {
        return view('kas.giro', ['giro' => Giro::with('pembayaran.kontak')->orderByRaw("CASE status WHEN 'dipegang' THEN 0 ELSE 1 END")->orderBy('jatuh_tempo')->paginate(40), 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id')]);
    }

    public function aksiGiro(Request $r, int $id, string $aksi)
    {
        $g = Giro::with('pembayaran')->findOrFail($id);
        $t = $r->input('tanggal') ?: today()->toDateString();
        match ($aksi) {
            'cair' => MesinPembayaran::cairkanGiro($g, (int) $r->akun_kas_id, $t), 'tolak' => MesinPembayaran::tolakGiro($g, $t), 'batal' => MesinPembayaran::batalCair($g), default => abort(404),
        };

        return back()->with('pesan', "Giro {$g->nomor} diperbarui.");
    }

    // ---------- Mutasi bank ----------

    public function mutasi(Request $r, int $akun)
    {
        $a = Akun::kas()->findOrFail($akun);
        $data = MutasiBank::where('akun_id', $a->id)->when($r->status !== 'semua', fn ($q) => $q->where('status', $r->status ?: 'baru'))->orderByDesc('tanggal')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('kas.mutasi', ['a' => $a, 'data' => $data, 'calon' => $data->getCollection()->where('status', 'baru')->mapWithKeys(fn ($m) => [$m->id => MesinMutasi::calon($m)]), 'saldo' => MesinJurnal::saldo($a->id), 'akun' => self::akun(),
            'rekon' => Rekonsiliasi::where('akun_id', $a->id)->latest('tanggal')->limit(12)->get()]);
    }

    public function imporMutasi(Request $r, int $akun)
    {
        $a = Akun::kas()->findOrFail($akun);
        $r->validate(['berkas' => 'required|file|max:5120|mimes:csv,txt,xlsx,xls'], ['berkas.required' => 'Pilih berkas mutasi dari bank.', 'berkas.mimes' => 'Berkas harus CSV atau Excel.']);
        [$baru, $ganda, $otomatis] = MesinMutasi::impor($a, $r->file('berkas')->getRealPath(), $r->file('berkas')->getClientOriginalExtension());

        return back()->with('pesan', "{$baru} mutasi baru, {$ganda} sudah pernah diimpor, {$otomatis} langsung dicatat oleh aturan.");
    }

    public function aksiMutasi(Request $r, int $id, string $aksi)
    {
        $m = MutasiBank::findOrFail($id);
        match ($aksi) {
            'cocok' => MesinMutasi::cocokkan($m, JurnalBaris::findOrFail($r->jurnal_baris_id)), 'faktur' => MesinMutasi::bayarFaktur($m, Dokumen::findOrFail($r->dokumen_id)),
            'catat' => MesinMutasi::catat($m, (int) $r->akun_id, $r->kontak_id ? (int) $r->kontak_id : null), 'abaikan' => $m->update(['status' => 'abaikan']), 'lepas' => MesinMutasi::lepas($m), default => abort(404),
        };

        return back()->with('pesan', 'Mutasi diperbarui.');
    }

    public function rekonsiliasi(Request $r, int $akun)
    {
        $a = Akun::kas()->findOrFail($akun);
        $tanggal = $r->input('tanggal') ?: today()->toDateString();
        $baris = JurnalBaris::with('jurnal', 'kontak')->where('akun_id', $a->id)->where('posting', true)->whereNull('rekonsiliasi_id')->where('tanggal', '<=', $tanggal)->orderBy('tanggal')->get();
        $sudah = (int) JurnalBaris::where('akun_id', $a->id)->where('posting', true)->whereNotNull('rekonsiliasi_id')->sum(DB::raw('debit - kredit'));
        if ($r->isMethod('get')) {
            return view('kas.rekonsiliasi', ['a' => $a, 'baris' => $baris, 'sudah' => $sudah, 'tanggal' => $tanggal, 'cocok' => MutasiBank::where('akun_id', $a->id)->whereNotNull('jurnal_baris_id')->pluck('jurnal_baris_id')->all()]);
        }
        $pilih = $baris->whereIn('id', array_map('intval', (array) $r->pilih));
        $saldo = Uang::urai($r->saldo_bank);
        $jumlah = $sudah + $pilih->sum(fn ($b) => $b->debit - $b->kredit);
        if ($jumlah !== $saldo) {
            throw new GalatAkuntansi('Belum cocok: transaksi yang dicentang berjumlah '.Uang::rp($jumlah).', saldo bank '.Uang::rp($saldo).', selisih '.Uang::rp($saldo - $jumlah).'.');
        }
        DB::transaction(function () use ($a, $tanggal, $saldo, $jumlah, $pilih) {
            $k = Rekonsiliasi::create(['akun_id' => $a->id, 'tanggal' => $tanggal, 'saldo_bank' => $saldo, 'saldo_buku' => $jumlah, 'dibuat_oleh' => auth()->id()]);
            JurnalBaris::whereIn('id', $pilih->pluck('id'))->update(['rekonsiliasi_id' => $k->id]);
        });

        return $this->selesai("/kas/{$a->id}/mutasi", 'Rekonsiliasi disimpan. Transaksi yang sudah cocok tidak bisa diubah lagi.');
    }

    public function batalRekonsiliasi(int $id)
    {
        $k = Rekonsiliasi::findOrFail($id);
        if (Rekonsiliasi::where('akun_id', $k->akun_id)->where('id', '>', $id)->exists()) {
            throw new GalatAkuntansi('Batalkan rekonsiliasi yang lebih baru dulu.');
        }
        JurnalBaris::where('rekonsiliasi_id', $id)->update(['rekonsiliasi_id' => null]);
        $k->delete();

        return back()->with('pesan', 'Rekonsiliasi dibatalkan.');
    }

    // ---------- Catat cepat (tanpa istilah akuntansi) ----------

    public function cepat()
    {
        $aw = today()->startOfMonth()->toDateString();
        $kas = Akun::kas()->pluck('id');
        $q = fn () => JurnalBaris::where('posting', true)->whereIn('akun_id', $kas);

        return view('kas.cepat', [
            'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'masuk' => (int) $q()->where('tanggal', '>=', $aw)->sum('debit'), 'keluar' => (int) $q()->where('tanggal', '>=', $aw)->sum('kredit'), 'saldo' => (int) $q()->sum(DB::raw('debit - kredit')),
            'kategoriMasuk' => ['pendapatan' => 'Penjualan', 'pendapatan_jasa' => 'Jasa', 'modal' => 'Tambah modal', 'pendapatan_lain' => 'Lainnya'],
            'kategoriKeluar' => ['hpp' => 'Belanja barang', 'beban_gaji' => 'Gaji', 'beban_sewa' => 'Sewa', 'beban_utilitas' => 'Listrik, air, internet', 'beban_transportasi' => 'Transportasi', 'beban_perlengkapan' => 'Perlengkapan', 'beban_pemasaran' => 'Iklan', 'prive' => 'Diambil pemilik', 'beban_lain_lain' => 'Lainnya'],
            'terakhir' => $q()->with('jurnal.baris.akun')->latest('tanggal')->latest('id')->limit(15)->get(), 'utang' => self::ringkasUtang(), 'kontak' => Kontak::orderBy('nama')->pluck('nama', 'id'),
        ]);
    }

    private static function ringkasUtang()
    {
        return CatatanUtang::with('kontak')->groupBy('kontak_id')->selectRaw("kontak_id, SUM(CASE arah WHEN 'beri' THEN jumlah WHEN 'terima' THEN -jumlah ELSE 0 END) s, MIN(jatuh_tempo) tempo")->havingRaw("SUM(CASE arah WHEN 'beri' THEN jumlah WHEN 'terima' THEN -jumlah ELSE 0 END) <> 0")->get();
    }

    public function simpanCepat(Request $r)
    {
        $r->validate(['arah' => 'required|in:masuk,keluar', 'jumlah' => 'required', 'kategori' => 'required|string|max:40', 'akun_kas_id' => 'required|integer', 'tanggal' => 'required|date', 'keterangan' => 'nullable|string|max:300']);
        $n = Uang::urai($r->jumlah);
        if ($n <= 0) {
            throw new GalatAkuntansi('Isi jumlah uangnya.');
        }
        $kas = Akun::kas()->findOrFail($r->akun_kas_id)->id;
        $lawan = Peta::id($r->kategori);
        MesinJurnal::tulis(['tanggal' => $r->tanggal, 'jenis' => 'kas', 'keterangan' => $r->keterangan ?: Akun::find($lawan)->nama], [
            ['akun_id' => $r->arah === 'masuk' ? $kas : $lawan, 'debit' => $n], ['akun_id' => $r->arah === 'masuk' ? $lawan : $kas, 'kredit' => $n],
        ]);

        return back()->with('pesan', 'Tercatat.');
    }

    /** Catatan utang pelanggan ala buku warung: beri utang atau terima pelunasan. */
    public function catatUtang(Request $r)
    {
        $r->validate(['kontak_id' => 'nullable|integer', 'nama_baru' => 'required_without:kontak_id|nullable|string|max:120', 'arah' => 'required|in:beri,terima', 'jumlah' => 'required', 'tanggal' => 'required|date', 'jatuh_tempo' => 'nullable|date', 'keterangan' => 'nullable|string|max:200', 'akun_kas_id' => 'required|integer'], ['nama_baru.required_without' => 'Pilih kontak atau tulis nama baru.']);
        $n = Uang::urai($r->jumlah);
        if ($n <= 0) {
            throw new GalatAkuntansi('Isi jumlahnya.');
        }
        DB::transaction(function () use ($r, $n) {
            $k = $r->kontak_id ? Kontak::findOrFail($r->kontak_id) : Kontak::create(['nama' => $r->nama_baru, 'pelanggan' => true, 'kode' => \App\Akuntansi\Nomor::berikut('kontak')]);
            $beri = $r->arah === 'beri';
            $c = CatatanUtang::create(['kontak_id' => $k->id, 'arah' => $r->arah, 'tanggal' => $r->tanggal, 'jumlah' => $n, 'jatuh_tempo' => $r->jatuh_tempo, 'keterangan' => $r->keterangan, 'akun_kas_id' => Akun::kas()->findOrFail($r->akun_kas_id)->id]);
            MesinJurnal::tulis(['tanggal' => $r->tanggal, 'jenis' => 'kas', 'keterangan' => ($beri ? 'Utang ' : 'Pelunasan ').$k->nama.($r->keterangan ? ', '.$r->keterangan : '')], [
                ['akun_id' => Peta::id('piutang_lain'), 'debit' => $beri ? $n : -$n, 'kontak_id' => $k->id], ['akun_id' => $c->akun_kas_id, 'kredit' => $beri ? $n : -$n],
            ], $c);
        });

        return back()->with('pesan', 'Catatan utang disimpan.');
    }
}
