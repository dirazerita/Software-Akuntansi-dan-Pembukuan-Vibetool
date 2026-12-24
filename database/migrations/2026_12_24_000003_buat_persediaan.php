<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gudang', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('kode', 30)->nullable();
            $t->string('nama');
            $t->text('alamat')->nullable();
            $t->foreignId('cabang_id')->nullable()->constrained('cabang')->nullOnDelete();
            $t->string('jenis', 15)->default('biasa');
            $t->boolean('utama')->default(false);
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });

        Schema::create('kategori_produk', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('nama');
            $t->foreignId('akun_penjualan_id')->nullable()->constrained('akun');
            $t->foreignId('akun_hpp_id')->nullable()->constrained('akun');
            $t->foreignId('akun_persediaan_id')->nullable()->constrained('akun');
            $t->timestamps();
        });

        Schema::create('produk', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('induk_id')->nullable()->constrained('produk')->nullOnDelete();
            $t->string('kode', 60);
            $t->string('nama');
            $t->string('varian')->nullable();
            $t->string('jenis', 15)->default('barang');
            $t->foreignId('kategori_id')->nullable()->constrained('kategori_produk')->nullOnDelete();
            $t->string('merek')->nullable();
            $t->string('satuan', 20)->default('pcs');
            $t->string('barcode', 60)->nullable();
            $t->bigInteger('harga_jual')->default(0);
            $t->bigInteger('harga_beli')->default(0);
            $t->bigInteger('harga_minimum')->default(0);
            $t->foreignId('akun_penjualan_id')->nullable()->constrained('akun');
            $t->foreignId('akun_hpp_id')->nullable()->constrained('akun');
            $t->foreignId('akun_persediaan_id')->nullable()->constrained('akun');
            $t->foreignId('pajak_jual_id')->nullable()->constrained('pajak');
            $t->foreignId('pajak_beli_id')->nullable()->constrained('pajak');
            $t->foreignId('pemasok_id')->nullable()->constrained('kontak')->nullOnDelete();
            $t->bigInteger('stok_minimum')->default(0);
            $t->bigInteger('jumlah_pesan')->default(0);
            $t->string('lacak', 10)->default('tidak');
            $t->string('rak', 60)->nullable();
            $t->bigInteger('stok')->default(0);
            $t->bigInteger('nilai_stok')->default(0);
            $t->text('deskripsi')->nullable();
            $t->json('kustom')->nullable();
            $t->boolean('dijual')->default(true);
            $t->boolean('dibeli')->default(true);
            $t->boolean('aktif')->default(true);
            $t->timestamps();
            $t->unique(['perusahaan_id', 'kode']);
            $t->index(['perusahaan_id', 'barcode']);
        });

        Schema::create('produk_satuan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
            $t->string('satuan', 20);
            $t->bigInteger('konversi');
            $t->bigInteger('harga_jual')->nullable();
            $t->string('barcode', 60)->nullable();
        });

        Schema::create('produk_harga', function (Blueprint $t) {
            $t->id();
            $t->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
            $t->foreignId('level_harga_id')->nullable()->constrained('level_harga')->cascadeOnDelete();
            $t->bigInteger('min_qty')->default(10000);
            $t->bigInteger('harga');
            $t->date('mulai')->nullable();
            $t->date('sampai')->nullable();
        });

        Schema::create('produk_komponen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
            $t->foreignId('komponen_id')->constrained('produk');
            $t->bigInteger('qty');
        });

        Schema::table('dokumen', function (Blueprint $t) {
            $t->index('gudang_id');
        });

        Schema::create('dokumen_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dokumen_id')->constrained('dokumen')->cascadeOnDelete();
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->foreignId('produk_id')->nullable()->constrained('produk');
            $t->foreignId('akun_id')->nullable()->constrained('akun');
            $t->foreignId('asal_baris_id')->nullable()->constrained('dokumen_baris')->nullOnDelete();
            $t->string('deskripsi', 1000)->nullable();
            $t->bigInteger('qty')->default(10000);
            $t->string('satuan', 20)->nullable();
            $t->bigInteger('konversi')->default(10000);
            $t->bigInteger('harga')->default(0);
            $t->bigInteger('diskon_persen')->default(0);
            $t->bigInteger('diskon')->default(0);
            $t->bigInteger('diskon_global')->default(0);
            $t->bigInteger('jumlah')->default(0);
            $t->bigInteger('dpp')->default(0);
            $t->foreignId('pajak_id')->nullable()->constrained('pajak');
            $t->bigInteger('pajak')->default(0);
            $t->foreignId('potong_id')->nullable()->constrained('pajak');
            $t->bigInteger('potongan')->default(0);
            $t->bigInteger('qty_terpenuhi')->default(0);
            $t->bigInteger('qty_ditagih')->default(0);
            $t->foreignId('gudang_id')->nullable()->constrained('gudang');
            $t->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $t->foreignId('proyek_id')->nullable()->constrained('proyek')->nullOnDelete();
            $t->string('batch', 60)->nullable();
            $t->date('kedaluwarsa')->nullable();
            $t->text('seri')->nullable();
        });

        Schema::create('stok_lapis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
            $t->foreignId('gudang_id')->constrained('gudang');
            $t->date('tanggal');
            $t->bigInteger('qty_awal');
            $t->bigInteger('qty_sisa');
            $t->bigInteger('nilai_sisa');
            $t->string('batch', 60)->nullable();
            $t->date('kedaluwarsa')->nullable();
            $t->string('seri', 100)->nullable();
            $t->index(['produk_id', 'gudang_id', 'qty_sisa']);
        });

        Schema::create('stok_mutasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->foreignId('produk_id')->constrained('produk');
            $t->foreignId('gudang_id')->constrained('gudang');
            $t->date('tanggal');
            $t->string('jenis', 25);
            $t->bigInteger('qty');
            $t->bigInteger('nilai');
            $t->boolean('tetap')->default(false);
            $t->unsignedBigInteger('rujuk_id')->nullable();
            $t->string('batch', 60)->nullable();
            $t->date('kedaluwarsa')->nullable();
            $t->string('seri', 100)->nullable();
            $t->string('sumber_type', 60)->nullable();
            $t->unsignedBigInteger('sumber_id')->nullable();
            $t->unsignedBigInteger('baris_id')->nullable();
            $t->string('keterangan')->nullable();
            $t->index(['perusahaan_id', 'produk_id', 'tanggal']);
            $t->index(['sumber_type', 'sumber_id']);
        });

        Schema::create('gerak_stok', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $t->string('jenis', 15);
            $t->string('nomor', 60);
            $t->date('tanggal');
            $t->foreignId('gudang_id')->constrained('gudang');
            $t->foreignId('gudang_tujuan_id')->nullable()->constrained('gudang');
            $t->foreignId('akun_id')->nullable()->constrained('akun');
            $t->foreignId('produk_id')->nullable()->constrained('produk');
            $t->bigInteger('qty_hasil')->default(0);
            $t->bigInteger('biaya_tambahan')->default(0);
            $t->bigInteger('nilai')->default(0);
            $t->string('status', 15)->default('posting');
            $t->text('keterangan')->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['perusahaan_id', 'nomor']);
        });

        Schema::create('gerak_stok_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('gerak_stok_id')->constrained('gerak_stok')->cascadeOnDelete();
            $t->foreignId('produk_id')->constrained('produk');
            $t->bigInteger('qty_buku')->default(0);
            $t->bigInteger('qty');
            $t->bigInteger('nilai')->nullable();
            $t->string('batch', 60)->nullable();
            $t->date('kedaluwarsa')->nullable();
            $t->text('seri')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['gerak_stok_baris', 'gerak_stok', 'stok_mutasi', 'stok_lapis', 'dokumen_baris', 'produk_komponen', 'produk_harga', 'produk_satuan', 'produk', 'kategori_produk', 'gudang'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
