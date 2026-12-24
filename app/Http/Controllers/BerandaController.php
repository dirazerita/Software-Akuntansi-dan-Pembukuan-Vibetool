<?php

namespace App\Http\Controllers;

use App\Akuntansi\Konteks;
use App\Akuntansi\Persetujuan;
use App\Laporan\Dagang;
use App\Laporan\Saringan;
use App\Models\Akun;
use App\Models\Aktivitas;
use App\Models\Dokumen;
use App\Models\Giro;
use App\Models\JurnalBaris;
use App\Models\Pemberitahuan;
use App\Models\Produk;
use App\Support\Bahasa;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BerandaController extends Dasar
{
    /** Pendapatan dan beban per bulan, enam bulan terakhir. */
    public static function enamBulan(): array
    {
        $awal = today()->startOfMonth()->subMonths(5);
        $tipe = Akun::pluck('tipe', 'id');
        $hasil = [];
        for ($i = 0; $i < 6; $i++) {
            $b = $awal->copy()->addMonths($i);
            $s = (new Saringan(['dari' => $b->toDateString(), 'sampai' => $b->copy()->endOfMonth()->toDateString()]))->saldo($b, $b->copy()->endOfMonth(), true);
            $p = $k = 0;
            foreach ($s as $id => $n) {
                $kel = Akun::TIPE[$tipe[$id]][1] ?? '';
                if (in_array($tipe[$id], ['pendapatan', 'pendapatan_lain'], true)) {
                    $p -= $n;
                } elseif ($kel === 'laba_rugi') {
                    $k += $n;
                }
            }
            $hasil[] = ['label' => $b->translatedFormat('M'), 'masuk' => $p, 'keluar' => $k];
        }

        return $hasil;
    }

    public function index()
    {
        $b = fn (string $i) => Konteks::boleh($i.'.lihat');
        $hari = today()->toDateString();
        $sisa = DB::raw('total_dasar - terbayar_dasar');
        $terbuka = fn (array $j) => Dokumen::whereIn('jenis', $j)->whereIn('status', Dokumen::TERBUKA);
        $kas = $b('kas') ? Akun::kas()->whereDoesntHave('anak')->where('aktif', true)->orderBy('kode')->get()->map(fn ($a) => [$a, (int) JurnalBaris::where('akun_id', $a->id)->where('posting', true)->where('tanggal', '<=', $hari)->sum(DB::raw('debit - kredit'))]) : null;
        $u = Konteks::perusahaan();
        $adaFaktur = Dokumen::where('jenis', 'faktur_jual')->exists();
        $langkah = $u->contoh || $u->setelan('panduan_selesai') || ! Konteks::boleh('pengaturan.buat') ? [] : [
            ['Lengkapi identitas dan logo perusahaan', '/pengaturan/perusahaan', (bool) $u->alamat], ['Isi saldo awal', '/saldo-awal', \App\Models\Jurnal::where('jenis', 'saldo_awal')->exists()],
            ['Tambah pelanggan dan pemasok', '/data/kontak', \App\Models\Kontak::count() > 1], ['Tambah produk atau jasa', '/produk', Produk::exists()], ['Buat faktur pertama', '/dokumen/baru/faktur_jual', $adaFaktur],
        ];

        return view('beranda', [
            'kas' => $kas, 'grafik' => $b('laporan') ? self::enamBulan() : null, 'langkah' => collect($langkah)->every(fn ($l) => $l[2]) ? [] : $langkah,
            'piutang' => $b('penjualan') ? [(int) $terbuka(['faktur_jual'])->sum($sisa), (int) $terbuka(['faktur_jual'])->where('jatuh_tempo', '<', $hari)->sum($sisa)] : null,
            'utang' => $b('pembelian') ? [(int) $terbuka(['faktur_beli', 'biaya'])->sum($sisa), (int) $terbuka(['faktur_beli', 'biaya'])->where('jatuh_tempo', '<', $hari)->sum($sisa)] : null,
            'tempo' => $b('penjualan') ? $terbuka(['faktur_jual'])->with('kontak')->whereNotNull('jatuh_tempo')->orderBy('jatuh_tempo')->limit(6)->get() : collect(),
            'bayarSegera' => $b('pembelian') ? $terbuka(['faktur_beli', 'biaya'])->with('kontak')->whereNotNull('jatuh_tempo')->where('jatuh_tempo', '<=', today()->addDays(14)->toDateString())->orderBy('jatuh_tempo')->limit(6)->get() : collect(),
            'stok' => $b('persediaan') ? array_slice(Dagang::perluPesan(), 0, 6) : [], 'setuju' => Dokumen::with('kontak')->where('status', 'menunggu')->get()->filter(fn ($d) => Persetujuan::bolehPutuskan($d)),
            'giro' => $b('kas') ? Giro::where('status', 'dipegang')->where('jatuh_tempo', '<=', today()->addDays(7)->toDateString())->count() : 0, 'tindak' => $b('kontak') ? Aktivitas::with('kontak')->where('selesai', false)->whereNotNull('tindak_lanjut')->where('tindak_lanjut', '<=', $hari)->limit(5)->get() : collect(),
        ]);
    }

    /** Kabar yang belum dibaca, untuk pemberitahuan di aplikasi HP. Tidak menandainya sebagai sudah dibaca. */
    public function pemberitahuanBaru(Request $r)
    {
        $q = Pemberitahuan::untukSaya()->whereNull('dibaca_pada');

        return ['terakhir' => (int) (clone $q)->max('id'), 'data' => $q->where('id', '>', (int) $r->sesudah)->latest('id')->limit(5)->get()->map(fn ($p) => ['id' => $p->id, 'judul' => Bahasa::t($p->judul), 'isi' => Bahasa::t((string) $p->isi), 'tautan' => str_starts_with((string) $p->tautan, '/') ? $p->tautan : '/pemberitahuan'])];
    }

    public function pemberitahuan()
    {
        $q = Pemberitahuan::untukSaya();
        $data = (clone $q)->latest('id')->paginate(40);
        $q->whereNull('dibaca_pada')->update(['dibaca_pada' => now()]);

        return view('pemberitahuan', ['data' => $data]);
    }
}
