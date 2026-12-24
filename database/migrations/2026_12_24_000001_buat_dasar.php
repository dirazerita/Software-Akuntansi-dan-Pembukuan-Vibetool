<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Aturan angka di seluruh skema:
 * - uang   : bigint dalam sen (Rp1,00 = 100)
 * - qty    : bigint x 10.000 (1,5 kg = 15000)
 * - persen : bigint x 10.000 (12% = 120000)
 * - kurs   : bigint x 10.000 (Rp16.250,5 = 162505000)
 * Dengan bilangan bulat, SQLite dan MySQL memberi hasil yang persis sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('aktif')->default(true);
            $t->boolean('admin_sistem')->default(false);
            $t->string('bahasa', 5)->default('id');
            $t->text('rahasia_2fa')->nullable();
            $t->boolean('pakai_2fa')->default(false);
            $t->unsignedBigInteger('perusahaan_terakhir_id')->nullable();
        });

        Schema::create('perusahaan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('induk_id')->nullable()->constrained('perusahaan')->nullOnDelete();
            $t->string('nama');
            $t->string('bentuk_usaha', 30)->default('orang_pribadi');
            $t->string('bidang', 30)->default('dagang');
            $t->string('standar', 20)->default('emkm');
            $t->date('tanggal_terdaftar')->nullable();
            $t->string('npwp', 20)->nullable();
            $t->string('nitku', 22)->nullable();
            $t->text('alamat')->nullable();
            $t->string('kota')->nullable();
            $t->string('telepon', 40)->nullable();
            $t->string('email')->nullable();
            $t->string('situs')->nullable();
            $t->string('logo')->nullable();
            $t->string('mata_uang', 3)->default('IDR');
            $t->unsignedTinyInteger('bulan_awal')->default(1);
            $t->boolean('pkp')->default(false);
            $t->string('metode_hpp', 10)->default('rata');
            $t->date('kunci_sampai')->nullable();
            $t->boolean('contoh')->default(false);
            $t->json('setelan')->nullable();
            $t->timestamps();
        });

        Schema::create('peran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('nama');
            $t->boolean('pemilik')->default(false);
            $t->json('izin')->nullable();
            $t->timestamps();
        });

        Schema::create('anggota', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('peran_id')->constrained('peran');
            $t->unsignedBigInteger('cabang_id')->nullable();
            $t->date('berlaku_sampai')->nullable();
            $t->timestamps();
            $t->unique(['perusahaan_id', 'user_id']);
        });

        foreach (['cabang', 'departemen'] as $tabel) {
            Schema::create($tabel, function (Blueprint $t) {
                $t->id();
                $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
                $t->string('kode', 30)->nullable();
                $t->string('nama');
                $t->text('alamat')->nullable();
                $t->boolean('aktif')->default(true);
                $t->timestamps();
            });
        }

        Schema::create('akun', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('induk_id')->nullable()->constrained('akun')->nullOnDelete();
            $t->string('kode', 30);
            $t->string('nama');
            $t->string('alias')->nullable();
            $t->string('tipe', 30);
            $t->string('peran_sistem', 40)->nullable();
            $t->string('mata_uang', 3)->nullable();
            $t->string('nomor_rekening', 60)->nullable();
            $t->string('arus_kas', 15)->nullable();
            $t->string('kategori_118', 15)->nullable();
            $t->string('koreksi_fiskal', 20)->default('tidak');
            $t->bigInteger('koreksi_persen')->default(1000000);
            $t->text('keterangan')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
            $t->unique(['perusahaan_id', 'kode']);
            $t->index(['perusahaan_id', 'peran_sistem']);
        });

        Schema::create('kurs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('mata_uang', 3);
            $t->date('tanggal');
            $t->bigInteger('nilai');
            $t->timestamps();
            $t->unique(['perusahaan_id', 'mata_uang', 'tanggal']);
        });

        Schema::create('level_harga', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('nama');
            $t->bigInteger('diskon_persen')->default(0);
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });

        Schema::create('kontak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('kode', 30)->nullable();
            $t->string('nama');
            $t->boolean('pelanggan')->default(false);
            $t->boolean('pemasok')->default(false);
            $t->boolean('karyawan')->default(false);
            $t->boolean('sales')->default(false);
            $t->string('kategori')->nullable();
            $t->string('penanggung_jawab')->nullable();
            $t->string('email')->nullable();
            $t->string('telepon', 40)->nullable();
            $t->text('alamat')->nullable();
            $t->text('alamat_kirim')->nullable();
            $t->string('kota')->nullable();
            $t->string('npwp', 20)->nullable();
            $t->string('nik', 20)->nullable();
            $t->string('nitku', 22)->nullable();
            $t->unsignedSmallInteger('termin_hari')->default(0);
            $t->bigInteger('batas_kredit')->default(0);
            $t->bigInteger('diskon_persen')->default(0);
            $t->foreignId('level_harga_id')->nullable()->constrained('level_harga')->nullOnDelete();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->bigInteger('komisi_persen')->default(0);
            $t->bigInteger('poin')->default(0);
            $t->string('token', 40)->nullable()->unique();
            $t->text('catatan')->nullable();
            $t->json('kustom')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
            $t->index(['perusahaan_id', 'nama']);
        });

        Schema::create('proyek', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('kode', 30)->nullable();
            $t->string('nama');
            $t->foreignId('kontak_id')->nullable()->constrained('kontak')->nullOnDelete();
            $t->date('mulai')->nullable();
            $t->date('selesai')->nullable();
            $t->bigInteger('nilai_kontrak')->default(0);
            $t->bigInteger('anggaran_biaya')->default(0);
            $t->bigInteger('retensi_persen')->default(0);
            $t->string('status', 20)->default('berjalan');
            $t->text('catatan')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });

        Schema::create('pajak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('nama');
            $t->string('jenis', 20);
            $t->bigInteger('tarif');
            $t->unsignedInteger('dpp_pembilang')->default(1);
            $t->unsignedInteger('dpp_penyebut')->default(1);
            $t->boolean('pemotongan')->default(false);
            $t->foreignId('akun_jual_id')->nullable()->constrained('akun');
            $t->foreignId('akun_beli_id')->nullable()->constrained('akun');
            $t->string('kode_transaksi', 2)->nullable();
            $t->string('kode_objek', 12)->nullable();
            $t->string('dasar_hukum')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });

        Schema::create('nomor_urut', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('jenis', 40);
            $t->string('periode', 10);
            $t->unsignedInteger('terakhir')->default(0);
            $t->unique(['perusahaan_id', 'jenis', 'periode']);
        });
    }

    public function down(): void
    {
        foreach (['nomor_urut', 'pajak', 'proyek', 'kontak', 'level_harga', 'kurs', 'akun', 'departemen', 'cabang', 'anggota', 'peran', 'perusahaan'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
