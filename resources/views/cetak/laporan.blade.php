@php use App\Support\Ekspor; use App\Support\Cetak; $logo = Cetak::gambar($usaha->logo); $n = count($t->kolom); @endphp
<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>{{ $t->judul }}</title><style>
@page { margin: 14mm 13mm 15mm } body { font-family: Helvetica, sans-serif; font-size: {{ $n > 9 ? 6.8 : ($n > 6 ? 7.8 : 9) }}pt; color: #1b2420; line-height: 1.35 } table { width: 100%; border-collapse: collapse } th { text-align: left; border-bottom: 1.2pt solid #1b2420; padding: 3.5pt 4pt } td { padding: 2.8pt 4pt; vertical-align: top } .k { text-align: right; white-space: nowrap } thead { display: table-header-group } tr { page-break-inside: avoid }
.judul td { font-weight: bold; padding-top: 7pt } .sub td { font-weight: bold; border-top: .5pt solid #7b8982 } .total td { font-weight: bold; border-top: .8pt solid #1b2420; border-bottom: 2.4pt double #1b2420 } .c { font-size: 8pt; color: #56635d; white-space: pre-line }
.kaki { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7.5pt; color: #56635d }
</style></head><body>
<div class="kaki">Dicetak {{ now()->translatedFormat('j F Y H.i') }}</div>
<div style="text-align: center; margin-bottom: 6mm">@if ($logo)<img src="{{ $logo }}" style="max-height: 13mm; max-width: 45mm"><br>@endif<span style="font-size: 12pt; font-weight: bold">{{ $usaha->nama }}</span><br><span style="font-size: 14pt; font-weight: bold">{{ $t->judul }}</span><br><span style="font-size: 9pt; color: #56635d">{{ $t->sub }}</span></div>
<table><thead><tr>@foreach ($t->kolom as [$l, $tp])<th class="{{ Ekspor::kanan($tp) ? 'k' : '' }}">{{ $l }}</th>@endforeach</tr></thead><tbody>
@foreach ($t->baris as $b)<tr class="{{ $b['jenis'] }}">@foreach ($t->kolom as $i => [$l, $tp])<td class="{{ Ekspor::kanan($tp) ? 'k' : '' }}" @if (! $i && $b['level']) style="padding-left: {{ 4 + $b['level'] * 11 }}pt" @endif>{{ Ekspor::sel($b['sel'][$i] ?? null, $tp) }}</td>@endforeach</tr>@endforeach
</tbody></table>
@foreach ($t->catatan as $c)<p class="c">{{ $c }}</p>@endforeach
</body></html>
