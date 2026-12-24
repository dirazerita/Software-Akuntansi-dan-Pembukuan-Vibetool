<?php

namespace App\Akuntansi;

use App\Models\Akun;
use App\Models\Dokumen;
use App\Models\DokumenBaris;
use App\Models\Gudang;
use App\Models\JejakAudit;
use App\Models\Kontak;
use App\Models\Kurs;
use App\Models\Pajak;
use App\Models\PembayaranAlokasi;
use App\Models\Produk;
use App\Models\StokMutasi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Menyimpan, memposting, mengubah, dan membatalkan dokumen jual dan beli. */
final class MesinDokumen
{
    /**
     * Angka uang dalam sen, qty/persen/kurs x 10.000.
     *
     * @param  bool  $posting  false = simpan sebagai draf
     */
    public static function simpan(array $data, bool $posting = true, ?Dokumen $lama = null): Dokumen
    {
        return DB::transaction(function () use ($data, $posting, $lama) {
            Konteks::kunci($lama);
            if ($lama && ! in_array($lama->status, ['draf', 'menunggu', 'ditolak'], true)) {
                self::urungkan($lama);
            }
            $d = self::tulis($data, $lama);

            return $posting ? self::ajukan($d) : $d;
        });
    }

    private static function tulis(array $data, ?Dokumen $d): Dokumen
    {
        $p = Konteks::perusahaan();
        $jenis = $d->jenis ?? $data['jenis'];
        $info = Dokumen::JENIS[$jenis] ?? throw new GalatAkuntansi('Jenis dokumen tidak dikenal.');
        $tanggal = Carbon::parse($data['tanggal'] ?? today())->toDateString();
        $kontak = ($data['kontak_id'] ?? null) ? Kontak::findOrFail($data['kontak_id']) : null;
        $mataUang = $data['mata_uang'] ?? $p->mata_uang;
        $kurs = $mataUang === $p->mata_uang ? 10000 : (int) (($data['kurs'] ?? 0) ?: Kurs::pada($mataUang, $tanggal));
        if ($kurs <= 0) {
            throw new GalatAkuntansi('Kurs harus lebih dari nol.');
        }
        $asal = ($data['asal_id'] ?? null) ? Dokumen::findOrFail($data['asal_id']) : null;

        $baris = [];
        $urut = 0;
        foreach ($data['baris'] ?? [] as $b) {
            if (! ($b['produk_id'] ?? null) && ! ($b['akun_id'] ?? null) && trim((string) ($b['deskripsi'] ?? '')) === '') {
                continue;
            }
            $produk = ($b['produk_id'] ?? null) ? Produk::with('satuanLain', 'kategori')->findOrFail($b['produk_id']) : null;
            $akun = ($b['akun_id'] ?? null) ? Akun::findOrFail($b['akun_id']) : null;
            $qty = (int) ($b['qty'] ?? 10000);
            if ($qty <= 0) {
                throw new GalatAkuntansi('Jumlah barang harus lebih dari nol.');
            }
            $satuan = $b['satuan'] ?? $produk?->satuan;
            $baris[] = [
                'urutan' => ++$urut, 'produk_id' => $produk?->id, 'akun_id' => $akun?->id, 'asal_baris_id' => $b['asal_baris_id'] ?? null,
                'deskripsi' => $b['deskripsi'] ?? $produk?->namaLengkap(), 'qty' => $qty, 'satuan' => $satuan, 'konversi' => $produk ? $produk->konversi($satuan) : 10000,
                'harga' => (int) ($b['harga'] ?? 0), 'diskon_persen' => (int) ($b['diskon_persen'] ?? 0), 'diskon' => (int) ($b['diskon'] ?? 0),
                'pajak_id' => ($b['pajak_id'] ?? null) ?: null, 'potong_id' => ($b['potong_id'] ?? null) ?: null,
                'gudang_id' => ($b['gudang_id'] ?? null) ?: null, 'departemen_id' => ($b['departemen_id'] ?? null) ?: null, 'proyek_id' => ($b['proyek_id'] ?? null) ?: null,
                'batch' => ($b['batch'] ?? null) ?: null, 'kedaluwarsa' => ($b['kedaluwarsa'] ?? null) ?: null, 'seri' => ($b['seri'] ?? null) ?: null,
                'tanpa_diskon' => $akun && ! $produk && ($b['harga'] ?? 0) < 0,
            ];
        }
        if (! $baris) {
            throw new GalatAkuntansi('Isi paling sedikit satu baris.');
        }
        $pajak = Pajak::whereIn('id', array_filter([...array_column($baris, 'pajak_id'), ...array_column($baris, 'potong_id')]))->get()->keyBy('id')->all();
        foreach ($baris as $b) {
            foreach (['pajak_id' => false, 'potong_id' => true] as $k => $potong) {
                if ($b[$k] && (! isset($pajak[$b[$k]]) || $pajak[$b[$k]]->pemotongan !== $potong)) {
                    throw new GalatAkuntansi('Pajak pada baris tidak sesuai.');
                }
            }
        }
        if (Gudang::whereIn('id', $g = array_unique(array_filter([...array_column($baris, 'gudang_id'), $data['gudang_id'] ?? null])))->count() !== count($g)) {
            throw new GalatAkuntansi('Gudang tidak dikenal.');
        }
        $h = HitungDokumen::hitung($baris, [
            'termasuk_pajak' => $data['termasuk_pajak'] ?? false, 'diskon_persen' => (int) ($data['diskon_persen'] ?? 0), 'diskon' => (int) ($data['diskon'] ?? 0),
            'ongkir' => (int) ($data['ongkir'] ?? 0), 'pembulatan_ke' => $mataUang === 'IDR' ? (int) $p->setelan('pembulatan_ke', 0) * 100 : 0,
        ], $pajak);
        if ($h['total'] < 0) {
            throw new GalatAkuntansi('Total dokumen tidak boleh negatif.');
        }
        $termin = $kontak?->termin_hari ?? 0;
        $isi = [
            'jenis' => $jenis, 'tanggal' => $tanggal,
            'jatuh_tempo' => ($data['jatuh_tempo'] ?? null) ?: Carbon::parse($tanggal)->addDays($jenis === 'penawaran' ? 14 : $termin)->toDateString(),
            'kontak_id' => $kontak?->id, 'nama_kontak' => $kontak ? null : ($data['nama_kontak'] ?? null), 'asal_id' => $asal?->id,
            'gudang_id' => ($data['gudang_id'] ?? null) ?: Gudang::where('aktif', true)->orderByDesc('utama')->value('id'),
            'akun_kas_id' => ($data['akun_kas_id'] ?? null) ? Akun::kas()->findOrFail($data['akun_kas_id'])->id : null,
            'sales_id' => ($data['sales_id'] ?? null) ? Kontak::findOrFail($data['sales_id'])->id : $kontak?->sales_id,
            'departemen_id' => ($data['departemen_id'] ?? null) ?: null, 'proyek_id' => ($data['proyek_id'] ?? null) ?: null, 'cabang_id' => ($data['cabang_id'] ?? null) ?: Konteks::anggota()?->cabang_id,
            'mata_uang' => $mataUang, 'kurs' => $kurs, 'termasuk_pajak' => (bool) ($data['termasuk_pajak'] ?? false),
            'subtotal' => $h['subtotal'], 'diskon_persen' => (int) ($data['diskon_persen'] ?? 0), 'diskon' => $h['diskon'], 'ongkir' => $h['ongkir'],
            'dpp' => $h['dpp'], 'pajak' => $h['pajak'], 'potongan_pajak' => $h['potongan_pajak'], 'pembulatan' => $h['pembulatan'], 'total' => $h['total'], 'total_dasar' => 0,
            'terbayar' => 0, 'terbayar_dasar' => 0,
            'referensi' => $data['referensi'] ?? null, 'kode_transaksi' => $data['kode_transaksi'] ?? null, 'nomor_faktur_pajak' => $data['nomor_faktur_pajak'] ?? null, 'alasan' => $data['alasan'] ?? null,
            'catatan' => $data['catatan'] ?? null, 'syarat' => $data['syarat'] ?? null, 'kustom' => $data['kustom'] ?? null, 'meta' => $data['meta'] ?? $d?->meta, 'status' => 'draf',
        ];
        foreach (['departemen_id' => \App\Models\Departemen::class, 'proyek_id' => \App\Models\Proyek::class, 'cabang_id' => \App\Models\Cabang::class] as $k => $kelas) {
            foreach (array_unique(array_filter([$isi[$k], ...($k === 'cabang_id' ? [] : array_column($baris, $k))])) as $x) {
                $kelas::findOrFail($x);
            }
        }
        if ($nomor = trim((string) ($data['nomor'] ?? ''))) {
            if (Dokumen::where('jenis', $jenis)->where('nomor', $nomor)->when($d, fn ($q) => $q->whereKeyNot($d->id))->exists()) {
                throw new GalatAkuntansi("Nomor {$nomor} sudah dipakai.");
            }
            $isi['nomor'] = $nomor;
        }
        if ($d) {
            $d->update($isi);
            $d->baris()->delete();
        } else {
            $isi['nomor'] ??= Nomor::berikut($jenis, $tanggal);
            $d = Dokumen::create($isi + ['token' => Str::random(40), 'dibuat_oleh' => auth()->id()]);
        }
        foreach ($h['baris'] as $b) {
            unset($b['tanpa_diskon']);
            if ($b['asal_baris_id']) {
                $ab = DokumenBaris::with('dokumen')->find($b['asal_baris_id']);
                if (! $ab?->dokumen || ! $asal || $ab->produk_id !== $b['produk_id']) {
                    $b['asal_baris_id'] = null;
                }
            }
            $d->baris()->create($b);
        }

        return $d->load('baris');
    }

    /** Kirim untuk disetujui bila ada aturan yang kena; bila tidak, langsung sah. */
    public static function ajukan(Dokumen $d): Dokumen
    {
        if (Persetujuan::perlu($d)) {
            Persetujuan::minta($d);
            $d->update(['status' => 'menunggu']);

            return $d;
        }

        return self::sahkan($d);
    }

    public static function sahkan(Dokumen $d): Dokumen
    {
        return DB::transaction(function () use ($d) {
            Konteks::kunci($d);
            $d->load('baris.produk.kategori', 'baris.produk.komponen.komponen', 'baris.pajakRef', 'baris.potongRef', 'kontak', 'baris.asalBaris.dokumen');
            if (! in_array($d->status, ['draf', 'menunggu', 'ditolak'], true)) {
                throw new GalatAkuntansi('Dokumen ini sudah diproses.');
            }
            if ($d->info('jurnal')) {
                MesinJurnal::cekKunci($d->tanggal);
            }
            if (! $d->kontak_id && $d->tagihan() && ! $d->akun_kas_id) {
                throw new GalatAkuntansi('Pilih kontak, atau pilih akun kas bila langsung dibayar.');
            }
            self::cekBatas($d);
            $d->status = 'terbuka';
            $d->total_dasar = Uang::keDasar($d->total, $d->kurs);
            $d->save();
            match ($d->jenis) {
                'faktur_jual' => self::fakturJual($d),
                'retur_jual' => self::returJual($d),
                'surat_jalan' => self::suratJalan($d),
                'faktur_beli', 'biaya' => self::fakturBeli($d),
                'penerimaan' => self::penerimaan($d),
                'retur_beli' => self::returBeli($d),
                'kas_masuk' => self::kasMasuk($d),
                default => null,
            };
            if (in_array($d->jenis, ['faktur_jual', 'faktur_beli', 'biaya', 'kas_masuk', 'retur_jual', 'retur_beli'], true) && ($d->akun_kas_id || $d->total === 0)) {
                $d->update(['terbayar' => $d->total, 'terbayar_dasar' => $d->total_dasar, 'status' => 'lunas']);
            }
            self::tandaiAsal($d, 1);
            if (in_array($d->jenis, ['retur_jual', 'retur_beli'], true) && ! $d->akun_kas_id) {
                self::pakaiRetur($d);
            }
            Peristiwa::kirim($d->jenis.'.sah', $d);

            return $d->refresh();
        });
    }

    private static function cekBatas(Dokumen $d): void
    {
        if ($d->jenis !== 'faktur_jual') {
            return;
        }
        $p = Konteks::perusahaan();
        foreach ($d->baris as $b) {
            if ($b->produk && $b->produk->harga_minimum > 0) {
                $dasar = Uang::kaliBagi($b->produk->harga_minimum, $b->konversi, 10000);
                if (Uang::keDasar(Uang::kaliBagi($b->jumlah - $b->diskon_global, 10000, $b->qty), $d->kurs) < $dasar) {
                    throw new GalatAkuntansi("Harga {$b->produk->nama} di bawah harga minimum ".Uang::rp($dasar).'.');
                }
            }
        }
        if (! $d->kontak || $d->akun_kas_id) {
            return;
        }
        if ($d->kontak->batas_kredit > 0) {
            $sisa = $d->kontak->sisa('jual') + Uang::keDasar($d->total, $d->kurs);
            if ($sisa > $d->kontak->batas_kredit) {
                throw new GalatAkuntansi("Batas kredit {$d->kontak->nama} terlewati: piutang menjadi ".Uang::rp($sisa).' dari batas '.Uang::rp($d->kontak->batas_kredit).'.');
            }
        }
        if ($p->setelan('blokir_menunggak') && $d->kontak->dokumen()->where('jenis', 'faktur_jual')->whereIn('status', Dokumen::TERBUKA)->where('jatuh_tempo', '<', today()->toDateString())->where('id', '!=', $d->id)->exists()) {
            throw new GalatAkuntansi("{$d->kontak->nama} masih punya faktur lewat jatuh tempo.");
        }
    }

    /** Pengumpul baris jurnal dalam mata uang dokumen, dikonversi per akun. */
    private static function kumpul(Dokumen $d): object
    {
        return new class($d)
        {
            public array $isi = [];

            public function __construct(private Dokumen $d) {}

            /** nilai positif = debit, dalam mata uang dokumen */
            public function tambah(int $akun, int $nilai, ?DokumenBaris $b = null, bool $dasar = false): int
            {
                $n = $dasar ? $nilai : Uang::keDasar($nilai, $this->d->kurs);
                $dept = $b?->departemen_id ?? $this->d->departemen_id;
                $proyek = $b?->proyek_id ?? $this->d->proyek_id;
                $k = "{$akun}|{$dept}|{$proyek}";
                $this->isi[$k] ??= [
                    'akun_id' => $akun, 'debit' => 0, 'kredit' => 0, 'nilai_asing' => 0, 'kontak_id' => $this->d->kontak_id, 'departemen_id' => $dept, 'proyek_id' => $proyek,
                    'cabang_id' => $this->d->cabang_id, 'mata_uang' => $this->d->mata_uang,
                ];
                $this->isi[$k]['debit'] += $n;
                $this->isi[$k]['nilai_asing'] += $dasar ? 0 : $nilai;

                return $n;
            }

            /** Tutup jurnal dengan akun lawan; nilainya persis penyeimbang. */
            public function tutup(int $akun): int
            {
                $jumlah = -array_sum(array_column($this->isi, 'debit'));
                $this->tambah($akun, $jumlah, null, true);
                $this->isi["{$akun}|{$this->d->departemen_id}|{$this->d->proyek_id}"]['nilai_asing'] = $jumlah < 0 ? -$this->d->total : $this->d->total;

                return $jumlah;
            }

            public function baris(): array
            {
                $asing = $this->d->mata_uang !== Konteks::perusahaan()->mata_uang;

                return array_map(fn ($b) => $asing ? $b : ['nilai_asing' => null, 'mata_uang' => null] + $b, array_values($this->isi));
            }
        };
    }

    private static function catatJurnal(Dokumen $d, object $k, string $jenis): void
    {
        MesinJurnal::tulis([
            'tanggal' => $d->tanggal, 'jenis' => $jenis, 'keterangan' => $d->info('label').' '.$d->nomor.($d->kontak || $d->nama_kontak ? ', '.$d->namaKontak() : ''),
        ], $k->baris(), $d);
    }

    private static function akunPajak(Pajak $p, string $sisi): int
    {
        return ($sisi === 'jual' ? $p->akun_jual_id : $p->akun_beli_id) ?? throw new GalatAkuntansi("Akun untuk pajak {$p->nama} belum diatur.");
    }

    private static function gudang(Dokumen $d, DokumenBaris $b): int
    {
        return $b->gudang_id ?? $d->gudang_id ?? Gudang::utama()->id;
    }

    private static function qtyDasar(DokumenBaris $b): int
    {
        return Uang::kaliBagi($b->qty, $b->konversi, 10000);
    }

    private static function keluarkan(Dokumen $d, string $jenis): void
    {
        foreach ($d->baris as $b) {
            if (! $b->produk || $b->asalBaris?->dokumen?->jenis === 'surat_jalan') {
                continue;
            }
            $lain = ['baris_id' => $b->id, 'batch' => $b->batch, 'seri' => $b->seri, 'kedaluwarsa' => $b->kedaluwarsa?->toDateString()];
            if ($b->produk->berstok()) {
                MesinStok::keluar($b->produk, self::gudang($d, $b), $d->tanggal->toDateString(), self::qtyDasar($b), $jenis, $d, $lain);
            } elseif ($b->produk->jenis === 'bundel') {
                foreach ($b->produk->komponen as $k) {
                    if ($k->komponen->berstok()) {
                        MesinStok::keluar($k->komponen, self::gudang($d, $b), $d->tanggal->toDateString(), Uang::kaliBagi(self::qtyDasar($b), $k->qty, 10000), $jenis, $d, ['baris_id' => $b->id]);
                    }
                }
            }
        }
    }

    private static function fakturJual(Dokumen $d): void
    {
        $k = self::kumpul($d);
        foreach ($d->baris as $b) {
            $k->tambah($b->akun_id ?? $b->produk?->akunId('penjualan') ?? Peta::id('pendapatan'), -$b->dpp, $b);
            if ($b->pajak) {
                $k->tambah(self::akunPajak($b->pajakRef, 'jual'), -$b->pajak);
            }
            if ($b->potongan) {
                $k->tambah(self::akunPajak($b->potongRef, 'jual'), $b->potongan);
            }
        }
        if ($d->ongkir) {
            $k->tambah(Peta::id('pendapatan_ongkir'), -$d->ongkir);
        }
        if ($d->pembulatan) {
            $k->tambah(Peta::id('pembulatan'), -$d->pembulatan);
        }
        $d->update(['total_dasar' => $k->tutup($d->akun_kas_id ?? Peta::id('piutang'))]);
        self::catatJurnal($d, $k, 'penjualan');
        self::keluarkan($d, 'penjualan');
        MesinStok::jurnal($d);
    }

    private static function returJual(Dokumen $d): void
    {
        $k = self::kumpul($d);
        foreach ($d->baris as $b) {
            $k->tambah($b->akun_id ?? Peta::id('retur_jual'), $b->dpp, $b);
            if ($b->pajak) {
                $k->tambah(self::akunPajak($b->pajakRef, 'jual'), $b->pajak);
            }
            if ($b->potongan) {
                $k->tambah(self::akunPajak($b->potongRef, 'jual'), -$b->potongan);
            }
        }
        if ($d->ongkir) {
            $k->tambah(Peta::id('pendapatan_ongkir'), $d->ongkir);
        }
        if ($d->pembulatan) {
            $k->tambah(Peta::id('pembulatan'), $d->pembulatan);
        }
        $d->update(['total_dasar' => -$k->tutup($d->akun_kas_id ?? Peta::id('piutang'))]);
        self::catatJurnal($d, $k, 'penjualan');

        foreach ($d->baris as $b) {
            if (! $b->produk || ($d->meta['tanpa_stok'] ?? false)) {
                continue;
            }
            $lain = ['baris_id' => $b->id, 'batch' => $b->batch, 'seri' => $b->seri, 'kedaluwarsa' => $b->kedaluwarsa?->toDateString()];
            $target = $b->produk->berstok() ? [[$b->produk, self::qtyDasar($b)]]
                : ($b->produk->jenis === 'bundel' ? $b->produk->komponen->filter(fn ($x) => $x->komponen->berstok())->map(fn ($x) => [$x->komponen, Uang::kaliBagi(self::qtyDasar($b), $x->qty, 10000)])->all() : []);
            foreach ($target as [$produk, $qty]) {
                // Harga pokok retur mengikuti harga pokok penjualan asalnya.
                $asal = self::mutasiAsal($b, $produk->id);
                $nilai = $asal ? Uang::kaliBagi(-$asal->nilai, $qty, -$asal->qty) : Uang::kaliQty($produk->hppRata() ?: $produk->harga_beli, $qty);
                if ($asal && $produk->lacak === 'batch' && ! $lain['batch']) {
                    $lain['batch'] = $asal->batch;
                    $lain['kedaluwarsa'] = $asal->kedaluwarsa?->toDateString();
                }
                MesinStok::masukIkut($produk, self::gudang($d, $b), $d->tanggal->toDateString(), $qty, $nilai, 'retur_jual', $d, ['rujuk_id' => $asal?->id] + $lain);
            }
        }
        MesinStok::jurnal($d);
    }

    private static function mutasiAsal(DokumenBaris $b, int $produkId): ?StokMutasi
    {
        $a = $b->asalBaris;
        while ($a) {
            $m = StokMutasi::where('baris_id', $a->id)->where('sumber_type', 'Dokumen')->where('produk_id', $produkId)->where('qty', '<', 0)->first();
            if ($m) {
                return $m;
            }
            $a = $a->asalBaris;
        }

        return null;
    }

    private static function suratJalan(Dokumen $d): void
    {
        self::keluarkan($d, 'pengiriman');
        MesinStok::jurnal($d);
    }

    /** Nilai barang masuk per baris dalam mata uang dasar, termasuk pajak yang tidak dapat dikreditkan. */
    private static function nilaiMasuk(Dokumen $d): array
    {
        $barang = $d->baris->filter(fn ($b) => $b->produk?->berstok());
        $ongkir = $d->ongkir && $barang->isNotEmpty() ? Uang::alokasi($d->ongkir, $barang->mapWithKeys(fn ($b) => [$b->id => max(0, $b->dpp)])->all()) : [];
        $hasil = [];
        foreach ($d->baris as $b) {
            $hasil[$b->id] = $b->dpp + (self::pajakDikreditkan($b) ? 0 : $b->pajak) + ($ongkir[$b->id] ?? 0);
        }

        return $hasil;
    }

    private static function pajakDikreditkan(DokumenBaris $b): bool
    {
        return $b->pajak && $b->pajakRef->jenis === 'ppn' && Konteks::perusahaan()->pkp;
    }

    private static function fakturBeli(Dokumen $d): void
    {
        $k = self::kumpul($d);
        $nilai = self::nilaiMasuk($d);
        $adaBarang = $d->baris->contains(fn ($b) => $b->produk?->berstok());
        foreach ($d->baris as $b) {
            $terima = $b->asalBaris?->dokumen?->jenis === 'penerimaan' ? $b->asalBaris : null;
            if ($terima && $b->produk?->berstok()) {
                // Barang sudah masuk lewat penerimaan: tutup akun perantaranya, selisih harga dicatat terpisah.
                $total = (int) StokMutasi::where('sumber_type', 'Dokumen')->where('baris_id', $terima->id)->where('jenis', 'penerimaan')->sum('nilai');
                $sebelum = (int) DokumenBaris::where('asal_baris_id', $terima->id)->where('id', '<', $b->id)->whereHas('dokumen', fn ($q) => $q->where('jenis', 'faktur_beli')->whereIn('status', Dokumen::SAH))->sum('qty');
                $porsi = Uang::kaliBagi($total, $sebelum + $b->qty, $terima->qty) - Uang::kaliBagi($total, $sebelum, $terima->qty);
                $k->tambah(Peta::id('penerimaan_belum_ditagih'), $porsi, $b, true);
                $k->tambah(Peta::id('selisih_harga'), Uang::keDasar($nilai[$b->id], $d->kurs) - $porsi, $b, true);
            } elseif ($b->produk?->berstok()) {
                $n = $k->tambah($b->produk->akunId('persediaan'), $nilai[$b->id], $b);
                MesinStok::masuk($b->produk, self::gudang($d, $b), $d->tanggal->toDateString(), self::qtyDasar($b), $n, 'pembelian', $d,
                    ['baris_id' => $b->id, 'batch' => $b->batch, 'seri' => $b->seri, 'kedaluwarsa' => $b->kedaluwarsa?->toDateString()]);
                self::catatHargaBeli($b, $d);
            } else {
                $akun = $b->akun_id ?? ($b->produk ? $b->produk->akunId('hpp') : Peta::id('beban_lain_lain'));
                $k->tambah($akun, $nilai[$b->id], $b);
            }
            if (self::pajakDikreditkan($b)) {
                $k->tambah(self::akunPajak($b->pajakRef, 'beli'), $b->pajak);
            }
            if ($b->potongan) {
                $k->tambah(self::akunPajak($b->potongRef, 'beli'), -$b->potongan);
            }
        }
        if ($d->ongkir && ! $adaBarang) {
            $k->tambah(Peta::id('beban_ongkir'), $d->ongkir);
        }
        if ($d->pembulatan) {
            $k->tambah(Peta::id('pembulatan'), $d->pembulatan);
        }
        $d->update(['total_dasar' => -$k->tutup($d->akun_kas_id ?? Peta::id('utang'))]);
        self::catatJurnal($d, $k, $d->jenis === 'biaya' && $d->akun_kas_id ? 'kas' : 'pembelian');
    }

    private static function catatHargaBeli(DokumenBaris $b, Dokumen $d): void
    {
        $satuan = Uang::kaliBagi(Uang::keDasar($b->dpp, $d->kurs), 10000, max(1, self::qtyDasar($b)));
        if ($satuan > 0) {
            Produk::whereKey($b->produk_id)->update(['harga_beli' => $satuan]);
        }
    }

    private static function penerimaan(Dokumen $d): void
    {
        $k = self::kumpul($d);
        $nilai = self::nilaiMasuk($d);
        foreach ($d->baris as $b) {
            if (! $b->produk?->berstok()) {
                continue;
            }
            $n = $k->tambah($b->produk->akunId('persediaan'), $nilai[$b->id], $b);
            MesinStok::masuk($b->produk, self::gudang($d, $b), $d->tanggal->toDateString(), self::qtyDasar($b), $n, 'penerimaan', $d,
                ['baris_id' => $b->id, 'batch' => $b->batch, 'seri' => $b->seri, 'kedaluwarsa' => $b->kedaluwarsa?->toDateString()]);
            self::catatHargaBeli($b, $d);
        }
        if ($k->isi) {
            $k->tutup(Peta::id('penerimaan_belum_ditagih'));
            self::catatJurnal($d, $k, 'pembelian');
        }
    }

    private static function returBeli(Dokumen $d): void
    {
        $k = self::kumpul($d);
        foreach ($d->baris as $b) {
            $berstok = $b->produk?->berstok() && ! ($d->meta['tanpa_stok'] ?? false);
            $nilai = $b->dpp + (self::pajakDikreditkan($b) ? 0 : $b->pajak);
            $k->tambah($b->akun_id ?? ($berstok || $b->produk?->berstok() ? Peta::id('selisih_harga') : ($b->produk ? $b->produk->akunId('hpp') : Peta::id('beban_lain_lain'))), -$nilai, $b);
            if (self::pajakDikreditkan($b)) {
                $k->tambah(self::akunPajak($b->pajakRef, 'beli'), -$b->pajak);
            }
            if ($b->potongan) {
                $k->tambah(self::akunPajak($b->potongRef, 'beli'), $b->potongan);
            }
            if ($berstok) {
                MesinStok::keluar($b->produk, self::gudang($d, $b), $d->tanggal->toDateString(), self::qtyDasar($b), 'retur_beli', $d,
                    ['baris_id' => $b->id, 'batch' => $b->batch, 'seri' => $b->seri]);
            }
        }
        if ($d->pembulatan) {
            $k->tambah(Peta::id('pembulatan'), -$d->pembulatan);
        }
        if ($d->ongkir) {
            $k->tambah(Peta::id('beban_ongkir'), -$d->ongkir);
        }
        $d->update(['total_dasar' => $k->tutup($d->akun_kas_id ?? Peta::id('utang'))]);
        self::catatJurnal($d, $k, 'pembelian');
        MesinStok::jurnal($d);
    }

    private static function kasMasuk(Dokumen $d): void
    {
        if (! $d->akun_kas_id) {
            throw new GalatAkuntansi('Pilih akun kas atau bank penerima.');
        }
        $k = self::kumpul($d);
        foreach ($d->baris as $b) {
            $k->tambah($b->akun_id ?? Peta::id('pendapatan_lain'), -$b->dpp, $b);
            if ($b->pajak) {
                $k->tambah(self::akunPajak($b->pajakRef, 'jual'), -$b->pajak);
            }
            if ($b->potongan) {
                $k->tambah(self::akunPajak($b->potongRef, 'jual'), $b->potongan);
            }
        }
        if ($d->pembulatan) {
            $k->tambah(Peta::id('pembulatan'), -$d->pembulatan);
        }
        if ($d->ongkir) {
            $k->tambah(Peta::id('pendapatan_lain'), -$d->ongkir);
        }
        $d->update(['total_dasar' => $k->tutup($d->akun_kas_id)]);
        self::catatJurnal($d, $k, 'kas');
    }

    /** Perbarui jumlah terkirim/ditagih di dokumen asal. */
    private static function tandaiAsal(Dokumen $d, int $arah): void
    {
        $kirim = in_array($d->jenis, ['surat_jalan', 'penerimaan'], true);
        $tagih = in_array($d->jenis, ['faktur_jual', 'faktur_beli'], true);
        $sentuh = [];
        foreach ($d->baris as $b) {
            $a = $b->asal_baris_id ? DokumenBaris::find($b->asal_baris_id) : null;
            $sudahKirim = false;
            while ($a) {
                $dok = Dokumen::find($a->dokumen_id);
                if (! $dok || in_array($dok->jenis, ['penawaran', 'permintaan_beli', 'permintaan_harga'], true)) {
                    if ($dok && $arah > 0) {
                        $dok->update(['status' => 'selesai']);
                    }
                    break;
                }
                if (in_array($d->jenis, ['retur_jual', 'retur_beli'], true)) {
                    break;
                }
                $barang = in_array($dok->jenis, ['pesanan_jual', 'pesanan_beli'], true);
                if ($tagih) {
                    $a->increment('qty_ditagih', $arah * $b->qty);
                    if ($barang && ! $sudahKirim) {
                        $a->increment('qty_terpenuhi', $arah * $b->qty);
                    }
                    $sudahKirim = $sudahKirim || in_array($dok->jenis, ['surat_jalan', 'penerimaan'], true);
                } elseif ($kirim && $barang) {
                    $a->increment('qty_terpenuhi', $arah * $b->qty);
                }
                $lebih = $a->refresh();
                if ($arah > 0 && ($lebih->qty_ditagih > $a->qty || ($lebih->qty_terpenuhi > $a->qty && ! Konteks::perusahaan()->setelan('boleh_kirim_lebih')))) {
                    throw new GalatAkuntansi("Jumlah {$a->deskripsi} melebihi {$dok->info('label')} {$dok->nomor}.");
                }
                $sentuh[$dok->id] = $dok;
                $a = $a->asal_baris_id ? DokumenBaris::find($a->asal_baris_id) : null;
            }
        }
        if ($d->asal && ! $sentuh && $arah > 0 && in_array($d->asal->jenis, ['penawaran', 'permintaan_beli', 'permintaan_harga'], true)) {
            $d->asal->update(['status' => 'selesai']);
        }
        foreach ($sentuh as $dok) {
            $b = $dok->baris()->get();
            $kolom = 'qty_ditagih';
            $semua = $b->every(fn ($x) => $x->$kolom >= $x->qty);
            $ada = $b->contains(fn ($x) => $x->qty_ditagih > 0 || $x->qty_terpenuhi > 0);
            $dok->update(['status' => $semua ? 'selesai' : ($ada ? 'sebagian' : 'terbuka')]);
        }
    }

    /** Nota retur langsung memotong sisa faktur asalnya. */
    private static function pakaiRetur(Dokumen $d): void
    {
        $asal = $d->asal;
        if (! $asal || ! in_array($asal->jenis, ['faktur_jual', 'faktur_beli'], true) || $asal->mata_uang !== $d->mata_uang) {
            return;
        }
        $n = min($asal->sisa(), $d->total);
        if ($n > 0) {
            MesinPembayaran::simpan([
                'arah' => $d->info('sisi') === 'jual' ? 'terima' : 'bayar', 'tanggal' => $d->tanggal->toDateString(), 'kontak_id' => $d->kontak_id, 'metode' => 'nota',
                'mata_uang' => $d->mata_uang, 'kurs' => $d->kurs, 'catatan' => "Retur {$d->nomor} memotong {$asal->nomor}",
                'alokasi' => [['dokumen_id' => $asal->id, 'jumlah' => $n], ['dokumen_id' => $d->id, 'jumlah' => $n]],
            ]);
        }
    }

    /** Lepas semua akibat dokumen yang sudah sah supaya bisa diubah. */
    public static function urungkan(Dokumen $d, bool $batal = false): void
    {
        if (! in_array($d->status, Dokumen::SAH, true)) {
            return;
        }
        if ($d->info('jurnal')) {
            MesinJurnal::cekKunci($d->tanggal);
        }
        $lanjut = $d->lanjutan()->whereNotIn('status', ['batal', 'ditolak'])->first();
        if ($lanjut) {
            throw new GalatAkuntansi("Dokumen ini sudah dilanjutkan ke {$lanjut->info('label')} {$lanjut->nomor}. Batalkan yang itu dulu.");
        }
        $nota = PembayaranAlokasi::with('pembayaran')->where('dokumen_id', $d->id)->whereHas('pembayaran', fn ($q) => $q->where('status', 'posting'))->get();
        if (in_array($d->jenis, ['retur_jual', 'retur_beli'], true)) {
            foreach ($nota->filter(fn ($a) => $a->pembayaran->metode === 'nota') as $a) {
                MesinPembayaran::batal($a->pembayaran);
            }
            $nota = $nota->reject(fn ($a) => $a->pembayaran->metode === 'nota');
        }
        if ($nota->isNotEmpty()) {
            throw new GalatAkuntansi("Dokumen ini sudah punya pembayaran {$nota->first()->pembayaran->nomor}. Batalkan pembayarannya dulu.");
        }
        $d->load('baris', 'asal');
        self::tandaiAsal($d, -1);
        $batal ? MesinJurnal::batalkanSumber($d) : MesinJurnal::hapusSumber($d);
        MesinStok::hapusSumber($d);
        $d->update(['status' => 'draf', 'terbayar' => 0, 'terbayar_dasar' => 0]);
    }

    public static function batal(Dokumen $d, ?string $alasan = null): void
    {
        DB::transaction(function () use ($d, $alasan) {
            Konteks::kunci($d);
            JejakAudit::$alasan = $alasan;
            try {
                self::urungkan($d, true);
                $d->update(['status' => 'batal', 'alasan' => $alasan ?? $d->alasan]);
                Peristiwa::kirim($d->jenis.'.batal', $d);
            } finally {
                JejakAudit::$alasan = null;
            }
        });
    }

    /** Data awal untuk membuat dokumen lanjutan. */
    public static function salinUntuk(Dokumen $d, string $jenis, ?int $persenTermin = null): array
    {
        $d->load('baris.produk');
        $retur = in_array($jenis, ['retur_jual', 'retur_beli'], true);
        $baris = [];
        foreach ($d->baris as $b) {
            $sisa = $b->qty;
            if (in_array($d->jenis, ['pesanan_jual', 'pesanan_beli', 'surat_jalan', 'penerimaan'], true)) {
                $sisa -= in_array($jenis, ['surat_jalan', 'penerimaan'], true) ? $b->qty_terpenuhi : $b->qty_ditagih;
            }
            if ($retur) {
                $sisa -= (int) DokumenBaris::where('asal_baris_id', $b->id)->whereHas('dokumen', fn ($q) => $q->where('jenis', $jenis)->whereIn('status', Dokumen::SAH))->sum('qty');
            }
            if ($persenTermin) {
                $sisa = min($sisa, Uang::persen($b->qty, $persenTermin));
            }
            if ($sisa <= 0 || (in_array($jenis, ['surat_jalan', 'penerimaan'], true) && ! $b->produk_id)) {
                continue;
            }
            $baris[] = [
                'produk_id' => $b->produk_id, 'akun_id' => $retur && ! $b->produk_id ? null : $b->akun_id, 'asal_baris_id' => $b->id, 'deskripsi' => $b->deskripsi, 'qty' => $sisa, 'satuan' => $b->satuan,
                'harga' => $b->harga, 'diskon_persen' => $b->diskon_persen, 'diskon' => $b->diskon_persen ? 0 : Uang::kaliBagi($b->diskon, $sisa, $b->qty), 'pajak_id' => $b->pajak_id, 'potong_id' => $b->potong_id,
                'gudang_id' => $b->gudang_id, 'departemen_id' => $b->departemen_id, 'proyek_id' => $b->proyek_id, 'batch' => $b->batch, 'kedaluwarsa' => $b->kedaluwarsa?->toDateString(), 'seri' => $b->seri,
            ];
        }

        return [
            'jenis' => $jenis, 'asal_id' => $d->id, 'kontak_id' => $d->kontak_id, 'nama_kontak' => $d->nama_kontak, 'gudang_id' => $d->gudang_id, 'sales_id' => $d->sales_id,
            'departemen_id' => $d->departemen_id, 'proyek_id' => $d->proyek_id, 'cabang_id' => $d->cabang_id, 'mata_uang' => $d->mata_uang, 'kurs' => $d->kurs, 'termasuk_pajak' => $d->termasuk_pajak,
            'diskon_persen' => $d->diskon_persen, 'diskon' => $d->diskon_persen || $retur || $persenTermin ? 0 : $d->diskon, 'ongkir' => $retur || $persenTermin ? 0 : $d->ongkir,
            'kode_transaksi' => $d->kode_transaksi, 'referensi' => $d->referensi, 'syarat' => $d->syarat, 'catatan' => $d->catatan, 'baris' => $baris,
        ];
    }
}
