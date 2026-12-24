<?php

namespace App\Support;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\Konteks;
use App\Akuntansi\Uang;
use App\Laporan\Pajakan;
use App\Models\Dokumen;
use App\Models\SlipGaji;
use Illuminate\Support\Carbon;
use XMLWriter;

/**
 * Berkas XML untuk diimpor ke Coretax: faktur keluaran, bukti potong unifikasi, dan PPh 21 bulanan.
 * Susunan elemen dicatat di docs/riset/pajak-dan-sak.md bagian 7; cocokkan dengan templat terbaru DJP sebelum dipakai.
 */
final class Coretax
{
    private const SATUAN = ['ton' => '01', 'kg' => '03', 'kilogram' => '03', 'gram' => '04', 'gr' => '04', 'kiloliter' => '06', 'liter' => '07', 'ltr' => '07', 'm2' => '12', 'meter' => '13', 'm' => '13', 'cm' => '15', 'yard' => '16', 'lusin' => '17', 'unit' => '18', 'set' => '19', 'lembar' => '20', 'pcs' => '21', 'buah' => '21', 'biji' => '21', 'box' => '22', 'boks' => '22', 'dus' => '22', 'tahun' => '23', 'bulan' => '24', 'minggu' => '25', 'hari' => '26', 'jam' => '27', 'menit' => '28', 'kegiatan' => '30', 'laporan' => '31', 'm3' => '34', 'drum' => '36', 'karton' => '37', 'roll' => '39', 'rol' => '39'];

    public static function npwp(?string $n): string
    {
        $n = preg_replace('/\D/', '', (string) $n);

        return strlen($n) === 15 ? '0'.$n : $n;
    }

    private static function penjual(): array
    {
        $p = Konteks::perusahaan();
        $n = self::npwp($p->npwp);
        if (strlen($n) !== 16) {
            throw new GalatAkuntansi('Isi NPWP 16 digit perusahaan di Pengaturan dulu.');
        }

        return [$n, strlen((string) $p->nitku) === 22 ? $p->nitku : $n.'000000'];
    }

    private static function mulai(string $akar): XMLWriter
    {
        $x = new XMLWriter;
        $x->openMemory();
        $x->setIndent(true);
        $x->startDocument('1.0', 'utf-8');
        $x->startElement($akar);
        $x->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');

        return $x;
    }

    private static function isi(XMLWriter $x, array $d): void
    {
        foreach ($d as $k => $v) {
            if ($v === false) {
                $x->startElement($k);
                $x->writeAttribute('xsi:nil', 'true');
                $x->endElement();
            } elseif ($v === null || $v === '') {
                $x->startElement($k);
                $x->endElement();
            } else {
                $x->writeElement($k, (string) $v);
            }
        }
    }

    public static function satuan($b): string
    {
        return 'UM.00'.(self::SATUAN[mb_strtolower((string) $b->satuan)] ?? ($b->produk?->jenis === 'jasa' ? '30' : '33'));
    }

    /** Harga dan diskon tanpa PPN, serta DPP nilai lain. DPP sendiri adalah angka yang dipakai jurnal. @return array{0:int,1:int,2:int} */
    public static function hargaBaris(Dokumen $d, $b): array
    {
        $r = $b->pajakRef;
        $diskon = $d->termasuk_pajak ? $r->dasarDari($b->diskon + $b->diskon_global) : $b->diskon + $b->diskon_global;

        return [Uang::kaliBagi($b->dpp + $diskon, 10000, $b->qty), $diskon, Uang::kaliBagi($b->dpp, $r->dpp_pembilang, $r->dpp_penyebut)];
    }

    /** Faktur dengan masalah yang membuatnya ditolak Coretax. */
    public static function masalah(Dokumen $d): ?string
    {
        $k = $d->kontak;
        $kode = $d->kode_transaksi ?? $d->baris->first(fn ($b) => $b->pajakRef)?->pajakRef?->kode_transaksi;

        return match (true) {
            ! $k => 'Kontak belum dipilih', ! $k->npwp && ! $k->nik => 'NPWP atau NIK pembeli kosong', $k->npwp && strlen(self::npwp($k->npwp)) !== 16 => 'NPWP pembeli bukan 16 digit', ! $k->alamat => 'Alamat pembeli kosong',
            ! $kode => 'Kode transaksi kosong', in_array($kode, ['07', '08'], true) && ! ($d->meta['cap_fasilitas'] ?? null) => 'Kode 07 dan 08 butuh kode fasilitas, isi langsung di Coretax', $d->mata_uang !== 'IDR' => 'Faktur mata uang asing diisi langsung di Coretax', default => null,
        };
    }

    /** @param iterable<Dokumen> $faktur */
    public static function faktur(iterable $faktur): string
    {
        [$tin, $tku] = self::penjual();
        $x = self::mulai('TaxInvoiceBulk');
        $x->writeAttribute('xsi:noNamespaceSchemaLocation', 'TaxInvoice.xsd');
        $x->writeElement('TIN', $tin);
        $x->startElement('ListOfTaxInvoice');
        $n = 0;
        foreach ($faktur as $d) {
            if ($m = self::masalah($d)) {
                throw new GalatAkuntansi("{$d->nomor}: {$m}.");
            }
            if (++$n > 1000) {
                throw new GalatAkuntansi('Satu berkas paling banyak 1.000 faktur. Persempit tanggalnya.');
            }
            $k = $d->kontak;
            $npwp = self::npwp($k->npwp);
            $x->startElement('TaxInvoice');
            self::isi($x, [
                'TaxInvoiceDate' => $d->tanggal->toDateString(), 'TaxInvoiceOpt' => 'Normal', 'TrxCode' => $d->kode_transaksi ?? $d->baris->first(fn ($b) => $b->pajakRef)->pajakRef->kode_transaksi, 'AddInfo' => '', 'CustomDoc' => '', 'CustomDocMonthYear' => '', 'RefDesc' => $d->nomor, 'FacilityStamp' => '',
                'SellerIDTKU' => $tku, 'BuyerTin' => $npwp ?: '0000000000000000', 'BuyerDocument' => $npwp ? 'TIN' : 'National ID', 'BuyerCountry' => 'IDN', 'BuyerDocumentNumber' => $npwp ? '' : $k->nik, 'BuyerName' => $k->nama, 'BuyerAdress' => preg_replace('/\s+/', ' ', trim($k->alamat.' '.$k->kota)), 'BuyerEmail' => $k->email,
                'BuyerIDTKU' => $npwp ? (strlen((string) $k->nitku) === 22 ? $k->nitku : $npwp.'000000') : '000000',
            ]);
            $x->startElement('ListOfGoodService');
            foreach ($d->baris as $b) {
                if (! $b->pajakRef || $b->pajakRef->jenis !== 'ppn' || $b->dpp <= 0) {
                    continue;
                }
                $r = $b->pajakRef;
                [$harga, $diskon, $lain] = self::hargaBaris($d, $b);
                $x->startElement('GoodService');
                self::isi($x, [
                    'Opt' => $b->produk?->jenis === 'jasa' || ! $b->produk ? 'B' : 'A', 'Code' => '000000', 'Name' => mb_substr($b->deskripsi ?: 'Barang', 0, 255), 'Unit' => self::satuan($b),
                    'Price' => Uang::polos($harga), 'Qty' => str_replace(',', '.', str_replace('.', '', Uang::tulisQty($b->qty))), 'TotalDiscount' => Uang::polos($diskon), 'TaxBase' => Uang::polos($b->dpp), 'OtherTaxBase' => Uang::polos($lain),
                    'VATRate' => rtrim(rtrim(number_format($r->tarif / 10000, 2, '.', ''), '0'), '.'), 'VAT' => Uang::polos($b->pajak), 'STLGRate' => '0', 'STLG' => '0',
                ]);
                $x->endElement();
            }
            $x->endElement();
            $x->endElement();
        }
        if (! $n) {
            throw new GalatAkuntansi('Tidak ada faktur ber-PPN pada tanggal itu.');
        }

        return self::tutup($x);
    }

    private static function tutup(XMLWriter $x): string
    {
        $x->endElement();
        $x->endElement();
        $x->endDocument();

        return $x->outputMemory();
    }

    /** Bukti potong PPh 23 dan 4(2) dari pemasok. */
    public static function buktiPotong(string $dari, string $sampai): string
    {
        [$tin, $tku] = self::penjual();
        $x = self::mulai('BpuBulk');
        $x->writeElement('TIN', $tin);
        $x->startElement('ListOfBpu');
        $n = 0;
        foreach (Pajakan::pemotongan('beli', $dari, $sampai) as $p) {
            $npwp = self::npwp($p['kontak']?->npwp ?: $p['kontak']?->nik);
            if (strlen($npwp) !== 16 || ! $p['pajak']->kode_objek) {
                throw new GalatAkuntansi("{$p['nomor']}: NPWP atau NIK 16 digit pemasok, atau kode objek pajaknya, belum diisi.");
            }
            $x->startElement('Bpu');
            self::isi($x, [
                'TaxPeriodMonth' => $p['tanggal']->month, 'TaxPeriodYear' => $p['tanggal']->year, 'CounterpartTin' => $npwp, 'IDPlaceOfBusinessActivityOfIncomeRecipient' => strlen((string) $p['kontak']->nitku) === 22 ? $p['kontak']->nitku : $npwp.'000000',
                'TaxCertificate' => $p['pajak']->kode_objek === '28-423-01' ? 'PP23' : 'N/A', 'TaxObjectCode' => $p['pajak']->kode_objek, 'TaxBase' => Uang::polos($p['dpp']), 'Rate' => rtrim(rtrim(number_format($p['pajak']->tarif / 10000, 2, '.', ''), '0'), '.'),
                'Document' => 'CommercialInvoice', 'DocumentNumber' => $p['nomor'], 'DocumentDate' => $p['tanggal']->toDateString(), 'IDPlaceOfBusinessActivity' => $tku, 'GovTreasurerOpt' => 'N/A', 'SP2DNumber' => false, 'WithholdingDate' => $p['tanggal']->toDateString(),
            ]);
            $x->endElement();
            $n++;
        }
        if (! $n) {
            throw new GalatAkuntansi('Tidak ada pemotongan PPh pada tanggal itu.');
        }

        return self::tutup($x);
    }

    /** PPh 21 bulanan pegawai tetap; masa pajak terakhir dilaporkan lewat BPA1. */
    public static function pph21(int $tahun, int $bulan): string
    {
        [$tin, $tku] = self::penjual();
        $slip = SlipGaji::with('karyawan')->whereHas('penggajian', fn ($q) => $q->where('status', 'posting')->where('tahun', $tahun)->where('bulan', $bulan))->get()->groupBy('karyawan_id');
        if ($slip->isEmpty()) {
            throw new GalatAkuntansi('Belum ada gaji yang diposting untuk bulan itu.');
        }
        $x = self::mulai('MmPayrollBulk');
        $x->writeElement('TIN', $tin);
        $x->startElement('ListOfMmPayroll');
        foreach ($slip as $g) {
            $k = $g[0]->karyawan;
            $id = self::npwp($k->npwp ?: $k->nik);
            if (strlen($id) !== 16) {
                throw new GalatAkuntansi("{$k->nama}: NIK atau NPWP 16 digit belum diisi.");
            }
            $bruto = $g->sum('bruto_pajak');
            $x->startElement('MmPayroll');
            self::isi($x, [
                'TaxPeriodMonth' => $bulan, 'TaxPeriodYear' => $tahun, 'CounterpartOpt' => 'Resident', 'CounterpartPassport' => false, 'CounterpartTin' => $id, 'StatusTaxExemption' => $g[0]->rincian['ptkp'], 'Position' => $k->jabatan ?: 'Staf', 'TaxCertificate' => 'N/A', 'TaxObjectCode' => '21-100-01',
                'Gross' => Uang::polos($bruto), 'Rate' => rtrim(rtrim(number_format(\App\Akuntansi\Tarif::ter($g[0]->rincian['ptkp'], $bruto) / 10000, 2, '.', ''), '0'), '.') ?: '0', 'IDPlaceOfBusinessActivity' => $tku, 'WithholdingDate' => Carbon::create($tahun, $bulan)->endOfMonth()->toDateString(),
            ]);
            $x->endElement();
        }

        return self::tutup($x);
    }
}
