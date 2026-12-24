<?php

use App\Http\Controllers\ApiController as A;
use App\Http\Controllers\PublikController;
use Illuminate\Support\Facades\Route;

// Pemberitahuan dari penyedia pembayaran; keasliannya diperiksa dari tanda tangan masing-masing.
Route::post('/bayar/{penyedia}', [PublikController::class, 'terimaBayar'])->whereIn('penyedia', ['midtrans', 'xendit'])->middleware('throttle:120,1');

Route::post('/sambungan/{kode}', [\App\Http\Controllers\SambunganController::class, 'kabar'])->where('kode', '[A-Za-z0-9]{40}')->middleware('throttle:120,1');

Route::prefix('v1')->middleware(['throttle:120,1', 'kunci'])->group(function () {
    Route::get('/saya', [A::class, 'saya']);
    Route::get('/kontak', [A::class, 'kontak']);
    Route::post('/kontak', [A::class, 'simpanKontak']);
    Route::patch('/kontak/{id}', [A::class, 'simpanKontak'])->whereNumber('id');
    Route::get('/produk', [A::class, 'produk']);
    Route::get('/akun', [A::class, 'daftarAkun']);
    Route::get('/dokumen/{jenis}', [A::class, 'dokumen']);
    Route::post('/dokumen/{jenis}', [A::class, 'buatDokumen']);
    Route::get('/dokumen/{jenis}/{id}', [A::class, 'lihatDokumen'])->whereNumber('id');
    Route::post('/dokumen/{jenis}/{id}/batal', [A::class, 'batalDokumen'])->whereNumber('id');
    Route::post('/pembayaran', [A::class, 'bayar']);
    Route::post('/jurnal', [A::class, 'jurnal']);
    Route::get('/laporan/{kunci}', [A::class, 'laporan']);
});
