@extends('layouts.dasar')
@section('badan')
<div class="grid min-h-dvh lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
    <aside class="flex flex-col justify-between bg-menu px-6 py-6 text-menuteks lg:px-12 lg:py-10">
        <a href="/" class="flex items-center gap-2.5 text-lg font-bold text-white"><img src="/ikon.svg" alt="" class="h-8 w-8">{{ config('app.name') }}</a>
        {{-- Neraca saldo kecil: isi aplikasi ini dalam satu gambar. --}}
        <div class="hidden max-w-md lg:block" aria-hidden="true">
            <table class="angka w-full text-[.95rem]">
                <tr class="border-b border-white/25 text-left text-sm"><th class="py-2 font-medium">Akun</th><th class="text-right font-medium">Debit</th><th class="text-right font-medium">Kredit</th></tr>
                @foreach ([['Bank', '18.450.000', ''], ['Piutang usaha', '7.200.000', ''], ['Persediaan barang', '12.350.000', ''], ['Utang usaha', '', '5.000.000'], ['Modal', '', '25.000.000'], ['Penjualan', '', '8.000.000']] as $b)
                    <tr class="border-b border-white/10"><td class="py-2">{{ $b[0] }}</td><td class="text-right">{{ $b[1] }}</td><td class="text-right">{{ $b[2] }}</td></tr>
                @endforeach
                <tr class="font-semibold text-white"><td class="py-2">Jumlah</td><td class="border-b-3 border-double border-sorot text-right">38.000.000</td><td class="border-b-3 border-double border-sorot text-right">38.000.000</td></tr>
            </table>
        </div>
        <x-merek class="mt-4 text-menuteks max-lg:hidden" />
    </aside>
    <main class="flex flex-col justify-center px-6 py-10 lg:px-16">
        <div class="w-full max-w-md max-lg:mx-auto">
            <x-pesan />
            @yield('isi')
            <x-bahasa class="mt-8 -ml-2 text-tinta2" />
            <x-merek class="mt-10 text-tinta2 lg:hidden" />
        </div>
    </main>
</div>
@endsection
