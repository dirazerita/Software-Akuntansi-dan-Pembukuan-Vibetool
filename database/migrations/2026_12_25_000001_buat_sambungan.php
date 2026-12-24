<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Versi 1.1.0. Hanya menambah tabel dan kolom, jadi data dari 1.0.0 tidak berubah. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sambungan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('golongan', 10);
            $t->string('penyedia', 30);
            $t->string('nama', 120);
            $t->string('kode', 48)->unique();
            $t->foreignId('akun_id')->nullable()->constrained('akun')->nullOnDelete();
            $t->text('isi')->nullable();
            $t->text('meta')->nullable();
            $t->boolean('aktif')->default(false);
            $t->timestamp('terakhir_pada')->nullable();
            $t->timestamp('dicoba_pada')->nullable();
            $t->string('galat', 500)->nullable();
            $t->timestamps();
            $t->index(['golongan', 'aktif']);
        });

        // sidik_lain: sidik baris yang sama dari sumber kedua (berkas dan sambungan), supaya satu mutasi tidak masuk dua kali.
        Schema::table('mutasi_bank', function (Blueprint $t) {
            $t->string('sumber', 30)->nullable();
            $t->string('sidik_lain', 64)->nullable()->index();
        });

        Schema::create('sku_toko', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('kanal', 20);
            $t->string('sku', 120);
            $t->string('nama', 255)->nullable();
            $t->foreignId('produk_id')->nullable()->constrained('produk')->nullOnDelete();
            $t->timestamps();
            $t->unique(['perusahaan_id', 'kanal', 'sku']);
        });

        Schema::create('pesanan_toko', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('sambungan_id')->nullable()->constrained('sambungan')->nullOnDelete();
            $t->string('kanal', 20);
            $t->string('nomor', 80);
            $t->date('tanggal');
            $t->string('pembeli', 160)->nullable();
            $t->string('status_toko', 60)->nullable();
            $t->string('keadaan', 12)->default('proses');
            $t->string('status', 12)->default('baru');
            $t->text('isi')->nullable();
            $t->bigInteger('total')->default(0);
            $t->bigInteger('cair')->nullable();
            $t->date('cair_pada')->nullable();
            $t->foreignId('dokumen_id')->nullable()->constrained('dokumen')->nullOnDelete();
            $t->foreignId('pembayaran_id')->nullable()->constrained('pembayaran')->nullOnDelete();
            $t->string('galat', 500)->nullable();
            $t->timestamps();
            $t->unique(['perusahaan_id', 'kanal', 'nomor']);
            $t->index(['perusahaan_id', 'status']);
        });

        Schema::create('kiriman_pajak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('sambungan_id')->nullable()->constrained('sambungan')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('jenis', 12);
            $t->string('kunci', 80);
            $t->foreignId('dokumen_id')->nullable()->constrained('dokumen')->nullOnDelete();
            $t->string('masa', 7)->nullable();
            $t->string('status', 12)->default('dikirim');
            $t->boolean('percobaan')->default(true);
            $t->bigInteger('nilai')->default(0);
            $t->string('nomor', 60)->nullable();
            $t->string('acuan', 120)->nullable();
            $t->mediumText('isi')->nullable();
            $t->text('hasil')->nullable();
            $t->string('galat', 500)->nullable();
            $t->timestamps();
            $t->index(['perusahaan_id', 'jenis', 'kunci']);
        });

        Schema::table('kontak', function (Blueprint $t) {
            $t->string('bahasa', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('kontak', fn (Blueprint $t) => $t->dropColumn('bahasa'));
        foreach (['kiriman_pajak', 'pesanan_toko', 'sku_toko'] as $x) {
            Schema::dropIfExists($x);
        }
        Schema::table('mutasi_bank', function (Blueprint $t) {
            $t->dropIndex(['sidik_lain']);
            $t->dropColumn(['sumber', 'sidik_lain']);
        });
        Schema::dropIfExists('sambungan');
    }
};
