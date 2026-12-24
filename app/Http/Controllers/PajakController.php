<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\MesinJurnal;
use App\Akuntansi\Peta;
use App\Akuntansi\Tarif;
use App\Akuntansi\Uang;
use App\Laporan\Laporan;
use App\Laporan\Pajakan;
use App\Models\Akun;
use App\Models\Dokumen;
use App\Models\KirimanPajak;
use App\Sambungan\Pajak\Pengirim;
use App\Support\Coretax;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PajakController extends Dasar
{
    private const SETOR = ['ppn' => 'PPN', 'utang_pph21' => 'PPh 21', 'utang_pph23' => 'PPh 23 dan 22', 'utang_pph42' => 'PPh 4 ayat 2', 'pph25' => 'Angsuran PPh 25', 'utang_pph' => 'PPh badan atau UMKM'];

    public function index(Request $r)
    {
        $bulan = Carbon::parse(($r->bulan ?: today()->subMonthNoOverflow()->format('Y-m')).'-01');
        [$d, $s] = [$bulan->toDateString(), $bulan->copy()->endOfMonth()->toDateString()];
        $u = Konteks::perusahaan();
        $faktur = Dokumen::with('kontak', 'baris.pajakRef', 'baris.produk')->where('jenis', 'faktur_jual')->whereIn('status', Dokumen::SAH)->where('pajak', '>', 0)->whereBetween('tanggal', [$d, $s])->orderBy('tanggal')->get();
        $saldo = fn (string $p) => ($a = Peta::akun($p))->normalDebit() ? MesinJurnal::saldo($a->id, $s) : -MesinJurnal::saldo($a->id, $s);
        $umkm = Pajakan::statusUmkm($u, $bulan->year);
        $kapan = fn (int $hari) => $bulan->copy()->addMonthNoOverflow()->day($hari);

        return view('pajak.index', [
            'bulan' => $bulan, 'faktur' => $faktur->map(fn ($f) => [$f, Coretax::masalah($f)]), 'potong' => Pajakan::pemotongan('beli', $d, $s), 'umkm' => $umkm, 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'setor' => self::SETOR,
            'kewajiban' => array_filter([
                $u->pkp ? ['PPN', $saldo('ppn_keluaran') - $saldo('ppn_masukan') + $saldo('utang_ppn'), $bulan->copy()->addMonthNoOverflow()->endOfMonth(), '/laporan/ppn'] : null,
                ['PPh 21', $saldo('utang_pph21'), $kapan(15), '/laporan/pph21'], ['PPh 23 dan 22', $saldo('utang_pph23'), $kapan(15), '/laporan/pph'], ['PPh 4 ayat 2', $saldo('utang_pph42'), $kapan(15), '/laporan/pph'],
                $umkm[0] && $u->bentuk_usaha !== 'yayasan' && ! $u->setelan('pajak.tarif_umum') ? ['PPh final UMKM 0,5%', Laporan::buat('umkm', ['sampai' => $s])->nilai($bulan->translatedFormat('F'), 5) ?? 0, $kapan(15), '/laporan/umkm'] : null,
            ]),
        ]);
    }

    public function ekspor(Request $r, string $jenis)
    {
        $r->validate(['bulan' => 'required|date_format:Y-m']);
        $b = Carbon::parse($r->bulan.'-01');
        [$d, $s] = [$b->toDateString(), $b->copy()->endOfMonth()->toDateString()];
        if ($jenis === 'faktur') {
            $q = Dokumen::with('kontak', 'baris.pajakRef', 'baris.produk')->where('jenis', 'faktur_jual')->whereIn('status', Dokumen::SAH)->where('pajak', '>', 0)->whereBetween('tanggal', [$d, $s]);
            $r->filled('id') ? $q->whereIn('id', array_map('intval', (array) $r->id)) : $q->whereNull('nomor_faktur_pajak');
            $isi = Coretax::faktur($q->orderBy('tanggal')->get());
        } else {
            $isi = match ($jenis) {
                'bupot' => Coretax::buktiPotong($d, $s), 'pph21' => Coretax::pph21($b->year, $b->month), default => abort(404)
            };
        }

        return response($isi, 200, ['Content-Type' => 'application/xml', 'Content-Disposition' => "attachment; filename=\"coretax-{$jenis}-{$r->bulan}.xml\""]);
    }

    // ---------- Kirim lewat PJAP ----------

    /** Kode akun pajak dan jenis setoran untuk kode billing. */
    private const BILLING = ['411211-100' => 'PPN dalam negeri', '411121-100' => 'PPh 21', '411124-100' => 'PPh 23', '411122-100' => 'PPh 22', '411128-420' => 'PPh final UMKM', '411128-402' => 'PPh final sewa tanah atau bangunan', '411128-409' => 'PPh final jasa konstruksi', '411126-100' => 'Angsuran PPh 25 badan', '411125-100' => 'Angsuran PPh 25 orang pribadi', '411618-100' => 'Deposit pajak'];

    public function kirim(Request $r)
    {
        $bulan = Carbon::parse(($r->bulan ?: today()->subMonthNoOverflow()->format('Y-m')).'-01');
        [$d, $s] = [$bulan->toDateString(), $bulan->copy()->endOfMonth()->toDateString()];
        $sambung = Pengirim::sambungan();
        $coba = $sambung ? $sambung->penyedia()->percobaan() : true;
        $kirim = KirimanPajak::where('percobaan', $coba)->whereIn('status', KirimanPajak::BERLAKU)->get()->keyBy(fn ($k) => "{$k->jenis}|{$k->kunci}");
        $faktur = Dokumen::with('kontak', 'baris.pajakRef', 'baris.produk')->where('jenis', 'faktur_jual')->whereIn('status', Dokumen::SAH)->where('pajak', '>', 0)->whereBetween('tanggal', [$d, $s])->orderBy('tanggal')->get();

        return view('pajak.kirim', ['bulan' => $bulan, 'sambung' => $sambung, 'coba' => $coba, 'kiriman' => $kirim, 'faktur' => $faktur->map(fn ($f) => [$f, Coretax::masalah($f)]), 'potong' => self::potong($d, $s), 'billing' => self::BILLING,
            'riwayat' => KirimanPajak::with('user', 'dokumen')->latest('id')->limit(100)->get()]);
    }

    /** @return array<string,array> kunci tetap untuk tiap pemotongan */
    private static function potong(string $d, string $s): array
    {
        $h = $urut = [];
        foreach (Pajakan::pemotongan('beli', $d, $s) as $p) {
            $k = $p['url'].'|'.$p['pajak']->id;
            $urut[$k] = ($urut[$k] ?? 0) + 1;
            $h[mb_substr($k.'|'.$urut[$k], 0, 80)] = $p;
        }

        return $h;
    }

    public function kirimkan(Request $r)
    {
        $r->validate(['jenis' => 'required|in:'.implode(',', array_keys(KirimanPajak::JENIS)), 'bulan' => 'required|date_format:Y-m', 'pilih' => 'nullable|array|max:50', 'pilih.*' => 'string|max:80', 'passphrase' => 'required_unless:jenis,billing|nullable|string|max:200', 'kode' => 'required_if:jenis,billing|nullable|regex:/^\\d{6}-\\d{3}$/', 'jumlah' => 'required_if:jenis,billing', 'uraian' => 'nullable|string|max:100'],
            ['passphrase.required_unless' => 'Isi passphrase penanda tangan.', 'kode.regex' => 'Kode pajak ditulis seperti 411211-100.']);
        $b = Carbon::parse($r->bulan.'-01');
        [$d, $s] = [$b->toDateString(), $b->copy()->endOfMonth()->toDateString()];
        $sandi = (string) $r->passphrase;
        set_time_limit(300);
        $hasil = [];
        if ($r->jenis === 'faktur') {
            foreach (Dokumen::with('kontak', 'baris.pajakRef', 'baris.produk')->where('jenis', 'faktur_jual')->whereIn('status', Dokumen::SAH)->where('pajak', '>', 0)->whereBetween('tanggal', [$d, $s])->whereIn('id', array_map('intval', (array) $r->pilih))->orderBy('tanggal')->get() as $f) {
                $hasil[] = Pengirim::kirim('faktur', (string) $f->id, ['dokumen' => $f], $sandi, $f->pajak, $r->bulan, $f);
            }
        } elseif ($r->jenis === 'bupot') {
            foreach (array_intersect_key(self::potong($d, $s), array_flip((array) $r->pilih)) as $k => $p) {
                $hasil[] = Pengirim::kirim('bupot', $k, ['potong' => $p], $sandi, $p['nilai'], $r->bulan);
            }
        } elseif ($r->jenis === 'billing') {
            $n = Uang::urai($r->jumlah);
            if ($n < 100 || $n % 100) {
                throw new GalatAkuntansi('Jumlah kode billing harus rupiah bulat.');
            }
            [$kap, $kjs] = explode('-', $r->kode);
            // Dua setoran yang sama persis memang mungkin, tetapi harus disengaja.
            $lagi = $r->boolean('lagi') ? '|'.now()->format('ymdHi') : '';
            $hasil[] = Pengirim::kirim('billing', "{$r->kode}|{$r->bulan}|{$n}{$lagi}", ['kap' => $kap, 'kjs' => $kjs, 'masa' => $r->bulan, 'jumlah' => $n, 'uraian' => $r->uraian ?: (self::BILLING[$r->kode] ?? 'Pajak').' '.$b->translatedFormat('F Y')], '', $n, $r->bulan);
        } else {
            if ($b->copy()->endOfMonth()->gte(today())) {
                throw new GalatAkuntansi('Masa pajak itu belum selesai.');
            }
            $hasil[] = Pengirim::kirim('spt', $r->bulan, ['masa' => $r->bulan], $sandi, 0, $r->bulan);
        }
        if (! $hasil) {
            throw new GalatAkuntansi('Pilih dulu yang mau dikirim.');
        }
        $n = collect($hasil)->countBy('status');
        $ringkas = $n->map(fn ($x, $k) => $x.' '.lcfirst(KirimanPajak::STATUS[$k]))->join(', ').'.';
        $gagal = collect($hasil)->first(fn ($k) => in_array($k->status, ['ditolak', 'tanya'], true));

        return back()->with($gagal ? 'galat' : 'pesan', $ringkas.($gagal ? ' '.$gagal->galat : ''));
    }

    public function aksiKiriman(Request $r, int $id, string $aksi)
    {
        $k = KirimanPajak::findOrFail($id);
        switch ($aksi) {
            case 'cek':
                Pengirim::cek($k);
                break;
            case 'batal':
                $r->validate(['passphrase' => 'required|string|max:200'], ['passphrase.required' => 'Isi passphrase penanda tangan.']);
                Pengirim::batalkan($k, $r->passphrase);
                break;
            case 'tandai':
                $r->validate(['status' => 'required|in:disetujui,ditolak,batal', 'nomor' => 'nullable|string|max:60']);
                Pengirim::tandai($k, $r->status, $r->nomor);
                break;
            default:
                abort(404);
        }

        return back()->with($k->galat ? 'galat' : 'pesan', KirimanPajak::JENIS[$k->jenis].': '.lcfirst(KirimanPajak::STATUS[$k->status]).'.'.($k->galat ? ' '.$k->galat : ''));
    }

    /** Catat setoran pajak. PPN: keluaran dipertemukan dengan masukan, lalu selisihnya disetor. */
    public function setor(Request $r)
    {
        $r->validate(['jenis' => 'required|in:'.implode(',', array_keys(self::SETOR)), 'tanggal' => 'required|date', 'akun_kas_id' => 'required|integer', 'jumlah' => 'required', 'ntpn' => 'nullable|string|max:40', 'bulan' => 'required|date_format:Y-m']);
        $kas = Akun::kas()->findOrFail($r->akun_kas_id)->id;
        $n = Uang::urai($r->jumlah);
        $ket = 'Setor '.self::SETOR[$r->jenis].' masa '.Carbon::parse($r->bulan.'-01')->translatedFormat('F Y').($r->ntpn ? ', NTPN '.$r->ntpn : '');
        if ($r->jenis === 'ppn') {
            $s = Carbon::parse($r->bulan.'-01')->endOfMonth()->toDateString();
            $k = -MesinJurnal::saldo(Peta::id('ppn_keluaran'), $s);
            $m = MesinJurnal::saldo(Peta::id('ppn_masukan'), $s);
            $pakai = min($k, $m);
            $baris = [['akun_id' => Peta::id('ppn_keluaran'), 'debit' => $pakai + $n], ['akun_id' => Peta::id('ppn_masukan'), 'kredit' => $pakai], ['akun_id' => $kas, 'kredit' => $n]];
        } elseif ($r->jenis === 'utang_pph') {
            $baris = [['akun_id' => Peta::id('beban_pajak'), 'debit' => $n], ['akun_id' => $kas, 'kredit' => $n]];
        } else {
            $baris = [['akun_id' => Peta::id($r->jenis), 'debit' => $n], ['akun_id' => $kas, 'kredit' => $n]];
        }
        MesinJurnal::tulis(['tanggal' => $r->tanggal, 'jenis' => 'pajak', 'keterangan' => $ket], $baris);

        return back()->with('pesan', 'Setoran pajak dicatat.');
    }

    public function hitung(Request $r)
    {
        $h = null;
        if ($r->jenis === 'pph21') {
            $b = Uang::urai($r->bruto);
            $ptkp = array_key_exists($r->ptkp, Tarif::data('ptkp.status')) ? $r->ptkp : 'TK/0';
            $ter = Tarif::ter($ptkp, $b);
            $h = ['Kategori TER' => Tarif::data('ter.kategori')[$ptkp], 'Tarif TER' => Uang::tulisQty($ter).'%', 'PPh 21 sebulan (Januari-November)' => Uang::rp(intdiv(Uang::persen($b, $ter), 100) * 100), 'PTKP setahun' => Uang::rp(Tarif::ptkp($ptkp, today()->toDateString()))];
            $jab = min(Uang::persen($b * 12, 50000), 6000000_00);
            $pkp = max(0, intdiv($b * 12 - $jab - Tarif::ptkp($ptkp, today()->toDateString()), 100000) * 100000);
            $h += ['Penghasilan kena pajak setahun' => Uang::rp($pkp), 'PPh 21 setahun' => Uang::rp($t = Tarif::pasal17($pkp)), 'PPh 21 bulan Desember' => Uang::rp($t - 11 * intdiv(Uang::persen($b, $ter), 100) * 100)];
        } elseif ($r->jenis === 'ppn') {
            $n = Uang::urai($r->harga);
            $dpp = $r->boolean('termasuk') ? Uang::kaliBagi($n, 100, 111) : $n;
            $h = ['Harga tanpa PPN' => Uang::rp($dpp), 'DPP nilai lain (11/12)' => Uang::rp($l = Uang::kaliBagi($dpp, 11, 12)), 'PPN 12% x DPP nilai lain' => Uang::rp($p = $r->boolean('termasuk') ? $n - $dpp : Uang::persen($l, 120000)), 'Harga dengan PPN' => Uang::rp($dpp + $p)];
        } elseif ($r->jenis === 'badan') {
            [$x, $porsi] = Pajakan::pphBadan(intdiv(Uang::urai($r->laba), 100000) * 100000, Uang::urai($r->omzet));
            $h = ['Bagian dengan fasilitas Pasal 31E' => Uang::rp($porsi), 'PPh badan setahun' => Uang::rp($x), 'Angsuran PPh 25 per bulan' => Uang::rp(intdiv($x, 12))];
        }

        return view('pajak.hitung', ['h' => $h]);
    }
}
