@extends('layouts.tamu', ['judul' => 'Lupa sandi'])
@section('isi')
<h1 class="text-2xl font-bold">Ganti kata sandi</h1>
@if ($siap)
    <p class="mt-1 text-tinta2">Tulis email akun Anda. Kami kirim tautan untuk membuat sandi baru.</p>
    <form method="post" action="/lupa-sandi" class="mt-6 space-y-4">@csrf<x-isian nama="email" label="Email" tipe="email" wajib autofocus /><button class="tbl tbl-utama w-full">Kirim tautan</button></form>
@elseif (config('app.desktop'))
    <p class="mt-2 text-tinta2">Buka menu <b>Bantuan</b> di atas jendela, lalu pilih <b>Buat kata sandi baru</b>.</p>
@else
    <p class="mt-2 text-tinta2">Pemasangan ini belum bisa mengirim email. Jalankan perintah berikut di server untuk membuat sandi baru:</p>
    <pre class="lembar mt-3 overflow-x-auto p-3 text-sm">php artisan akuntansi:sandi email@anda.com</pre>
@endif
<p class="mt-6"><a href="/masuk" class="tautan">Kembali ke halaman masuk</a></p>
@endsection
