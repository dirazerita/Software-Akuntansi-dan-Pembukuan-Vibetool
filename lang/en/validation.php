<?php

// Pesan bawaan Laravel sudah berbahasa Inggris; di sini hanya nama isian yang di kode memakai bahasa Indonesia.
return [
    ...require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'),
    'uploaded' => 'The :attribute could not be uploaded. It may exceed the server limit.',
    'attributes' => array_map(
        fn (string $x) => mb_strtolower((require __DIR__.'/kamus.php')[mb_strtoupper(mb_substr($x, 0, 1)).mb_substr($x, 1)] ?? $x),
        (require __DIR__.'/../id/validation.php')['attributes'],
    ),
];
