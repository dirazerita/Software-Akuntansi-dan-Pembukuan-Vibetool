<?php

namespace App\Sambungan\Bank;

use App\Models\Dokumen;
use Illuminate\Support\Carbon;

/** Bank tiruan untuk mencoba alur di perusahaan contoh. Tidak menghubungi bank mana pun. */
class Simulasi extends PenyediaBank
{
    public const LABEL = 'Simulasi bank';

    public const KET = 'Mutasi karangan untuk mencoba alurnya. Bukan rekening sungguhan.';

    public const SYARAT = 'Tidak perlu akun. Hanya ada di perusahaan contoh.';

    public const SIMULASI = true;

    public static function isian(): array
    {
        return [];
    }

    public function uji(): string
    {
        return 'Simulasi siap. Mutasinya karangan.';
    }

    public function mutasi(Carbon $dari, Carbon $sampai): array
    {
        $h = [];
        for ($t = $dari->copy(); $t->lte($sampai); $t->addDay()) {
            $n = crc32($t->toDateString());
            if ($t->isMonday()) {
                $h[] = $this->baris('sim-adm-'.$t->toDateString(), $t, 'SIMULASI BIAYA ADM', 15000, true);
            }
            if ($n % 3 === 0) {
                $h[] = $this->baris('sim-msk-'.$t->toDateString(), $t, 'SIMULASI TRSF E-BANKING CR PENJUALAN TUNAI', 50000 + $n % 20 * 5000, false);
            }
        }
        // Satu pelanggan "membayar" faktur terbuka dan menyebut nomornya, supaya pencocokan otomatis terlihat.
        $d = Dokumen::where('jenis', 'faktur_jual')->whereIn('status', Dokumen::TERBUKA)->where('terbayar', 0)->where('mata_uang', 'IDR')->orderBy('id')->first();
        if ($d) {
            $h[] = $this->baris('sim-fkt-'.$d->id, $sampai, "SIMULASI TRSF E-BANKING CR {$d->nomor}", $d->sisa() / 100, false);
        }

        return $h;
    }
}
