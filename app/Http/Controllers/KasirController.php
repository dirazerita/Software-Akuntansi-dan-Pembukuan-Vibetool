<?php

namespace App\Http\Controllers;

use App\Akuntansi\GalatAkuntansi;
use App\Akuntansi\MesinDokumen;
use App\Akuntansi\Peta;
use App\Akuntansi\Uang;
use App\Models\Dokumen;
use App\Models\Kontak;
use Illuminate\Http\Request;

class KasirController extends Dasar
{
    public function index()
    {
        return view('dokumen.kasir', ['akun' => collect(self::akun(['kas_bank']))->pluck('label', 'id'), 'kas' => Peta::id('kas'), 'kontak' => Kontak::where('kode', 'K-UMUM')->value('id'), 'hariIni' => Dokumen::where('jenis', 'faktur_jual')->whereNotNull('akun_kas_id')->where('tanggal', today()->toDateString())->whereIn('status', Dokumen::SAH)->selectRaw('COUNT(*) n, SUM(total_dasar) t')->first()]);
    }

    public function bayar(Request $r)
    {
        $data = DokumenController::olah(DokumenController::periksa($r->merge(['tanggal' => today()->toDateString()])));
        $data['termasuk_pajak'] = true;
        $data['meta'] = ['kasir' => true];
        if (! ($data['akun_kas_id'] ?? null)) {
            throw new GalatAkuntansi('Pilih cara bayarnya.');
        }
        $terima = Uang::urai((float) $r->input('diterima', 0));
        $d = \DB::transaction(function () use ($data, $terima) {
            $d = MesinDokumen::simpan(['jenis' => 'faktur_jual'] + $data);
            if ($terima < $d->total) {
                throw new GalatAkuntansi('Uang yang diterima kurang dari total '.Uang::rp($d->total).'.');
            }
            $d->update(['meta' => ['kasir' => true, 'diterima' => $terima]]);

            return $d;
        });

        return ['id' => $d->id, 'nomor' => $d->nomor, 'total' => $d->total / 100, 'kembali' => ($terima - $d->total) / 100, 'struk' => "/dokumen/{$d->id}/cetak?ukuran=58"];
    }
}
