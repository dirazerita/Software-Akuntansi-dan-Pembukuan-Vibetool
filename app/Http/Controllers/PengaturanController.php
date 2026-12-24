<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\Nomor;
use App\Akuntansi\Peristiwa;
use App\Akuntansi\Peta;
use App\Akuntansi\Tarif;
use App\Akuntansi\Uang;
use App\Models\Akun;
use App\Models\Anggota;
use App\Models\Cabang;
use App\Models\Dokumen;
use App\Models\Integrasi;
use App\Models\JejakAudit;
use App\Models\KunciApi;
use App\Models\Peran;
use App\Models\Perusahaan;
use App\Models\User;
use App\Models\Webhook;
use App\Support\AlamatAman;
use App\Support\Asisten;
use App\Support\Cadangan;
use App\Support\Pemeriksa;
use App\Support\Penerima;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PengaturanController extends Dasar
{
    public function index()
    {
        return view('pengaturan.index');
    }

    public function perusahaan()
    {
        $u = Konteks::perusahaan();

        return view('pengaturan.perusahaan', ['u' => $u, 'grup' => Anggota::where('user_id', auth()->id())->where('perusahaan_id', '!=', $u->id)->whereHas('peran', fn ($q) => $q->withoutGlobalScopes()->where('pemilik', true))->with('perusahaan')->get()->pluck('perusahaan')->filter(fn ($p) => $p->induk_id !== $u->id)->pluck('nama', 'id')]);
    }

    public function simpanPerusahaan(Request $r)
    {
        $u = Konteks::perusahaan();
        $d = $r->validate([
            'nama' => 'required|string|max:190', 'bentuk_usaha' => ['required', Rule::in(array_keys(Perusahaan::BENTUK))], 'standar' => ['required', Rule::in(array_keys(Perusahaan::STANDAR))], 'tanggal_terdaftar' => 'nullable|date', 'npwp' => 'nullable|digits_between:15,16', 'nitku' => 'nullable|digits:22',
            'alamat' => 'nullable|string|max:1000', 'kota' => 'nullable|string|max:120', 'telepon' => 'nullable|string|max:40', 'email' => 'nullable|email|max:190', 'situs' => 'nullable|string|max:190', 'bulan_awal' => 'required|integer|between:1,12', 'metode_hpp' => 'required|in:rata,fifo', 'induk_id' => 'nullable|integer',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:2048', 'qris' => 'nullable|image|mimes:png,jpg,jpeg|max:2048', 'warna' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/', 'syarat' => 'nullable|string|max:2000', 'catatan_kaki' => 'nullable|string|max:500', 'gaya' => 'nullable|in:ledger,ringkas,klasik',
            'pesan_kirim' => 'nullable|string|max:1500', 'pesan_pengingat' => 'nullable|string|max:1500', 'pembulatan_ke' => 'nullable|integer|in:0,100,500,1000', 'pengingat_hari' => 'nullable|string|max:60', 'hari_kerja' => 'nullable|integer|between:1,31', 'komisi_dasar' => 'nullable|in:penjualan,laba', 'calk' => 'nullable|string|max:10000',
        ]);
        if (($d['induk_id'] ?? null) && (Perusahaan::find($d['induk_id'])?->induk_id === $u->id || ! Anggota::where('user_id', auth()->id())->where('perusahaan_id', $d['induk_id'])->exists())) {
            throw new GalatAkuntansi('Perusahaan induk tidak bisa dipakai.');
        }
        $ganti = $d['metode_hpp'] !== $u->metode_hpp;
        $isi = collect($d)->only(['nama', 'bentuk_usaha', 'standar', 'tanggal_terdaftar', 'npwp', 'nitku', 'alamat', 'kota', 'telepon', 'email', 'situs', 'bulan_awal', 'metode_hpp', 'induk_id'])->all() + ['pkp' => $r->boolean('pkp')];
        if ($r->hasFile('logo')) {
            $isi['logo'] = $r->file('logo')->store('logo');
        } elseif ($r->boolean('hapus_logo')) {
            $isi['logo'] = null;
        }
        $setel = [
            'faktur.warna' => $r->warna ?: '#0c6b52', 'faktur.gaya' => $r->gaya ?: 'ledger', 'faktur.syarat' => $r->syarat, 'faktur.catatan_kaki' => $r->catatan_kaki, 'pesan.kirim' => $r->pesan_kirim, 'pesan.pengingat' => $r->pesan_pengingat, 'pembulatan_ke' => (int) $r->pembulatan_ke,
            'harga_termasuk_pajak' => $r->boolean('harga_termasuk_pajak'), 'stok_minus' => $r->boolean('stok_minus'), 'blokir_menunggak' => $r->boolean('blokir_menunggak'), 'boleh_kirim_lebih' => $r->boolean('boleh_kirim_lebih'), 'komisi_dasar' => $r->komisi_dasar ?: 'penjualan', 'gaji.hari_kerja' => (int) ($r->hari_kerja ?: 22), 'gaji.potong_alpa' => $r->boolean('potong_alpa'), 'calk' => $r->calk, 'mode_sederhana' => $r->boolean('mode_sederhana'), 'pajak.tarif_umum' => $r->boolean('tarif_umum'), 'pengingat.aktif' => $r->boolean('pengingat_aktif'),
            'pengingat.hari' => collect(explode(',', (string) $r->pengingat_hari))->map(fn ($x) => trim($x))->filter(fn ($x) => preg_match('/^-?\d{1,3}$/', $x))->map(fn ($x) => (int) $x)->values()->all(),
        ];
        if ($r->hasFile('qris')) {
            $setel['faktur.qris'] = $r->file('qris')->store('logo');
        } elseif ($r->boolean('hapus_qris')) {
            $setel['faktur.qris'] = null;
        }
        $u->update($isi);
        $u->simpanSetelan($setel);
        if ($ganti && \App\Models\StokMutasi::exists()) {
            return redirect('/stok/hitung-ulang')->with('pesan', 'Disimpan. Metode harga pokok berubah, jadi hitung ulang stok supaya jurnalnya ikut.');
        }

        return back()->with('pesan', 'Pengaturan perusahaan disimpan.');
    }

    public function gambar(string $jenis)
    {
        $u = Konteks::perusahaan();
        $f = $jenis === 'qris' ? $u->setelan('faktur.qris') : $u->logo;
        abort_unless($f && Storage::exists($f), 404);

        return Storage::response($f, null, ['Cache-Control' => 'private, max-age=600']);
    }

    // Pengguna dan peran

    public function pengguna()
    {
        return view('pengaturan.pengguna', ['anggota' => Anggota::with('user', 'peran')->where('perusahaan_id', Konteks::id())->get(), 'peran' => Peran::orderBy('id')->get(), 'cabang' => Cabang::pluck('nama', 'id')]);
    }

    private function cekPeran(int $id): Peran
    {
        $p = Peran::findOrFail($id);
        if ($p->pemilik && ! Konteks::anggota()->peran->pemilik) {
            throw new GalatAkuntansi('Hanya pemilik yang bisa memberi peran Pemilik.');
        }

        return $p;
    }

    public function tambahPengguna(Request $r)
    {
        $r->merge(['email' => Str::lower(trim((string) $r->email))]);
        $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190', 'peran_id' => 'required|integer', 'cabang_id' => 'nullable|integer', 'berlaku_sampai' => 'nullable|date']);
        $this->cekPeran($r->integer('peran_id'));
        $r->cabang_id && Cabang::findOrFail($r->cabang_id);
        $u = User::where('email', $r->email)->first();
        $sandi = null;
        if (! $u) {
            $sandi = Str::password(12, symbols: false);
            $u = User::create(['name' => $r->name, 'email' => $r->email, 'password' => $sandi]);
        }
        if (Anggota::where('perusahaan_id', Konteks::id())->where('user_id', $u->id)->exists()) {
            throw new GalatAkuntansi('Orang ini sudah menjadi pengguna perusahaan ini.');
        }
        Anggota::create(['perusahaan_id' => Konteks::id(), 'user_id' => $u->id, 'peran_id' => $r->peran_id, 'cabang_id' => $r->cabang_id ?: null, 'berlaku_sampai' => $r->berlaku_sampai ?: null]);

        return back()->with('pesan', 'Pengguna ditambahkan.')->with('sandi_baru', $sandi ? [$u->email, $sandi] : null);
    }

    public function ubahPengguna(Request $r, int $id)
    {
        $a = Anggota::with('peran')->where('perusahaan_id', Konteks::id())->findOrFail($id);
        if ($a->peran->pemilik && ! Konteks::anggota()->peran->pemilik) {
            throw new GalatAkuntansi('Hanya pemilik yang bisa mengubah pemilik lain.');
        }
        $pemilikLain = Anggota::where('perusahaan_id', Konteks::id())->whereKeyNot($id)->whereNull('berlaku_sampai')->whereHas('peran', fn ($q) => $q->withoutGlobalScopes()->where('pemilik', true))->exists();
        if ($r->boolean('hapus')) {
            if ($a->peran->pemilik && ! $pemilikLain) {
                throw new GalatAkuntansi('Harus ada paling sedikit satu pemilik.');
            }
            $a->delete();

            return back()->with('pesan', 'Akses orang ini dicabut.');
        }
        $r->validate(['peran_id' => 'required|integer', 'cabang_id' => 'nullable|integer', 'berlaku_sampai' => 'nullable|date']);
        $p = $this->cekPeran($r->integer('peran_id'));
        $r->cabang_id && Cabang::findOrFail($r->cabang_id);
        if ($a->peran->pemilik && (! $p->pemilik || $r->berlaku_sampai) && ! $pemilikLain) {
            throw new GalatAkuntansi('Harus ada paling sedikit satu pemilik.');
        }
        $a->update(['peran_id' => $p->id, 'cabang_id' => $r->cabang_id ?: null, 'berlaku_sampai' => $r->berlaku_sampai ?: null]);

        return back()->with('pesan', 'Pengguna disimpan.');
    }

    public function peran(?int $id = null)
    {
        return view('pengaturan.peran', ['p' => $id ? Peran::findOrFail($id) : new Peran(['izin' => []])]);
    }

    public function simpanPeran(Request $r, ?int $id = null)
    {
        $r->validate(['nama' => 'required|string|max:80', 'izin' => 'nullable|array']);
        $p = $id ? Peran::findOrFail($id) : new Peran;
        if ($p->pemilik) {
            throw new GalatAkuntansi('Izin pemilik tidak bisa dikurangi.');
        }
        $a = Konteks::anggota();
        if ($id && $a->peran_id === $id) {
            throw new GalatAkuntansi('Anda tidak bisa mengubah izin peran Anda sendiri.');
        }
        $izin = array_values(array_intersect(Peran::semuaIzin(array_keys(Peran::MODUL)), (array) $r->izin));
        if (array_filter($izin, fn ($x) => ! $a->boleh($x))) {
            throw new GalatAkuntansi('Anda tidak bisa memberi izin yang tidak Anda miliki.');
        }
        $p->fill(['nama' => $r->nama, 'izin' => $izin])->save();

        return $this->selesai('/pengaturan/pengguna', 'Peran disimpan.');
    }

    // Akun bawaan, penomoran, dan tarif

    public const AKUN_BAWAAN = [
        'kas' => 'Kas', 'bank' => 'Bank', 'piutang' => 'Piutang usaha', 'utang' => 'Utang usaha', 'persediaan' => 'Persediaan', 'pendapatan' => 'Penjualan barang', 'pendapatan_jasa' => 'Penjualan jasa', 'pendapatan_ongkir' => 'Ongkos kirim yang ditagih', 'retur_jual' => 'Retur penjualan', 'diskon_jual' => 'Diskon pembayaran penjualan', 'hpp' => 'Beban pokok penjualan',
        'uang_muka_jual' => 'Uang muka dari pelanggan', 'uang_muka_beli' => 'Uang muka ke pemasok', 'ppn_keluaran' => 'PPN keluaran', 'ppn_masukan' => 'PPN masukan', 'biaya_bank' => 'Biaya admin bank', 'selisih_kurs' => 'Selisih kurs', 'beban_gaji' => 'Beban gaji', 'utang_gaji' => 'Utang gaji', 'beban_penyusutan' => 'Beban penyusutan', 'laba_ditahan' => 'Laba ditahan', 'modal' => 'Modal',
    ];

    public function akunBawaan()
    {
        return view('pengaturan.akun-bawaan', ['pakai' => Akun::whereNotNull('peran_sistem')->pluck('id', 'peran_sistem'), 'akun' => self::akun()]);
    }

    public function simpanAkunBawaan(Request $r)
    {
        \DB::transaction(function () use ($r) {
            foreach (array_keys(self::AKUN_BAWAAN) as $k) {
                $lama = Akun::where('peran_sistem', $k)->first();
                $baru = $r->input($k) ? Akun::whereDoesntHave('anak')->findOrFail($r->input($k)) : null;
                if (! $lama || ! $baru || $lama->id === $baru->id) {
                    continue;
                }
                if ($baru->peran_sistem) {
                    throw new GalatAkuntansi("{$baru->namaLengkap()} sudah dipakai untuk hal lain. Pilih akun lain.");
                }
                if ($baru->kelompok() !== $lama->kelompok()) {
                    throw new GalatAkuntansi("{$baru->namaLengkap()} beda kelompok dengan {$lama->namaLengkap()}.");
                }
                if (in_array($k, ['piutang', 'utang', 'persediaan'], true) && \App\Akuntansi\MesinJurnal::saldo($lama->id) !== 0) {
                    throw new GalatAkuntansi("{$lama->namaLengkap()} masih bersaldo, jadi belum bisa diganti.");
                }
                $lama->update(['peran_sistem' => null]);
                $baru->update(['peran_sistem' => $k]);
            }
        });
        Peta::lupakan();

        return back()->with('pesan', 'Akun bawaan disimpan.');
    }

    public function nomor()
    {
        $j = collect(Dokumen::JENIS)->map(fn ($x) => $x['label'])->all() + ['jurnal' => 'Jurnal umum', 'terima' => 'Penerimaan pembayaran', 'bayar' => 'Pembayaran keluar', 'transfer' => 'Transfer kas', 'gaji' => 'Penggajian', 'kontak' => 'Kode kontak', 'produk' => 'Kode produk', 'aset' => 'Kode aset'];

        return view('pengaturan.nomor', ['jenis' => $j]);
    }

    public function simpanNomor(Request $r)
    {
        $isi = [];
        foreach ((array) $r->pola as $k => $v) {
            $v = trim((string) $v);
            if ($v !== '' && (! preg_match('/\{URUT(:\d)?\}/', $v) || mb_strlen($v) > 60)) {
                throw new GalatAkuntansi("Pola \"{$v}\" harus memuat {URUT}.");
            }
            if (preg_match('/^[a-z_]+$/', $k)) {
                $isi["nomor.{$k}"] = $v ?: null;
            }
        }
        Konteks::perusahaan()->simpanSetelan($isi);

        return back()->with('pesan', 'Penomoran disimpan.');
    }

    public const TARIF = ['ptkp_diri' => 'PTKP diri sendiri setahun', 'ptkp_tambahan' => 'PTKP tambahan kawin dan tiap tanggungan setahun', 'batas_jp' => 'Batas upah Jaminan Pensiun sebulan', 'batas_kesehatan' => 'Batas upah BPJS Kesehatan sebulan'];

    public function tarif()
    {
        return view('pengaturan.tarif', ['ganti' => Konteks::perusahaan()->setelan('tarif', []), 'bawaan' => ['ptkp_diri' => Tarif::data('ptkp.diri'), 'ptkp_tambahan' => Tarif::data('ptkp.kawin'), 'batas_jp' => intdiv(Tarif::batasUpahJp(today()->toDateString()), 100), 'batas_kesehatan' => Tarif::data('bpjs.kesehatan.batas_atas')], 'data' => Tarif::data('meta')]);
    }

    /** Angka baru berlaku mulai tanggal tertentu, jadi gaji bulan lama tidak ikut berubah. */
    public function simpanTarif(Request $r)
    {
        $u = Konteks::perusahaan();
        $s = $u->setelan ?? [];
        if ($r->hapus !== null) {
            [$k, $i] = explode(':', $r->hapus.':');
            unset($s['tarif'][$k][(int) $i]);
            $s['tarif'][$k] = array_values($s['tarif'][$k] ?? []);
        } else {
            $r->validate(['kunci' => ['required', Rule::in(array_keys(self::TARIF))], 'mulai' => 'required|date', 'nilai' => 'required']);
            $n = intdiv(Uang::urai($r->nilai), 100);
            if ($n <= 0) {
                throw new GalatAkuntansi('Nilainya harus lebih dari nol.');
            }
            $s['tarif'][$r->kunci] = collect($s['tarif'][$r->kunci] ?? [])->reject(fn ($x) => $x['mulai'] === $r->date('mulai')->toDateString())->push(['mulai' => $r->date('mulai')->toDateString(), 'nilai' => $n])->sortBy('mulai')->values()->all();
        }
        $u->update(['setelan' => $s]);

        return back()->with('pesan', 'Tarif disimpan.');
    }

    // Integrasi, API, dan webhook

    public const INTEGRASI = [
        'midtrans' => ['Midtrans', 'Tombol bayar daring di faktur: QRIS, virtual account, kartu, dan dompet digital.', [['server_key', 'Server key', 'rahasia'], ['akun_kas_id', 'Uang masuk dicatat ke', 'akun'], ['produksi', 'Mode produksi (tanpa centang: percobaan)', 'centang']], 'Isi Notification URL di dasbor Midtrans dengan alamat ini'],
        'xendit' => ['Xendit', 'Tombol bayar daring di faktur lewat Xendit Invoice.', [['secret_key', 'Secret key', 'rahasia'], ['token_webhook', 'Webhook verification token', 'rahasia'], ['akun_kas_id', 'Uang masuk dicatat ke', 'akun']], 'Isi webhook "Invoices paid" di dasbor Xendit dengan alamat ini'],
        'whatsapp' => ['WhatsApp otomatis', 'Mengirim faktur dan pengingat tanpa membuka WhatsApp.', [['penyedia', 'Penyedia', ['fonnte' => 'Fonnte', 'cloud' => 'WhatsApp Cloud API (Meta)']], ['token', 'Token', 'rahasia'], ['id_nomor', 'Phone number ID (hanya Cloud API)', 'teks']], null],
        'asisten' => ['Asisten AI', 'Membaca foto struk menjadi draf biaya dan menjawab pertanyaan dari laporan Anda. Memakai kunci API Anthropic milik Anda, biayanya ditagih ke akun Anda.', [['kunci', 'Kunci API', 'rahasia'], ['model', 'Model', 'model']], null],
    ];

    public function integrasi()
    {
        return view('pengaturan.integrasi', ['ada' => Integrasi::get()->keyBy('jenis'), 'kas' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'surel' => Penerima::surelSiap(), 'webhook' => Webhook::latest('id')->get(), 'kunci' => KunciApi::with('user')->latest('id')->get()]);
    }

    public function simpanIntegrasi(Request $r, string $jenis)
    {
        $d = self::INTEGRASI[$jenis] ?? abort(404);
        $i = Integrasi::firstOrNew(['jenis' => $jenis]);
        $lama = $i->isi ?? [];
        $isi = [];
        foreach ($d[2] as [$k, $label, $t]) {
            $v = trim((string) $r->input($k));
            // Rahasia yang dikosongkan berarti tetap memakai yang tersimpan.
            $isi[$k] = $t === 'rahasia' && $v === '' ? ($lama[$k] ?? '') : ($t === 'centang' ? $r->boolean($k) : mb_substr($v, 0, 500));
            if ($t === 'akun' && $isi[$k]) {
                Akun::kas()->findOrFail($isi[$k]);
            }
        }
        $aktif = $r->boolean('aktif');
        if ($aktif) {
            foreach ($d[2] as [$k, $label, $t]) {
                if ($t === 'rahasia' && ! $isi[$k]) {
                    throw new GalatAkuntansi("Isi {$label} dulu sebelum mengaktifkan.");
                }
            }
            if ($jenis === 'asisten' && ! $isi['model']) {
                $isi['model'] = array_key_first(Asisten::daftarModel($isi['kunci'])) ?? throw new GalatAkuntansi('Akun itu tidak punya model yang bisa dipakai.');
            }
            if (in_array($jenis, ['midtrans', 'xendit'], true)) {
                Integrasi::where('jenis', $jenis === 'midtrans' ? 'xendit' : 'midtrans')->update(['aktif' => false]);
            }
        }
        $i->fill(['isi' => $isi, 'aktif' => $aktif])->save();

        return back()->with('pesan', $aktif ? "{$d[0]} aktif." : "{$d[0]} disimpan dan tidak aktif.");
    }

    public function daftarModel()
    {
        $i = Integrasi::where('jenis', 'asisten')->first();
        if (! ($i?->isi['kunci'] ?? null)) {
            throw new GalatAkuntansi('Simpan kunci API dulu.');
        }

        return ['model' => Asisten::daftarModel($i->isi['kunci'])];
    }

    public function kunciApi(Request $r)
    {
        if ($r->hapus) {
            KunciApi::findOrFail($r->hapus)->delete();

            return back()->with('pesan', 'Kunci dicabut.');
        }
        $r->validate(['nama' => 'required|string|max:80', 'berlaku_sampai' => 'nullable|date|after:today']);
        $k = 'ak_'.Str::random(44);
        KunciApi::create(['user_id' => auth()->id(), 'nama' => $r->nama, 'awalan' => substr($k, 0, 9), 'sidik' => hash('sha256', $k), 'hanya_baca' => ! $r->boolean('tulis'), 'berlaku_sampai' => $r->berlaku_sampai ?: null]);

        return back()->with('kunci_baru', $k);
    }

    public function webhook(Request $r)
    {
        if ($r->hapus) {
            Webhook::findOrFail($r->hapus)->delete();

            return back()->with('pesan', 'Webhook dihapus.');
        }
        $r->validate(['url' => 'required|url|max:500', 'peristiwa' => 'nullable|array']);
        AlamatAman::cek($r->url);
        $s = 'wh_'.Str::random(40);
        Webhook::create(['url' => $r->url, 'rahasia' => $s, 'peristiwa' => array_values(array_intersect(array_keys(Peristiwa::DAFTAR), (array) $r->peristiwa))]);

        return back()->with('rahasia_webhook', $s);
    }

    // Jejak audit, pemeriksaan, cadangan

    public function jejak(Request $r)
    {
        $q = JejakAudit::query();
        $r->objek && $q->where('objek', $r->objek);
        $r->user && $q->where('user_id', $r->user);
        $r->aksi && $q->where('aksi', $r->aksi);
        $r->dari && $q->where('created_at', '>=', $r->date('dari')->startOfDay());
        $r->sampai && $q->where('created_at', '<=', $r->date('sampai')->endOfDay());
        if ($c = trim((string) $r->q)) {
            $q->where('label', 'like', "%{$c}%");
        }

        return view('pengaturan.jejak', ['data' => $q->latest('id')->paginate(50)->withQueryString(), 'objek' => JejakAudit::distinct()->orderBy('objek')->pluck('objek'), 'orang' => Anggota::with('user')->where('perusahaan_id', Konteks::id())->get()->pluck('user.name', 'user_id')]);
    }

    public function periksa()
    {
        return view('pengaturan.periksa', ['hasil' => Pemeriksa::jalankan()]);
    }

    public function cadangan()
    {
        return view('pengaturan.cadangan');
    }

    public function unduhCadangan()
    {
        set_time_limit(300);
        $f = tempnam(sys_get_temp_dir(), 'cdg');
        Cadangan::buat($f);

        return response()->download($f, 'cadangan-'.Str::slug(Konteks::perusahaan()->nama).'-'.now()->format('Ymd-Hi').'.zip')->deleteFileAfterSend();
    }

    public function pulihkan(Request $r)
    {
        $r->validate(['berkas' => 'required|file|mimes:zip|max:204800']);
        set_time_limit(600);
        $p = Cadangan::pulihkan($r->file('berkas')->getRealPath(), $r->user());

        return redirect('/')->with('pesan', "Cadangan dipulihkan sebagai {$p->nama}.");
    }

    public function tentang()
    {
        return view('pengaturan.tentang');
    }
}
