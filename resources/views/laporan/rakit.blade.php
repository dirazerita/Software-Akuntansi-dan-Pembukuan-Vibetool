@php
    use App\Laporan\Rakitan; use App\Akuntansi\Konteks; use App\Support\Bahasa;
    $r = Rakitan::rapikan($s->get('rakit')); $semua = Rakitan::sumber();
    $sumber = array_filter($semua, fn ($x) => Konteks::boleh($x['izin'].'.lihat') || Konteks::boleh('laporan.lihat'));
    $js = array_map(fn ($x) => ['kolom' => array_map(fn ($k) => [Bahasa::t($k[0]), $k[1]], $x['kolom'])] + $x, $sumber);
    $contoh = [
        'Laba per pelanggan' => ['judul' => 'Laba per pelanggan', 'sumber' => 'penjualan', 'grup' => ['kontak'], 'kolom' => ['nilai', 'hpp', 'laba'], 'hitung' => [['nama' => 'Margin', 'a' => 'laba', 'op' => '%', 'b' => 'nilai']], 'urut' => 'laba', 'turun' => true],
        'Penjualan per kota dan kategori' => ['judul' => 'Penjualan per kota dan kategori', 'sumber' => 'penjualan', 'grup' => ['kota', 'kategori'], 'kolom' => ['qty', 'nilai']],
        'Biaya per akun tiap bulan' => ['judul' => 'Biaya per akun tiap bulan', 'sumber' => 'pembelian', 'grup' => ['bulan', 'akun'], 'kolom' => ['nilai'], 'saring' => [['k' => 'akun', 'op' => 'isi', 'v' => '']]],
        'Produk yang nilainya mengendap' => ['judul' => 'Produk yang nilainya mengendap', 'sumber' => 'produk', 'kolom' => ['kode_produk', 'produk', 'stok', 'nilai_stok'], 'urut' => 'nilai_stok', 'turun' => true, 'batas' => 20],
    ];
@endphp
<form class="lembar tanpa-cetak mb-4" x-data="rakitan({{ Js::from(['susunan' => $r, 'sumber' => $js]) }})">
    <input type="hidden" name="rakit" :value="isi">@if ($tersimpan)<input type="hidden" name="tersimpan" value="{{ $tersimpan->id }}">@endif
    <div class="flex flex-wrap items-end gap-3 border-b border-garis2 p-4">
        <label class="label mb-0">Data<select x-model="r.sumber" @change="gantiSumber()" class="isian">@foreach ($sumber as $k2 => $x)<option value="{{ $k2 }}">{{ $x['label'] }}</option>@endforeach</select></label>
        <label class="label mb-0 min-w-52 flex-1">Judul<input x-model="r.judul" class="isian" maxlength="100" placeholder="Nama laporan"></label>
        <label class="label mb-0">Dari<input type="date" name="dari" value="{{ $s->dari->toDateString() }}" class="isian"></label>
        <label class="label mb-0">Sampai<input type="date" name="sampai" value="{{ $s->sampai->toDateString() }}" class="isian"></label>
        <button class="tbl tbl-utama">Tampilkan</button>
    </div>
    <div class="flex flex-wrap items-center gap-2 border-b border-garis2 px-4 py-3"><span class="text-sm text-tinta2">Mulai dari contoh:</span>@foreach ($contoh as $l => $c)@if (isset($sumber[$c['sumber']]))<button type="button" class="tbl tbl-kecil" @click="contoh({{ Js::from($c) }})">{{ $l }}</button>@endif @endforeach</div>
    <div class="grid gap-5 p-4 lg:grid-cols-2">
        <fieldset><legend class="label">Kelompokkan menurut</legend>
            <div class="grid gap-2 sm:grid-cols-2"><template x-for="n in [0, 1]" :key="n"><select class="isian" x-model="r.grup[n]" :aria-label="'Kelompok ' + (n + 1)"><option value="" x-text="n ? 'Tidak ada kelompok kedua' : 'Tanpa kelompok, tiap baris tampil'"></option><template x-for="k in kolomTeks" :key="k"><option :value="k" x-text="ada[k][0]" :selected="r.grup[n] === k"></option></template></select></template></div>
            <p class="petunjuk">Dengan kelompok, kolom angka dijumlahkan dan kolom lain tidak ditampilkan.</p>
            <legend class="label mt-4">Kolom</legend>
            <div class="flex flex-wrap gap-1.5"><template x-for="k in kunci" :key="k"><button type="button" class="tbl tbl-kecil" :class="r.kolom.includes(k) && 'tbl-utama'" :aria-pressed="r.kolom.includes(k)" @click="pilih(k)" x-text="ada[k][0]"></button></template></div>
            <ol class="mt-3 space-y-1" x-show="r.kolom.length > 1"><template x-for="(k, i) in r.kolom" :key="k"><li class="flex items-center gap-2 text-sm"><span class="angka w-5 text-tinta3" x-text="i + 1"></span><span class="flex-1" x-text="ada[k]?.[0]"></span><button type="button" class="tbl tbl-kecil tbl-ikon" @click="geser(i, -1)" :disabled="i === 0" :aria-label="'Naikkan ' + ada[k]?.[0]"><x-ikon n="chevron-down" class="rotate-180" /></button><button type="button" class="tbl tbl-kecil tbl-ikon" @click="geser(i, 1)" :disabled="i === r.kolom.length - 1" :aria-label="'Turunkan ' + ada[k]?.[0]"><x-ikon n="chevron-down" /></button></li></template></ol>
        </fieldset>
        <div class="space-y-5">
            <fieldset><legend class="label">Saringan</legend>
                <template x-for="(x, i) in r.saring" :key="i"><div class="mb-2 flex flex-wrap gap-2"><select class="isian min-w-32 flex-1" x-model="x.k" aria-label="Kolom yang disaring"><template x-for="k in kunci" :key="k"><option :value="k" x-text="ada[k][0]" :selected="x.k === k"></option></template></select><select class="isian w-40!" x-model="x.op" aria-label="Cara menyaring">@foreach (Rakitan::OPERATOR as $o => $l)<option value="{{ $o }}">{{ $l }}</option>@endforeach</select><input class="isian min-w-32 flex-1" x-model="x.v" x-show="!['kosong', 'isi'].includes(x.op)" aria-label="Nilai saringan"><button type="button" class="tbl tbl-ikon" @click="r.saring.splice(i, 1)" aria-label="Hapus saringan"><x-ikon n="x" /></button></div></template>
                <button type="button" class="tbl tbl-kecil" @click="tambahSaring()" x-show="r.saring.length < 10"><x-ikon n="plus" />Tambah saringan</button>
            </fieldset>
            <fieldset><legend class="label">Kolom hitungan</legend>
                <template x-for="(h, i) in r.hitung" :key="i"><div class="mb-3 flex flex-wrap gap-2 rounded-md border border-garis2 p-2"><input class="isian w-full" x-model="h.nama" placeholder="Nama kolom" aria-label="Nama kolom hitungan"><select class="isian min-w-28 flex-1" x-model="h.a" aria-label="Angka pertama"><template x-for="k in kolomAngka" :key="k"><option :value="k" x-text="ada[k][0]" :selected="h.a === k"></option></template></select><select class="isian w-24!" x-model="h.op" aria-label="Hitungan" @change="h.op === '%' && (h.tetap = false)">@foreach (Rakitan::HITUNG as $o => $l)<option value="{{ $o }}">{{ $l }}</option>@endforeach</select><select class="isian min-w-28 flex-1" @change="h.tetap = $el.value === '#'; if (!h.tetap) h.b = $el.value" aria-label="Angka kedua"><template x-for="k in kolomAngka" :key="k"><option :value="k" x-text="ada[k][0]" :selected="!h.tetap && h.b === k"></option></template><option value="#" :selected="h.tetap" x-show="h.op !== '%'">Angka tetap</option></select><input class="isian isian-angka w-24!" x-show="h.tetap" x-model="h.nilai" aria-label="Angka tetap"><button type="button" class="tbl tbl-ikon" @click="r.hitung.splice(i, 1)" aria-label="Hapus hitungan"><x-ikon n="x" /></button></div></template>
                <button type="button" class="tbl tbl-kecil" @click="tambahHitung()" x-show="r.hitung.length < 5 && kolomAngka.length"><x-ikon n="plus" />Tambah hitungan</button>
            </fieldset>
            <fieldset class="flex flex-wrap items-end gap-3"><label class="label mb-0">Urutkan menurut<select class="isian" x-model="r.urut"><option value="">Urutan bawaan</option><template x-for="k in [...new Set([...r.grup.filter(Boolean), ...r.kolom])]" :key="k"><option :value="k" x-text="ada[k]?.[0]" :selected="r.urut === k"></option></template><template x-for="(h, i) in r.hitung" :key="'h' + i"><option :value="'h' + i" x-text="h.nama" :selected="r.urut === 'h' + i"></option></template></select></label><label class="flex min-h-9 items-center gap-2"><input type="checkbox" class="centang" x-model="r.turun">Dari yang terbesar</label><label class="label mb-0 w-32">Jumlah baris<input type="number" min="0" max="20000" class="isian" x-model.number="r.batas" aria-describedby="ket-batas"></label><p class="petunjuk mt-0 w-full" id="ket-batas">Jumlah baris 0 menampilkan semuanya.</p></fieldset>
        </div>
    </div>
</form>
