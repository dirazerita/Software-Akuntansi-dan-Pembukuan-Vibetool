<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinAset;
use App\Akuntansi\MesinBerulang;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\MesinKas;
use App\Akuntansi\Peta;
use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\Amortisasi;
use App\Models\Anggaran;
use App\Models\Aset;
use App\Models\Berulang;
use App\Models\Dokumen;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\Kontak;
use App\Models\Lampiran;
use App\Models\MutasiBank;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AkuntansiController extends Dasar
{
    // ---------- Bagan akun ----------

    public function bagan()
    {
        $saldo = JurnalBaris::where('posting', true)->groupBy('akun_id')->selectRaw('akun_id, SUM(debit - kredit) s')->pluck('s', 'akun_id');

        return view('akuntansi.akun', ['akun' => Akun::orderBy('kode')->get()->groupBy('tipe'), 'saldo' => $saldo]);
    }

    // ---------- Jurnal ----------

    public function jurnal(Request $r)
    {
        return view('akuntansi.jurnal', ['data' => Jurnal::with('pembuat')->when($r->jenis, fn ($q, $j) => $q->where('jenis', $j))->when($r->status, fn ($q, $s) => $q->where('status', $s))
            ->when($r->q, fn ($q, $c) => $q->where(fn ($x) => $x->where('nomor', 'like', "%{$c}%")->orWhere('keterangan', 'like', "%{$c}%")))->latest('tanggal')->latest('id')->paginate(50)->withQueryString()]);
    }

    public function formJurnal(Request $r, ?int $id = null)
    {
        $s = $id ? Jurnal::with('baris.akun')->findOrFail($id) : ($r->salin ? Jurnal::with('baris.akun')->findOrFail($r->salin) : null);
        if ($id && (! $s->manual() || $s->status !== 'draf' && $s->balik_dari_id)) {
            throw new GalatAkuntansi('Jurnal otomatis diubah lewat transaksi sumbernya.');
        }

        return view('akuntansi.jurnal-form', ['j' => $id ? $s : null, 'akun' => self::akun(), 'dimensi' => self::dimensi(), 'kontak' => Kontak::orderBy('nama')->pluck('nama', 'id'), 'data' => [
            'tanggal' => ($id ? $s->tanggal : today())->toDateString(), 'keterangan' => $s?->keterangan ?? '', 'jenis' => $id ? $s->jenis : 'umum', 'balik_pada' => $id ? $s->balik_pada?->toDateString() : '',
            'baris' => $s ? $s->baris->map(fn ($b) => ['akun_id' => $b->akun_id, 'akun_label' => $b->akun->namaLengkap(), 'debit' => $b->debit ? Uang::tulis($b->debit) : '', 'kredit' => $b->kredit ? Uang::tulis($b->kredit) : '', 'keterangan' => $b->keterangan ?? '', 'kontak_id' => $b->kontak_id ?? '', 'departemen_id' => $b->departemen_id ?? '', 'proyek_id' => $b->proyek_id ?? ''])->all() : [],
        ]]);
    }

    public function simpanJurnal(Request $r, ?int $id = null)
    {
        $r->validate(['tanggal' => 'required|date', 'keterangan' => 'nullable|string|max:2000', 'jenis' => 'required|in:umum,penyesuaian', 'balik_pada' => 'nullable|date|after:tanggal', 'baris' => 'required|array|min:2|max:500', 'baris.*.akun_id' => 'required|integer', 'baris.*.debit' => 'nullable|numeric', 'baris.*.kredit' => 'nullable|numeric', 'baris.*.keterangan' => 'nullable|string|max:500'],
            ['baris.min' => 'Jurnal butuh paling sedikit dua baris.', 'balik_pada.after' => 'Tanggal jurnal pembalik harus setelah tanggal jurnal.']);
        $j = DB::transaction(function () use ($r, $id) {
            $nomor = null;
            if ($id) {
                $lama = Jurnal::findOrFail($id);
                if (! $lama->manual()) {
                    throw new GalatAkuntansi('Jurnal otomatis diubah lewat transaksi sumbernya.');
                }
                MesinJurnal::cekKunci($lama->tanggal);
                if ($lama->baris()->whereNotNull('rekonsiliasi_id')->exists()) {
                    throw new GalatAkuntansi('Jurnal ini sudah masuk rekonsiliasi bank.');
                }
                Jurnal::where('balik_dari_id', $id)->get()->each->delete();
                MutasiBank::whereIn('jurnal_baris_id', $lama->baris()->pluck('id'))->update(['status' => 'baru', 'jurnal_baris_id' => null]);
                $nomor = $lama->nomor;
                $lama->delete();
            }
            $dim = fn ($b) => array_filter(['kontak_id' => $b['kontak_id'] ?? null, 'departemen_id' => $b['departemen_id'] ?? null, 'proyek_id' => $b['proyek_id'] ?? null]);
            foreach ($r->baris as $b) {
                foreach (['kontak_id' => Kontak::class, 'departemen_id' => \App\Models\Departemen::class, 'proyek_id' => \App\Models\Proyek::class] as $k => $kelas) {
                    if ($b[$k] ?? null) {
                        $kelas::findOrFail($b[$k]);
                    }
                }
            }
            $j = MesinJurnal::tulis(['nomor' => $nomor, 'tanggal' => $r->tanggal, 'jenis' => $r->jenis, 'keterangan' => $r->keterangan, 'balik_pada' => $r->balik_pada, 'status' => $r->boolean('posting') ? 'posting' : 'draf'],
                array_map(fn ($b) => ['akun_id' => (int) $b['akun_id'], 'debit' => Uang::urai((float) ($b['debit'] ?? 0)), 'kredit' => Uang::urai((float) ($b['kredit'] ?? 0)), 'keterangan' => $b['keterangan'] ?? null] + $dim($b), $r->baris))
                ?? throw new GalatAkuntansi('Isi debit dan kreditnya.');
            if ($r->balik_pada && $r->boolean('posting')) {
                MesinKas::balik($j, $r->balik_pada);
            }

            return $j;
        });

        return ['ke' => "/jurnal/{$j->id}"];
    }

    public function lihatJurnal(int $id)
    {
        $j = Jurnal::with('baris.akun', 'baris.kontak', 'pembuat')->findOrFail($id);
        $url = match ($j->sumber_type) {
            'Dokumen' => "/dokumen/{$j->sumber_id}", 'Pembayaran' => "/pembayaran/{$j->sumber_id}", 'GerakStok' => "/gerak-stok/{$j->sumber_id}", 'Penggajian' => "/gaji/{$j->sumber_id}", 'Pinjaman' => "/pinjaman/{$j->sumber_id}",
            'AsetRiwayat' => ($a = \App\Models\AsetRiwayat::find($j->sumber_id)) ? "/aset/{$a->aset_id}" : null, 'Aset' => "/aset/{$j->sumber_id}", 'TransferKas' => '/kas', 'Giro' => '/giro', default => null,
        };

        return view('akuntansi.jurnal-lihat', ['j' => $j, 'url' => $url, 'lampiran' => Lampiran::where('sumber_type', 'Jurnal')->where('sumber_id', $id)->get()]);
    }

    public function aksiJurnal(int $id, string $aksi)
    {
        $j = Jurnal::findOrFail($id);
        if (! $j->manual() && ! ($aksi === 'batal' && in_array($j->jenis, ['penutup', 'kurs', 'saldo_awal', 'kas'], true) && ! $j->sumber_type)) {
            throw new GalatAkuntansi('Jurnal otomatis diubah lewat transaksi sumbernya.');
        }
        DB::transaction(function () use ($j, $aksi) {
            if ($aksi === 'posting') {
                MesinJurnal::posting($j);
                if ($j->balik_pada) {
                    MesinKas::balik($j, $j->balik_pada->toDateString());
                }
            } elseif ($aksi === 'batal') {
                Jurnal::where('balik_dari_id', $j->id)->where('status', 'posting')->get()->each(fn ($x) => MesinJurnal::batalkan($x));
                $j->status === 'draf' ? $j->delete() : MesinJurnal::batalkan($j);
            }
        });

        return $aksi === 'batal' && ! Jurnal::whereKey($id)->exists() ? $this->selesai('/jurnal', 'Draf jurnal dihapus.') : back()->with('pesan', 'Jurnal diperbarui.');
    }

    // ---------- Saldo awal ----------

    public function saldoAwal(Request $r)
    {
        $lama = Jurnal::with('baris')->where('jenis', 'saldo_awal')->whereNull('sumber_type')->where('status', 'posting')->first();
        if ($r->isMethod('get')) {
            return view('akuntansi.saldo-awal', ['akun' => Akun::whereDoesntHave('anak')->whereNotIn('tipe', Akun::tipeKelompok('laba_rugi'))->whereNotIn('peran_sistem', ['piutang', 'utang', 'persediaan', 'saldo_awal'])->orWhere(fn ($q) => $q->whereNull('peran_sistem')->whereNotIn('tipe', Akun::tipeKelompok('laba_rugi'))->whereDoesntHave('anak'))->orderBy('kode')->get(),
                'isi' => $lama ? $lama->baris->groupBy('akun_id')->map(fn ($g) => $g->sum(fn ($b) => $b->debit - $b->kredit)) : collect(), 'tanggal' => $lama?->tanggal ?? Konteks::perusahaan()->awalTahunBuku(today())->subDay(),
                'faktur' => Dokumen::with('kontak')->whereIn('jenis', ['faktur_jual', 'faktur_beli'])->where('alasan', 'Saldo awal')->get(), 'kontak' => Kontak::orderBy('nama')->get(['id', 'nama'])->map(fn ($k) => ['id' => $k->id, 'label' => $k->nama])]);
        }
        $r->validate(['tanggal' => 'required|date', 'saldo' => 'array']);
        DB::transaction(function () use ($r, $lama) {
            if ($lama) {
                MesinJurnal::cekKunci($lama->tanggal);
                $lama->delete();
            }
            $baris = [];
            $total = 0;
            foreach (Akun::whereIn('id', array_keys((array) $r->saldo))->get() as $a) {
                $n = Uang::urai($r->saldo[$a->id]) * ($a->normalDebit() ? 1 : -1);
                if ($n) {
                    $baris[] = ['akun_id' => $a->id, 'debit' => $n];
                    $total += $n;
                }
            }
            if ($baris) {
                $baris[] = ['akun_id' => Peta::id('saldo_awal'), 'kredit' => $total];
                MesinJurnal::tulis(['tanggal' => $r->tanggal, 'jenis' => 'saldo_awal', 'keterangan' => 'Saldo awal'], $baris);
            }
        });

        return back()->with('pesan', 'Saldo awal disimpan.');
    }

    /** Piutang atau utang lama: dicatat sebagai faktur supaya bisa ditagih dan dibayar. */
    public function fakturAwal(Request $r)
    {
        $r->validate(['jenis' => 'required|in:faktur_jual,faktur_beli', 'kontak_id' => 'required|integer', 'nomor' => 'nullable|string|max:60', 'tanggal' => 'required|date', 'jatuh_tempo' => 'nullable|date', 'jumlah' => 'required']);
        \App\Akuntansi\MesinDokumen::simpan($r->only('jenis', 'kontak_id', 'nomor', 'tanggal', 'jatuh_tempo') + ['alasan' => 'Saldo awal', 'baris' => [['akun_id' => Peta::id('saldo_awal'), 'deskripsi' => 'Saldo awal', 'harga' => Uang::urai($r->jumlah)]]]);

        return back()->with('pesan', 'Faktur lama dicatat.');
    }

    // ---------- Anggaran ----------

    public function anggaran()
    {
        return view('akuntansi.anggaran', ['data' => Anggaran::with('departemen', 'proyek')->withSum('baris', 'jumlah')->latest('tahun')->get(), 'dimensi' => self::dimensi()]);
    }

    public function formAnggaran(Request $r, int $id)
    {
        $a = Anggaran::findOrFail($id);
        $akun = Akun::whereIn('tipe', Akun::tipeKelompok('laba_rugi'))->whereDoesntHave('anak')->orderBy('kode')->get();
        $lalu = (new \App\Laporan\Saringan(['dari' => ($a->tahun - 1).'-01-01', 'sampai' => ($a->tahun - 1).'-12-31']));

        return view('akuntansi.anggaran-form', ['a' => $a, 'akun' => $akun, 'isi' => $a->baris()->get()->groupBy('akun_id')->map(fn ($g) => $g->pluck('jumlah', 'bulan')), 'lalu' => $lalu->saldo($lalu->dari, $lalu->sampai, true)]);
    }

    public function simpanAnggaran(Request $r, ?int $id = null)
    {
        if (! $id) {
            $r->validate(['nama' => 'required|string|max:120', 'tahun' => 'required|integer|between:2000,2100']);
            $a = Anggaran::create($r->only('nama', 'tahun') + ['departemen_id' => $r->departemen_id ?: null, 'proyek_id' => $r->proyek_id ?: null]);

            return redirect("/anggaran/{$a->id}");
        }
        $a = Anggaran::findOrFail($id);
        $sah = Akun::whereIn('id', array_keys((array) $r->isi))->pluck('id')->all();
        DB::transaction(function () use ($a, $r, $sah) {
            $a->baris()->delete();
            foreach ((array) $r->isi as $akun => $bulan) {
                if (! in_array($akun, $sah)) {
                    continue;
                }
                foreach ($bulan as $b => $v) {
                    if ($b >= 1 && $b <= 12 && ($n = Uang::urai($v))) {
                        $a->baris()->create(['akun_id' => $akun, 'bulan' => $b, 'jumlah' => $n]);
                    }
                }
            }
        });

        return back()->with('pesan', 'Anggaran disimpan.');
    }

    public function hapusAnggaran(int $id)
    {
        Anggaran::findOrFail($id)->delete();

        return $this->selesai('/anggaran', 'Anggaran dihapus.');
    }

    // ---------- Berulang ----------

    public function berulang(Request $r)
    {
        $dok = $r->dokumen ? Dokumen::findOrFail($r->dokumen) : null;
        $jurnal = $r->jurnal ? Jurnal::findOrFail($r->jurnal) : null;

        return view('akuntansi.berulang', ['data' => Berulang::orderByDesc('aktif')->orderBy('berikutnya')->get(), 'dok' => $dok, 'jurnal' => $jurnal]);
    }

    public function simpanBerulang(Request $r)
    {
        $r->validate(['nama' => 'required|string|max:120', 'frekuensi' => 'required|in:harian,mingguan,bulanan,tahunan', 'setiap' => 'required|integer|between:1,60', 'berikutnya' => 'required|date', 'sampai' => 'nullable|date|after_or_equal:berikutnya', 'dokumen_id' => 'nullable|integer', 'jurnal_id' => 'nullable|integer']);
        if ($r->dokumen_id) {
            $d = Dokumen::with('baris')->findOrFail($r->dokumen_id);
            $isi = $d->only(['kontak_id', 'nama_kontak', 'gudang_id', 'akun_kas_id', 'sales_id', 'departemen_id', 'proyek_id', 'cabang_id', 'mata_uang', 'termasuk_pajak', 'diskon_persen', 'diskon', 'ongkir', 'catatan', 'syarat', 'total', 'kode_transaksi'])
                + ['baris' => $d->baris->map->only(['produk_id', 'akun_id', 'deskripsi', 'qty', 'satuan', 'harga', 'diskon_persen', 'diskon', 'pajak_id', 'potong_id', 'departemen_id', 'proyek_id'])->all()];
            $jenis = $d->jenis;
        } else {
            $j = Jurnal::with('baris')->findOrFail($r->jurnal_id);
            $isi = ['keterangan' => $j->keterangan, 'baris' => $j->baris->map->only(['akun_id', 'debit', 'kredit', 'keterangan', 'kontak_id', 'departemen_id', 'proyek_id'])->all()];
            $jenis = 'jurnal';
        }
        Berulang::create($r->only('nama', 'frekuensi', 'setiap', 'berikutnya', 'sampai') + ['jenis' => $jenis, 'isi' => $isi, 'langsung_posting' => $r->boolean('langsung_posting')]);

        return $this->selesai('/berulang', 'Jadwal berulang disimpan.');
    }

    public function aksiBerulang(int $id, string $aksi)
    {
        $b = Berulang::findOrFail($id);
        $aksi === 'hapus' ? $b->delete() : $b->update(['aktif' => ! $b->aktif]);

        return back()->with('pesan', 'Jadwal diperbarui.');
    }

    public function jalankanBerulang()
    {
        return back()->with('pesan', MesinBerulang::jalankan().' transaksi dibuat.');
    }

    // ---------- Amortisasi ----------

    public function amortisasi()
    {
        return view('akuntansi.amortisasi', ['data' => Amortisasi::with('akunAsal', 'akunTujuan')->latest('id')->get(), 'akun' => self::akun(), 'bawaan' => ['asal' => Peta::id('biaya_dimuka'), 'tujuan' => Peta::id('beban_sewa')]]);
    }

    public function simpanAmortisasi(Request $r)
    {
        $r->validate(['nama' => 'required|string|max:200', 'jenis' => 'required|in:beban,pendapatan', 'akun_asal_id' => 'required|integer', 'akun_tujuan_id' => 'required|integer|different:akun_asal_id', 'mulai' => 'required|date', 'bulan' => 'required|integer|between:1,600']);
        Akun::findOrFail($r->akun_asal_id);
        Akun::findOrFail($r->akun_tujuan_id);
        $n = Uang::urai($r->jumlah);
        if ($n <= 0) {
            throw new GalatAkuntansi('Isi jumlah yang dibagi.');
        }
        $a = Amortisasi::create($r->only('nama', 'jenis', 'akun_asal_id', 'akun_tujuan_id', 'mulai', 'bulan') + ['jumlah' => $n]);
        MesinKas::amortisasi(today()->subMonthNoOverflow()->format('Y-m'), $a);

        return back()->with('pesan', 'Jadwal disimpan. Bulan yang sudah lewat langsung dicatat.');
    }

    // ---------- Tutup buku ----------

    public function tutupBuku()
    {
        $p = Konteks::perusahaan();
        $bulan = today()->subMonthNoOverflow()->endOfMonth();
        $akhirTahun = $p->awalTahunBuku(today())->subDay();
        $aset = Aset::where('status', 'aktif')->where('metode', '!=', 'tidak')->where('metode', '!=', 'unit_produksi')->where('mulai_susut', '<=', $bulan->toDateString())->get()
            ->filter(fn ($a) => $a->akumulasi < $a->harga - $a->residu && ! $a->riwayat()->where('jenis', 'penyusutan')->where('periode', $bulan->format('Y-m'))->exists())->count();
        $cek = [
            ['Draf dokumen yang belum dicatat', Dokumen::whereIn('status', ['draf', 'menunggu'])->where('tanggal', '<=', $bulan->toDateString())->count(), '/cari?q='],
            ['Draf jurnal', Jurnal::where('status', 'draf')->where('tanggal', '<=', $bulan->toDateString())->count(), '/jurnal?status=draf'],
            ['Aset yang belum disusutkan bulan lalu', $aset, null],
            ['Mutasi bank yang belum dicocokkan', MutasiBank::where('status', 'baru')->where('tanggal', '<=', $bulan->toDateString())->count(), '/kas'],
            ['Saldo di akun penyeimbang saldo awal', MesinJurnal::saldo(Peta::id('saldo_awal')) ? 1 : 0, '/saldo-awal'],
        ];

        return view('akuntansi.tutup-buku', ['p' => $p, 'bulan' => $bulan, 'akhirTahun' => $akhirTahun, 'cek' => $cek, 'sudahTutup' => Jurnal::where('jenis', 'penutup')->where('status', 'posting')->orderByDesc('tanggal')->get()]);
    }

    public function aksiTutup(Request $r, string $aksi)
    {
        $p = Konteks::perusahaan();
        $pesan = '';
        switch ($aksi) {
            case 'susut':
                $periode = Carbon::parse($r->input('periode').'-01')->format('Y-m');
                $n = MesinAset::susutkan($periode);
                $m = MesinKas::amortisasi($periode);
                $pesan = "{$n} penyusutan dan {$m} amortisasi dicatat sampai {$periode}.";
                break;
            case 'kunci':
                $r->validate(['kunci_sampai' => 'nullable|date']);
                $p->update(['kunci_sampai' => $r->kunci_sampai ?: null]);
                $pesan = $r->kunci_sampai ? 'Transaksi sampai tanggal itu tidak bisa diubah lagi.' : 'Kunci periode dibuka.';
                break;
            case 'tahun':
                MesinKas::tutupTahun($p, $r->input('akhir'));
                $pesan = 'Tahun buku ditutup. Laba dipindah ke laba ditahan dan periodenya dikunci.';
                break;
            case 'kurs':
                $pesan = MesinKas::revaluasiKurs($r->input('tanggal') ?: today()->subMonthNoOverflow()->endOfMonth()->toDateString()) ? 'Penyesuaian kurs dicatat, dengan jurnal pembaliknya.' : 'Tidak ada saldo mata uang asing yang perlu disesuaikan.';
                break;
            default:
                abort(404);
        }

        return back()->with('pesan', $pesan);
    }
}
