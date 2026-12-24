<?php

namespace App\Akuntansi;

/** Bagan akun awal. Kolom: kode, nama, tipe, peran sistem, tambahan. Kode berawalan "-" adalah rincian dari akun di atasnya. */
final class TemplatAkun
{
    private const INTI = [
        ['1000', 'Kas dan setara kas', 'kas_bank', null],
        ['-1001', 'Kas', 'kas_bank', 'kas'],
        ['-1002', 'Kas kecil', 'kas_bank', 'kas_kecil'],
        ['-1010', 'Bank', 'kas_bank', 'bank'],
        ['-1020', 'Dompet digital dan QRIS', 'kas_bank', 'dompet'],
        ['1100', 'Piutang usaha', 'piutang', 'piutang'],
        ['1110', 'Piutang giro', 'aset_lancar', 'piutang_giro'],
        ['1120', 'Piutang retensi', 'aset_lancar', 'piutang_retensi'],
        ['1130', 'Piutang karyawan', 'aset_lancar', 'piutang_karyawan'],
        ['1140', 'Piutang lain-lain', 'aset_lancar', 'piutang_lain'],
        ['1200', 'Persediaan barang', 'persediaan', 'persediaan'],
        ['1210', 'Barang terkirim belum ditagih', 'aset_lancar', 'barang_terkirim'],
        ['1300', 'Uang muka pembelian', 'aset_lancar', 'uang_muka_beli'],
        ['1310', 'Biaya dibayar di muka', 'aset_lancar', 'biaya_dimuka'],
        ['1400', 'PPN masukan', 'aset_lancar', 'ppn_masukan'],
        ['1410', 'PPh dibayar di muka', 'aset_lancar', 'pph_dimuka'],
        ['1420', 'PPh Pasal 25 dibayar di muka', 'aset_lancar', 'pph25'],
        ['1500', 'Tanah', 'aset_tetap', 'aset_tanah', ['koreksi' => 'tidak']],
        ['1510', 'Bangunan', 'aset_tetap', 'aset_bangunan'],
        ['1520', 'Kendaraan', 'aset_tetap', 'aset_kendaraan'],
        ['1530', 'Peralatan dan mesin', 'aset_tetap', 'aset_peralatan'],
        ['1590', 'Akumulasi penyusutan', 'akumulasi', 'akumulasi'],
        ['1600', 'Aset tak berwujud', 'aset_lain', 'aset_takberwujud'],
        ['1610', 'Investasi jangka panjang', 'aset_lain', 'investasi'],
        ['2100', 'Utang usaha', 'utang', 'utang'],
        ['2110', 'Utang giro', 'kewajiban_lancar', 'utang_giro'],
        ['2120', 'Penerimaan barang belum ditagih', 'kewajiban_lancar', 'penerimaan_belum_ditagih'],
        ['2130', 'Uang muka pelanggan', 'kewajiban_lancar', 'uang_muka_jual'],
        ['2140', 'Pendapatan diterima di muka', 'kewajiban_lancar', 'pendapatan_dimuka'],
        ['2150', 'Biaya yang masih harus dibayar', 'kewajiban_lancar', 'biaya_akrual'],
        ['2200', 'PPN keluaran', 'kewajiban_lancar', 'ppn_keluaran'],
        ['2210', 'Utang PPh Pasal 21', 'kewajiban_lancar', 'utang_pph21'],
        ['2220', 'Utang PPh Pasal 23', 'kewajiban_lancar', 'utang_pph23'],
        ['2230', 'Utang PPh Pasal 4 ayat 2', 'kewajiban_lancar', 'utang_pph42'],
        ['2240', 'Utang PPh badan atau usaha', 'kewajiban_lancar', 'utang_pph'],
        ['2250', 'Utang PPN', 'kewajiban_lancar', 'utang_ppn'],
        ['2300', 'Utang gaji', 'kewajiban_lancar', 'utang_gaji'],
        ['2310', 'Utang iuran BPJS', 'kewajiban_lancar', 'utang_bpjs'],
        ['2320', 'Utang lain-lain', 'kewajiban_lancar', 'utang_lain'],
        ['2500', 'Pinjaman bank', 'kewajiban_panjang', 'pinjaman'],
        ['3100', 'Modal', 'ekuitas', 'modal'],
        ['3200', 'Pengambilan pemilik', 'ekuitas', 'prive'],
        ['3300', 'Laba ditahan', 'ekuitas', 'laba_ditahan'],
        ['3400', 'Surplus revaluasi', 'ekuitas', 'surplus_revaluasi', ['arus' => 'investasi']],
        ['3900', 'Penyeimbang saldo awal', 'ekuitas', 'saldo_awal'],
        ['4100', 'Penjualan', 'pendapatan', 'pendapatan'],
        ['4110', 'Pendapatan jasa', 'pendapatan', 'pendapatan_jasa'],
        ['4120', 'Pendapatan ongkos kirim', 'pendapatan', 'pendapatan_ongkir'],
        ['4200', 'Retur penjualan', 'pendapatan', 'retur_jual'],
        ['4210', 'Diskon pembayaran penjualan', 'pendapatan', 'diskon_jual'],
        ['5100', 'Beban pokok penjualan', 'hpp', 'hpp'],
        ['5110', 'Selisih harga pembelian', 'hpp', 'selisih_harga'],
        ['5120', 'Penyesuaian dan selisih stok', 'hpp', 'penyesuaian_stok'],
        ['5130', 'Diskon pembayaran pembelian', 'hpp', 'diskon_beli'],
        ['6100', 'Beban gaji', 'beban', 'beban_gaji'],
        ['6110', 'Beban tunjangan dan THR', 'beban', 'beban_tunjangan'],
        ['6120', 'Beban BPJS', 'beban', 'beban_bpjs'],
        ['6130', 'Beban PPh 21 ditanggung perusahaan', 'beban', 'beban_pph21'],
        ['6200', 'Beban sewa', 'beban', 'beban_sewa'],
        ['6210', 'Beban listrik, air, dan internet', 'beban', 'beban_utilitas'],
        ['6220', 'Beban perlengkapan kantor', 'beban', 'beban_perlengkapan'],
        ['6230', 'Beban transportasi', 'beban', 'beban_transportasi'],
        ['6240', 'Beban ongkos kirim', 'beban', 'beban_ongkir'],
        ['6250', 'Beban pemasaran', 'beban', 'beban_pemasaran'],
        ['6260', 'Beban komisi', 'beban', 'beban_komisi'],
        ['6270', 'Beban perbaikan dan perawatan', 'beban', 'beban_perawatan'],
        ['6280', 'Beban jasa profesional', 'beban', 'beban_profesional'],
        ['6290', 'Beban makan dan jamuan', 'beban', 'beban_jamuan'],
        ['6300', 'Beban penyusutan', 'beban', 'beban_penyusutan'],
        ['6310', 'Beban amortisasi', 'beban', 'beban_amortisasi'],
        ['6320', 'Beban asuransi', 'beban', 'beban_asuransi'],
        ['6330', 'Beban piutang tak tertagih', 'beban', 'beban_piutang'],
        ['6340', 'Sumbangan', 'beban', 'beban_sumbangan', ['koreksi' => 'tidak_boleh']],
        ['6350', 'Denda dan sanksi pajak', 'beban', 'beban_denda', ['koreksi' => 'tidak_boleh']],
        ['6900', 'Beban lain-lain', 'beban', 'beban_lain_lain'],
        ['7100', 'Pendapatan bunga', 'pendapatan_lain', 'pendapatan_bunga', ['koreksi' => 'final']],
        ['7200', 'Laba rugi pelepasan aset', 'pendapatan_lain', 'laba_aset'],
        ['7300', 'Laba rugi selisih kurs', 'pendapatan_lain', 'selisih_kurs', ['k118' => 'operasi']],
        ['7900', 'Pendapatan lain-lain', 'pendapatan_lain', 'pendapatan_lain'],
        ['8100', 'Beban bunga', 'beban_lain', 'beban_bunga', ['arus' => 'operasi']],
        ['8200', 'Biaya administrasi bank', 'beban_lain', 'biaya_bank', ['k118' => 'operasi']],
        ['8300', 'Selisih pembulatan', 'beban_lain', 'pembulatan', ['k118' => 'operasi']],
        ['9100', 'Beban pajak penghasilan', 'pajak_penghasilan', 'beban_pajak', ['koreksi' => 'tidak_boleh']],
    ];

    private const BIDANG = [
        'manufaktur' => [
            ['1201', 'Persediaan bahan baku', 'persediaan', 'persediaan_bahan'],
            ['1202', 'Persediaan barang dalam proses', 'persediaan', 'persediaan_proses'],
            ['5200', 'Biaya produksi dibebankan', 'hpp', 'biaya_produksi'],
            ['5210', 'Upah langsung', 'hpp', 'upah_langsung'],
            ['5220', 'Biaya overhead pabrik', 'hpp', 'overhead'],
        ],
        'kuliner' => [
            ['1201', 'Persediaan bahan makanan', 'persediaan', 'persediaan_bahan'],
            ['5200', 'Biaya dapur dibebankan', 'hpp', 'biaya_produksi'],
            ['5210', 'Bahan habis pakai dapur', 'hpp', 'bahan_dapur'],
            ['6410', 'Komisi aplikasi pesan antar', 'beban', 'beban_aplikasi'],
        ],
        'kontraktor' => [
            ['1220', 'Pekerjaan dalam pelaksanaan', 'aset_lancar', 'pekerjaan_berjalan'],
            ['4130', 'Pendapatan proyek', 'pendapatan', 'pendapatan_proyek'],
            ['5200', 'Biaya produksi dibebankan', 'hpp', 'biaya_produksi'],
            ['5310', 'Bahan proyek', 'hpp', 'bahan_proyek'],
            ['5320', 'Upah proyek', 'hpp', 'upah_proyek'],
            ['5330', 'Subkontraktor', 'hpp', 'subkontraktor'],
            ['5340', 'Sewa alat proyek', 'hpp', 'sewa_alat'],
        ],
        'jasa' => [
            ['5310', 'Biaya langsung jasa', 'hpp', 'biaya_jasa'],
            ['6420', 'Langganan perangkat lunak', 'beban', 'beban_perangkat_lunak'],
        ],
        'dagang' => [
            ['6410', 'Komisi dan biaya lokapasar', 'beban', 'beban_lokapasar'],
            ['6430', 'Bahan kemasan', 'beban', 'beban_kemasan'],
        ],
        'nonlaba' => [
            ['3110', 'Aset neto dengan pembatasan', 'ekuitas', 'aset_neto_terikat'],
            ['4310', 'Sumbangan tanpa pembatasan', 'pendapatan', 'sumbangan_bebas'],
            ['4320', 'Sumbangan dengan pembatasan', 'pendapatan', 'sumbangan_terikat'],
            ['6510', 'Beban program', 'beban', 'beban_program'],
        ],
    ];

    public static function untuk(string $bidang): array
    {
        $akun = array_merge(self::INTI, self::BIDANG[$bidang] ?? []);
        if (! in_array('biaya_produksi', array_column($akun, 3), true)) {
            $akun[] = ['5200', 'Biaya produksi dibebankan', 'hpp', 'biaya_produksi'];
        }
        if ($bidang === 'nonlaba') {
            foreach ($akun as &$a) {
                $a[1] = ['3100' => 'Aset neto tanpa pembatasan', '3300' => 'Akumulasi surplus', '3200' => 'Pengurang aset neto'][$a[0]] ?? $a[1];
            }
        }

        return $akun;
    }

    /** Pajak bawaan. Sumber tarif: docs/riset/pajak-dan-sak.md */
    public static function pajak(): array
    {
        $x = fn ($nama, $jenis, $tarif, $jual, $beli, $lain = []) => compact('nama', 'jenis', 'tarif', 'jual', 'beli') + $lain;

        return [
            $x('PPN 12% (DPP 11/12)', 'ppn', 120000, 'ppn_keluaran', 'ppn_masukan', ['p' => 11, 'q' => 12, 'kt' => '04', 'dasar' => 'PMK 131/2024 Pasal 3']),
            $x('PPN 12% barang mewah', 'ppn', 120000, 'ppn_keluaran', 'ppn_masukan', ['kt' => '01', 'dasar' => 'PMK 131/2024 Pasal 2']),
            $x('PPN dibebaskan', 'ppn', 0, 'ppn_keluaran', 'ppn_masukan', ['kt' => '08', 'dasar' => 'UU PPN Pasal 16B']),
            $x('PPN tidak dipungut', 'ppn', 0, 'ppn_keluaran', 'ppn_masukan', ['kt' => '07', 'dasar' => 'UU PPN Pasal 16B']),
            $x('PPh 23 jasa 2%', 'pph23', 20000, 'pph_dimuka', 'utang_pph23', ['potong' => true, 'ko' => '24-104-01', 'dasar' => 'UU PPh Pasal 23']),
            $x('PPh 23 sewa harta 2%', 'pph23', 20000, 'pph_dimuka', 'utang_pph23', ['potong' => true, 'ko' => '24-100-02', 'dasar' => 'UU PPh Pasal 23']),
            $x('PPh 23 dividen, bunga, royalti 15%', 'pph23', 150000, 'pph_dimuka', 'utang_pph23', ['potong' => true, 'ko' => '24-102-01', 'dasar' => 'UU PPh Pasal 23']),
            $x('PPh 4(2) sewa tanah atau bangunan 10%', 'pph42', 100000, 'beban_pajak', 'utang_pph42', ['potong' => true, 'ko' => '28-403-02', 'dasar' => 'PP 34/2017 Pasal 4']),
            $x('PPh 4(2) konstruksi SBU kecil 1,75%', 'pph42', 17500, 'beban_pajak', 'utang_pph42', ['potong' => true, 'ko' => '28-409-22', 'dasar' => 'PP 9/2022']),
            $x('PPh 4(2) konstruksi SBU lain 2,65%', 'pph42', 26500, 'beban_pajak', 'utang_pph42', ['potong' => true, 'ko' => '28-409-24', 'dasar' => 'PP 9/2022']),
            $x('PPh 4(2) konstruksi tanpa SBU 4%', 'pph42', 40000, 'beban_pajak', 'utang_pph42', ['potong' => true, 'ko' => '28-409-23', 'dasar' => 'PP 9/2022']),
            $x('PPh final UMKM 0,5%', 'pph42', 5000, 'beban_pajak', 'utang_pph42', ['potong' => true, 'ko' => '28-423-01', 'dasar' => 'PP 55/2022 stdd PP 20/2026']),
            $x('PPh 22 marketplace 0,5%', 'pph22', 5000, 'pph_dimuka', 'utang_pph23', ['potong' => true, 'dasar' => 'PMK 37/2025']),
            $x('PPh 22 bendahara pemerintah 1,5%', 'pph22', 15000, 'pph_dimuka', 'utang_pph23', ['potong' => true, 'ko' => '22-910-01', 'dasar' => 'PMK 51/2025']),
        ];
    }
}
