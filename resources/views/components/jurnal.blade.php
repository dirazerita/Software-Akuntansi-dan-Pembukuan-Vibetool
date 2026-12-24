{{-- Jurnal yang dibuat otomatis dari satu transaksi. --}}
@props(['jurnal'])
@if ($jurnal->isNotEmpty())
    <details class="lembar mt-4 tanpa-cetak">
        <summary class="cursor-pointer px-4 py-3 font-semibold">Jurnal otomatis <span class="font-normal text-tinta3">({{ $jurnal->count() }})</span></summary>
        <div class="bungkus-lajur border-t border-garis2">
            <table class="lajur">
                <thead><tr><th>Akun</th><th class="kanan">Debit</th><th class="kanan">Kredit</th></tr></thead>
                <tbody>
                    @foreach ($jurnal as $j)
                        <tr class="baris-judul"><td colspan="3"><a href="/jurnal/{{ $j->id }}">{{ $j->nomor }}</a> <span class="font-normal text-tinta2">{{ $j->tanggal->translatedFormat('j M Y') }}, {{ $j->keterangan }}</span></td></tr>
                        @foreach ($j->baris as $b)
                            <tr><td class="{{ $b->kredit ? 'pl-8!' : '' }}">{{ $b->akun->namaLengkap() }}</td><td class="kanan">{{ $b->debit ? \App\Akuntansi\Uang::tulis($b->debit, true) : '' }}</td><td class="kanan">{{ $b->kredit ? \App\Akuntansi\Uang::tulis($b->kredit, true) : '' }}</td></tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
@endif
