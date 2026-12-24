<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function buat(string $nama, callable $isi, bool $waktu = true): void
    {
        Schema::create($nama, function (Blueprint $t) use ($isi, $waktu) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $isi($t);
            if ($waktu) {
                $t->timestamps();
            }
        });
    }

    public function up(): void
    {
        $this->buat('aset', function (Blueprint $t) {
            $t->string('kode', 40);
            $t->string('nama');
            $t->string('kategori')->nullable();
            $t->date('tanggal_beli');
            $t->date('mulai_susut')->nullable();
            $t->bigInteger('harga');
            $t->bigInteger('residu')->default(0);
            $t->bigInteger('akumulasi_awal')->default(0);
            $t->bigInteger('akumulasi')->default(0);
            $t->string('metode', 20)->default('garis_lurus');
            $t->unsignedSmallInteger('umur_bulan')->default(48);
            $t->bigInteger('unit_total')->default(0);
            $t->string('kelompok_fiskal', 25)->nullable();
            $t->string('metode_fiskal', 20)->default('garis_lurus');
            $t->foreignId('akun_aset_id')->constrained('akun');
            $t->foreignId('akun_akumulasi_id')->nullable()->constrained('akun');
            $t->foreignId('akun_beban_id')->nullable()->constrained('akun');
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->string('lokasi')->nullable();
            $t->string('penanggung_jawab')->nullable();
            $t->string('nomor_seri')->nullable();
            $t->date('garansi_sampai')->nullable();
            $t->date('asuransi_sampai')->nullable();
            $t->string('status', 15)->default('aktif');
            $t->date('dilepas_pada')->nullable();
            $t->bigInteger('harga_lepas')->default(0);
            $t->text('catatan')->nullable();
            $t->unique(['perusahaan_id', 'kode']);
        });

        $this->buat('aset_riwayat', function (Blueprint $t) {
            $t->foreignId('aset_id')->constrained('aset')->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('jenis', 20);
            $t->string('periode', 7)->nullable();
            $t->bigInteger('jumlah')->default(0);
            $t->bigInteger('unit')->default(0);
            $t->string('keterangan')->nullable();
            $t->index(['aset_id', 'periode']);
        });

        $this->buat('pinjaman', function (Blueprint $t) {
            $t->string('nama');
            $t->string('arah', 10)->default('utang');
            $t->foreignId('kontak_id')->nullable()->constrained('kontak')->nullOnDelete();
            $t->date('tanggal');
            $t->bigInteger('pokok');
            $t->bigInteger('bunga_tahun');
            $t->unsignedSmallInteger('tenor');
            $t->string('metode', 15)->default('anuitas');
            $t->foreignId('akun_pokok_id')->constrained('akun');
            $t->foreignId('akun_bunga_id')->constrained('akun');
            $t->foreignId('akun_kas_id')->constrained('akun');
            $t->string('status', 15)->default('berjalan');
        });

        Schema::create('pinjaman_angsuran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pinjaman_id')->constrained('pinjaman')->cascadeOnDelete();
            $t->unsignedSmallInteger('ke');
            $t->date('jatuh_tempo');
            $t->bigInteger('pokok');
            $t->bigInteger('bunga');
            $t->date('dibayar_pada')->nullable();
        });

        $this->buat('amortisasi', function (Blueprint $t) {
            $t->string('nama');
            $t->string('jenis', 15)->default('beban');
            $t->foreignId('akun_asal_id')->constrained('akun');
            $t->foreignId('akun_tujuan_id')->constrained('akun');
            $t->bigInteger('jumlah');
            $t->bigInteger('diakui')->default(0);
            $t->date('mulai');
            $t->unsignedSmallInteger('bulan');
            $t->unsignedSmallInteger('sudah')->default(0);
            $t->string('status', 15)->default('berjalan');
        });

        $this->buat('berulang', function (Blueprint $t) {
            $t->string('nama');
            $t->string('jenis', 25);
            $t->json('isi');
            $t->string('frekuensi', 15)->default('bulanan');
            $t->unsignedSmallInteger('setiap')->default(1);
            $t->date('berikutnya');
            $t->date('sampai')->nullable();
            $t->boolean('langsung_posting')->default(false);
            $t->boolean('aktif')->default(true);
            $t->unsignedInteger('jumlah_dibuat')->default(0);
        });

        $this->buat('anggaran', function (Blueprint $t) {
            $t->string('nama');
            $t->unsignedSmallInteger('tahun');
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->foreignId('proyek_id')->nullable()->constrained('proyek')->nullOnDelete();
            $t->boolean('aktif')->default(true);
        });

        Schema::create('anggaran_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anggaran_id')->constrained('anggaran')->cascadeOnDelete();
            $t->foreignId('akun_id')->constrained('akun');
            $t->unsignedTinyInteger('bulan');
            $t->bigInteger('jumlah')->default(0);
            $t->unique(['anggaran_id', 'akun_id', 'bulan']);
        });

        $this->buat('catatan_waktu', function (Blueprint $t) {
            $t->foreignId('proyek_id')->constrained('proyek');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('pekerja')->nullable();
            $t->date('tanggal');
            $t->unsignedInteger('menit');
            $t->bigInteger('tarif')->default(0);
            $t->string('uraian', 500)->nullable();
            $t->boolean('dapat_ditagih')->default(true);
            $t->foreignId('dokumen_id')->nullable()->constrained('dokumen')->nullOnDelete();
        });

        $this->buat('karyawan', function (Blueprint $t) {
            $t->foreignId('kontak_id')->nullable()->constrained('kontak')->nullOnDelete();
            $t->string('nip', 40)->nullable();
            $t->string('nama');
            $t->string('nik', 20)->nullable();
            $t->string('npwp', 20)->nullable();
            $t->string('jabatan')->nullable();
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->string('status_kerja', 20)->default('tetap');
            $t->string('ptkp', 5)->default('TK/0');
            $t->string('metode_pajak', 10)->default('gross');
            $t->date('masuk');
            $t->date('keluar')->nullable();
            $t->bigInteger('gaji_pokok')->default(0);
            $t->bigInteger('upah_bpjs')->default(0);
            $t->boolean('bpjs_kesehatan')->default(true);
            $t->boolean('bpjs_ketenagakerjaan')->default(true);
            $t->boolean('jaminan_pensiun')->default(true);
            $t->string('risiko_jkk', 15)->default('sangat_rendah');
            $t->string('bank')->nullable();
            $t->string('rekening', 40)->nullable();
            $t->string('email')->nullable();
            $t->string('telepon', 40)->nullable();
            $t->boolean('aktif')->default(true);
        });

        $this->buat('komponen_gaji', function (Blueprint $t) {
            $t->string('nama');
            $t->string('jenis', 15)->default('tunjangan');
            $t->string('dasar', 15)->default('tetap');
            $t->boolean('kena_pajak')->default(true);
            $t->bigInteger('jumlah')->default(0);
            $t->foreignId('akun_id')->nullable()->constrained('akun');
            $t->boolean('semua_karyawan')->default(false);
            $t->boolean('aktif')->default(true);
        });

        Schema::create('karyawan_komponen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->foreignId('komponen_gaji_id')->constrained('komponen_gaji')->cascadeOnDelete();
            $t->bigInteger('jumlah');
            $t->unique(['karyawan_id', 'komponen_gaji_id']);
        });

        $this->buat('absensi', function (Blueprint $t) {
            $t->foreignId('karyawan_id')->constrained('karyawan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('status', 10)->default('hadir');
            $t->string('masuk', 5)->nullable();
            $t->string('pulang', 5)->nullable();
            $t->unsignedInteger('lembur_menit')->default(0);
            $t->string('catatan')->nullable();
            $t->unique(['karyawan_id', 'tanggal']);
        });

        $this->buat('kasbon', function (Blueprint $t) {
            $t->foreignId('karyawan_id')->constrained('karyawan');
            $t->date('tanggal');
            $t->bigInteger('jumlah');
            $t->bigInteger('cicilan');
            $t->bigInteger('terbayar')->default(0);
            $t->foreignId('akun_kas_id')->constrained('akun');
            $t->string('keterangan')->nullable();
            $t->string('status', 15)->default('berjalan');
        });

        $this->buat('penggajian', function (Blueprint $t) {
            $t->string('nomor', 60);
            $t->unsignedSmallInteger('tahun');
            $t->unsignedTinyInteger('bulan');
            $t->string('jenis', 10)->default('gaji');
            $t->date('tanggal');
            $t->string('status', 15)->default('draf');
            $t->bigInteger('total_bruto')->default(0);
            $t->bigInteger('total_bersih')->default(0);
            $t->bigInteger('total_pajak')->default(0);
            $t->date('dibayar_pada')->nullable();
            $t->unique(['perusahaan_id', 'nomor']);
        });

        Schema::create('slip_gaji', function (Blueprint $t) {
            $t->id();
            $t->foreignId('penggajian_id')->constrained('penggajian')->cascadeOnDelete();
            $t->foreignId('karyawan_id')->constrained('karyawan');
            $t->json('rincian');
            $t->bigInteger('bruto_pajak')->default(0);
            $t->bigInteger('pendapatan')->default(0);
            $t->bigInteger('potongan')->default(0);
            $t->bigInteger('pph21')->default(0);
            $t->bigInteger('bpjs_perusahaan')->default(0);
            $t->bigInteger('bpjs_karyawan')->default(0);
            $t->bigInteger('iuran_pensiun')->default(0);
            $t->bigInteger('kasbon')->default(0);
            $t->bigInteger('bersih')->default(0);
            $t->unique(['penggajian_id', 'karyawan_id']);
        });

        $this->buat('aturan_persetujuan', function (Blueprint $t) {
            $t->string('jenis', 25);
            $t->bigInteger('minimal')->default(0);
            $t->unsignedTinyInteger('tingkat')->default(1);
            $t->foreignId('peran_id')->constrained('peran')->cascadeOnDelete();
            $t->boolean('aktif')->default(true);
        });

        $this->buat('persetujuan', function (Blueprint $t) {
            $t->string('sumber_type', 60);
            $t->unsignedBigInteger('sumber_id');
            $t->unsignedTinyInteger('tingkat');
            $t->foreignId('peran_id')->constrained('peran')->cascadeOnDelete();
            $t->string('status', 15)->default('menunggu');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('catatan')->nullable();
            $t->index(['sumber_type', 'sumber_id']);
        });

        $this->buat('jejak_audit', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('nama_user')->nullable();
            $t->string('aksi', 20);
            $t->string('objek', 60);
            $t->unsignedBigInteger('objek_id')->nullable();
            $t->string('label')->nullable();
            $t->json('sebelum')->nullable();
            $t->json('sesudah')->nullable();
            $t->string('alasan')->nullable();
            $t->string('ip', 45)->nullable();
            $t->index(['perusahaan_id', 'objek', 'objek_id']);
        });

        $this->buat('lampiran', function (Blueprint $t) {
            $t->string('sumber_type', 60)->nullable();
            $t->unsignedBigInteger('sumber_id')->nullable();
            $t->string('nama');
            $t->string('berkas');
            $t->string('mime', 100)->nullable();
            $t->unsignedBigInteger('ukuran')->default(0);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->index(['sumber_type', 'sumber_id']);
        });

        $this->buat('pemberitahuan', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('jenis', 30);
            $t->string('judul');
            $t->string('isi', 500)->nullable();
            $t->string('tautan')->nullable();
            $t->string('kunci', 100)->nullable();
            $t->string('izin', 40)->nullable();
            $t->timestamp('dibaca_pada')->nullable();
            $t->index(['perusahaan_id', 'kunci']);
        });

        $this->buat('peluang', function (Blueprint $t) {
            $t->string('nama');
            $t->foreignId('kontak_id')->nullable()->constrained('kontak')->nullOnDelete();
            $t->string('tahap', 20)->default('baru');
            $t->bigInteger('nilai')->default(0);
            $t->date('perkiraan_tutup')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->text('catatan')->nullable();
        });

        $this->buat('aktivitas', function (Blueprint $t) {
            $t->foreignId('kontak_id')->nullable()->constrained('kontak')->cascadeOnDelete();
            $t->foreignId('peluang_id')->nullable()->constrained('peluang')->cascadeOnDelete();
            $t->string('jenis', 20)->default('catatan');
            $t->text('isi');
            $t->date('tindak_lanjut')->nullable();
            $t->boolean('selesai')->default(false);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        $this->buat('kolom_kustom', function (Blueprint $t) {
            $t->string('entitas', 20);
            $t->string('nama');
            $t->string('kunci', 40);
            $t->string('tipe', 15)->default('teks');
            $t->json('pilihan')->nullable();
            $t->boolean('aktif')->default(true);
        });

        $this->buat('kunci_api', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('nama');
            $t->string('awalan', 12);
            $t->string('sidik', 64)->unique();
            $t->boolean('hanya_baca')->default(true);
            $t->timestamp('dipakai_pada')->nullable();
            $t->date('berlaku_sampai')->nullable();
        });

        $this->buat('webhook', function (Blueprint $t) {
            $t->string('url', 500);
            $t->text('rahasia');
            $t->json('peristiwa')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamp('terakhir_pada')->nullable();
            $t->string('terakhir_status', 100)->nullable();
        });

        $this->buat('integrasi', function (Blueprint $t) {
            $t->string('jenis', 30);
            $t->text('isi')->nullable();
            $t->boolean('aktif')->default(false);
            $t->unique(['perusahaan_id', 'jenis']);
        });

        $this->buat('tautan_bayar', function (Blueprint $t) {
            $t->foreignId('dokumen_id')->constrained('dokumen')->cascadeOnDelete();
            $t->string('penyedia', 20);
            $t->string('kode', 80)->unique();
            $t->string('url', 500)->nullable();
            $t->bigInteger('jumlah');
            $t->string('status', 20)->default('menunggu');
            $t->foreignId('pembayaran_id')->nullable()->constrained('pembayaran')->nullOnDelete();
        });

        $this->buat('laporan_tersimpan', function (Blueprint $t) {
            $t->string('nama');
            $t->string('laporan', 40);
            $t->json('saringan')->nullable();
            $t->string('jadwal', 15)->nullable();
            $t->string('penerima', 500)->nullable();
            $t->date('berikutnya')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        $this->buat('target_penjualan', function (Blueprint $t) {
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->unsignedSmallInteger('tahun');
            $t->unsignedTinyInteger('bulan');
            $t->bigInteger('jumlah');
        });

        $this->buat('catatan_utang', function (Blueprint $t) {
            $t->foreignId('kontak_id')->constrained('kontak');
            $t->string('arah', 10);
            $t->date('tanggal');
            $t->bigInteger('jumlah');
            $t->date('jatuh_tempo')->nullable();
            $t->string('keterangan')->nullable();
            $t->foreignId('akun_kas_id')->nullable()->constrained('akun');
        });
    }

    public function down(): void
    {
        foreach (array_reverse(['aset', 'aset_riwayat', 'pinjaman', 'pinjaman_angsuran', 'amortisasi', 'berulang', 'anggaran', 'anggaran_baris', 'catatan_waktu', 'karyawan', 'komponen_gaji', 'karyawan_komponen', 'absensi', 'kasbon', 'penggajian', 'slip_gaji', 'aturan_persetujuan', 'persetujuan', 'jejak_audit', 'lampiran', 'pemberitahuan', 'peluang', 'aktivitas', 'kolom_kustom', 'kunci_api', 'webhook', 'integrasi', 'tautan_bayar', 'laporan_tersimpan', 'target_penjualan', 'catatan_utang']) as $x) {
            Schema::dropIfExists($x);
        }
    }
};
