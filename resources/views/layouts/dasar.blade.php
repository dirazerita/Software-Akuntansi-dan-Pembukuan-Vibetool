<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($judul) ? $judul.' | ' : '' }}{{ config('app.name') }}</title>
    <link rel="icon" href="/ikon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/ikon-192.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#12302a">
    <script src="/tema.js"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh {{ $kelas ?? '' }}">
@yield('badan')
</body>
</html>
