<?php

namespace App\Sambungan\Toko;

use App\Models\Produk;
use Illuminate\Support\Carbon;

/** Marketplace tiruan untuk mencoba alur di perusahaan contoh. Tidak menghubungi marketplace mana pun. */
class Simulasi extends PenyediaToko
{
    public const LABEL = 'Simulasi toko';

    public const KANAL = 'simulasi';

    public const KET = 'Pesanan karangan untuk mencoba alurnya. Bukan toko sungguhan.';

    public const SYARAT = 'Tidak perlu akun. Hanya ada di perusahaan contoh.';

    public const SIMULASI = true;

    public static function isian(): array
    {
        return [];
    }

    public function uji(): string
    {
        return 'Simulasi siap. Pesanannya karangan.';
    }

    public function pesanan(Carbon $sejak): array
    {
        $p = Produk::where('jenis', 'barang')->where('stok', '>', 50000)->orderBy('id')->limit(3)->get();
        $h = [];
        for ($t = $sejak->copy()->startOfDay()->max(today()->subDays(14)); $t->lte(today()); $t->addDay()) {
            $n = crc32('toko'.$t->toDateString());
            if (! $p->count() || $n % 2) {
                continue;
            }
            $x = $p[$n % $p->count()];
            $umur = (int) $t->diffInDays(today());
            $h[] = ['nomor' => 'SIM'.$t->format('ymd'), 'tanggal' => $t->toDateString(), 'pembeli' => 'pembeli_simulasi', 'status_toko' => $umur > 4 ? 'COMPLETED' : 'SHIPPED', 'keadaan' => $n % 11 === 0 ? 'batal' : ($umur > 4 ? 'selesai' : 'dikirim'),
                'item' => [['sku' => $x->kode, 'nama' => $x->nama, 'qty' => 10000, 'jumlah' => $x->harga_jual]], 'total' => $x->harga_jual];
        }

        return $h;
    }

    public function cair(array $nomor): array
    {
        return \App\Models\PesananToko::where('kanal', self::KANAL)->whereIn('nomor', $nomor)->get()->map(fn ($o) => ['nomor' => $o->nomor, 'cair' => $o->total - intdiv($o->total * 8, 100), 'cair_pada' => $o->tanggal->copy()->addDays(4)->min(today())->toDateString()])->all();
    }
}
