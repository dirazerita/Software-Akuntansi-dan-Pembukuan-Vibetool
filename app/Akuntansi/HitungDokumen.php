<?php

namespace App\Akuntansi;

use App\Models\Pajak;

/** Hitungan angka dokumen: diskon baris, diskon keseluruhan, pajak, pemotongan, pembulatan. */
final class HitungDokumen
{
    /**
     * @param  array<int,array>  $baris  qty, harga, diskon_persen, diskon, pajak_id, potong_id
     * @param  array  $kepala  termasuk_pajak, diskon_persen, diskon, ongkir, pembulatan_ke
     * @param  array<int,Pajak>  $pajak
     */
    public static function hitung(array $baris, array $kepala, $pajak): array
    {
        $termasuk = (bool) ($kepala['termasuk_pajak'] ?? false);
        $subtotal = 0;
        foreach ($baris as $i => $b) {
            $bruto = Uang::kaliQty($b['harga'], $b['qty']);
            $diskon = ($b['diskon_persen'] ?? 0) ? Uang::persen($bruto, $b['diskon_persen']) : (int) ($b['diskon'] ?? 0);
            $baris[$i]['diskon'] = $diskon;
            $baris[$i]['jumlah'] = $bruto - $diskon;
            $subtotal += $bruto - $diskon;
        }
        // Diskon keseluruhan hanya mengenai baris bernilai positif (uang muka dan retensi tidak ikut).
        $bobot = array_map(fn ($b) => ($b['tanpa_diskon'] ?? false) ? 0 : max(0, $b['jumlah']), $baris);
        $dasarDiskon = array_sum($bobot);
        $diskonGlobal = ($kepala['diskon_persen'] ?? 0) ? Uang::persen($dasarDiskon, $kepala['diskon_persen']) : min((int) ($kepala['diskon'] ?? 0), max($dasarDiskon, 0));
        $bagi = Uang::alokasi($diskonGlobal, $bobot);

        $dpp = $totalPajak = $potongan = 0;
        foreach ($baris as $i => $b) {
            $neto = $b['jumlah'] - ($bagi[$i] ?? 0);
            $p = ($b['pajak_id'] ?? null) ? $pajak[$b['pajak_id']] : null;
            $w = ($b['potong_id'] ?? null) ? $pajak[$b['potong_id']] : null;
            $dasar = $p && $termasuk ? $p->dasarDari($neto) : $neto;
            $nilaiPajak = $p ? ($termasuk ? $neto - $dasar : $p->hitung($dasar)) : 0;
            $nilaiPotong = $w ? $w->hitung($dasar) : 0;
            $baris[$i]['diskon_global'] = $bagi[$i] ?? 0;
            $baris[$i]['dpp'] = $dasar;
            $baris[$i]['pajak'] = $nilaiPajak;
            $baris[$i]['potongan'] = $nilaiPotong;
            $dpp += $dasar;
            $totalPajak += $nilaiPajak;
            $potongan += $nilaiPotong;
        }
        $ongkir = (int) ($kepala['ongkir'] ?? 0);
        $sebelum = $dpp + $totalPajak + $ongkir;
        $ke = (int) ($kepala['pembulatan_ke'] ?? 0);
        $bulat = $ke > 1 ? Uang::kaliBagi($sebelum, 1, $ke) * $ke - $sebelum : 0;

        return [
            'baris' => $baris, 'subtotal' => $subtotal, 'diskon' => $diskonGlobal, 'ongkir' => $ongkir, 'dpp' => $dpp, 'pajak' => $totalPajak,
            'potongan_pajak' => $potongan, 'pembulatan' => $bulat, 'total' => $sebelum + $bulat - $potongan,
        ];
    }
}
