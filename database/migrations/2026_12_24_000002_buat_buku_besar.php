<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jurnal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('nomor', 60);
            $t->date('tanggal');
            $t->string('jenis', 30)->default('umum');
            $t->string('status', 15)->default('posting');
            $t->text('keterangan')->nullable();
            $t->string('sumber_type', 60)->nullable();
            $t->unsignedBigInteger('sumber_id')->nullable();
            $t->unsignedBigInteger('balik_dari_id')->nullable();
            $t->date('balik_pada')->nullable();
            $t->bigInteger('total')->default(0);
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['perusahaan_id', 'nomor']);
            $t->index(['perusahaan_id', 'tanggal']);
            $t->index(['sumber_type', 'sumber_id']);
        });

        Schema::create('jurnal_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('jurnal_id')->constrained('jurnal')->cascadeOnDelete();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->date('tanggal');
            $t->boolean('posting')->default(true);
            $t->foreignId('akun_id')->constrained('akun');
            $t->bigInteger('debit')->default(0);
            $t->bigInteger('kredit')->default(0);
            $t->string('mata_uang', 3)->nullable();
            $t->bigInteger('nilai_asing')->nullable();
            $t->foreignId('kontak_id')->nullable()->constrained('kontak')->nullOnDelete();
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->foreignId('proyek_id')->nullable()->constrained('proyek')->nullOnDelete();
            $t->foreignId('cabang_id')->nullable()->constrained('cabang')->nullOnDelete();
            $t->string('keterangan', 500)->nullable();
            $t->unsignedBigInteger('rekonsiliasi_id')->nullable();
            $t->index(['perusahaan_id', 'posting', 'tanggal', 'akun_id'], 'jb_laporan');
            $t->index(['akun_id', 'tanggal']);
        });

        Schema::create('dokumen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('jenis', 25);
            $t->string('nomor', 60);
            $t->date('tanggal');
            $t->date('jatuh_tempo')->nullable();
            $t->string('status', 20)->default('draf');
            $t->foreignId('kontak_id')->nullable()->constrained('kontak');
            $t->string('nama_kontak')->nullable();
            $t->foreignId('asal_id')->nullable()->constrained('dokumen')->nullOnDelete();
            $t->foreignId('gudang_id')->nullable();
            $t->foreignId('akun_kas_id')->nullable()->constrained('akun');
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->foreignId('proyek_id')->nullable()->constrained('proyek')->nullOnDelete();
            $t->foreignId('cabang_id')->nullable()->constrained('cabang')->nullOnDelete();
            $t->string('mata_uang', 3)->default('IDR');
            $t->bigInteger('kurs')->default(10000);
            $t->boolean('termasuk_pajak')->default(false);
            $t->bigInteger('subtotal')->default(0);
            $t->bigInteger('diskon_persen')->default(0);
            $t->bigInteger('diskon')->default(0);
            $t->bigInteger('ongkir')->default(0);
            $t->bigInteger('dpp')->default(0);
            $t->bigInteger('pajak')->default(0);
            $t->bigInteger('potongan_pajak')->default(0);
            $t->bigInteger('pembulatan')->default(0);
            $t->bigInteger('total')->default(0);
            $t->bigInteger('total_dasar')->default(0);
            $t->bigInteger('terbayar')->default(0);
            $t->bigInteger('terbayar_dasar')->default(0);
            $t->string('referensi', 100)->nullable();
            $t->string('kode_transaksi', 2)->nullable();
            $t->string('nomor_faktur_pajak', 30)->nullable();
            $t->string('alasan', 255)->nullable();
            $t->text('catatan')->nullable();
            $t->text('syarat')->nullable();
            $t->json('kustom')->nullable();
            $t->json('meta')->nullable();
            $t->string('token', 40)->nullable()->unique();
            $t->timestamp('dilihat_pada')->nullable();
            $t->timestamp('dikirim_pada')->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['perusahaan_id', 'jenis', 'nomor']);
            $t->index(['perusahaan_id', 'jenis', 'tanggal']);
            $t->index(['perusahaan_id', 'jenis', 'status']);
        });

        Schema::create('pembayaran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('arah', 10);
            $t->string('nomor', 60);
            $t->date('tanggal');
            $t->string('status', 15)->default('posting');
            $t->foreignId('kontak_id')->nullable()->constrained('kontak');
            $t->foreignId('akun_kas_id')->nullable()->constrained('akun');
            $t->string('metode', 20)->default('transfer');
            $t->string('mata_uang', 3)->default('IDR');
            $t->bigInteger('kurs')->default(10000);
            $t->bigInteger('jumlah')->default(0);
            $t->bigInteger('biaya_admin')->default(0);
            $t->bigInteger('uang_muka')->default(0);
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->foreignId('proyek_id')->nullable()->constrained('proyek')->nullOnDelete();
            $t->foreignId('cabang_id')->nullable()->constrained('cabang')->nullOnDelete();
            $t->string('referensi', 100)->nullable();
            $t->text('catatan')->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['perusahaan_id', 'nomor']);
        });

        Schema::create('pembayaran_alokasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pembayaran_id')->constrained('pembayaran')->cascadeOnDelete();
            $t->foreignId('dokumen_id')->constrained('dokumen');
            $t->bigInteger('jumlah');
            $t->bigInteger('diskon')->default(0);
            $t->foreignId('potong_id')->nullable()->constrained('pajak');
            $t->bigInteger('potongan')->default(0);
            $t->bigInteger('nilai_dasar')->default(0);
        });

        Schema::create('giro', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('pembayaran_id')->constrained('pembayaran')->cascadeOnDelete();
            $t->string('arah', 10);
            $t->string('nomor', 60);
            $t->string('bank', 60)->nullable();
            $t->date('jatuh_tempo');
            $t->bigInteger('jumlah');
            $t->string('status', 15)->default('dipegang');
            $t->date('tanggal_status')->nullable();
            $t->foreignId('akun_kas_id')->nullable()->constrained('akun');
            $t->timestamps();
        });

        Schema::create('transfer_kas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('nomor', 60);
            $t->date('tanggal');
            $t->foreignId('dari_akun_id')->constrained('akun');
            $t->foreignId('ke_akun_id')->constrained('akun');
            $t->bigInteger('jumlah');
            $t->bigInteger('jumlah_diterima');
            $t->bigInteger('biaya_admin')->default(0);
            $t->bigInteger('kurs')->default(10000);
            $t->string('keterangan', 500)->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['perusahaan_id', 'nomor']);
        });

        Schema::create('rekonsiliasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('akun_id')->constrained('akun');
            $t->date('tanggal');
            $t->bigInteger('saldo_bank');
            $t->bigInteger('saldo_buku')->default(0);
            $t->string('status', 15)->default('selesai');
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('aturan_bank', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('nama');
            $t->unsignedSmallInteger('urutan')->default(10);
            $t->string('arah', 10)->default('keduanya');
            $t->string('mengandung');
            $t->foreignId('akun_id')->constrained('akun');
            $t->foreignId('kontak_id')->nullable()->constrained('kontak')->nullOnDelete();
            $t->boolean('otomatis')->default(false);
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });

        Schema::create('mutasi_bank', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('akun_id')->constrained('akun');
            $t->date('tanggal');
            $t->string('keterangan', 500);
            $t->bigInteger('jumlah');
            $t->bigInteger('saldo')->nullable();
            $t->string('sidik', 64);
            $t->string('status', 15)->default('baru');
            $t->foreignId('jurnal_baris_id')->nullable()->constrained('jurnal_baris')->nullOnDelete();
            $t->foreignId('aturan_id')->nullable()->constrained('aturan_bank')->nullOnDelete();
            $t->timestamps();
            $t->unique(['akun_id', 'sidik']);
        });
    }

    public function down(): void
    {
        foreach (['mutasi_bank', 'aturan_bank', 'rekonsiliasi', 'transfer_kas', 'giro', 'pembayaran_alokasi', 'pembayaran', 'dokumen', 'jurnal_baris', 'jurnal'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
