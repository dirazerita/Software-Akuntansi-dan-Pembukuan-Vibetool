<?php

namespace App\Support;

use Closure;

/**
 * Bahasa tampilan. Semua teks di kode ditulis dalam bahasa Indonesia; halaman yang sudah jadi diterjemahkan
 * memakai kamus lang/en/kamus.php saat bahasa lain dipilih.
 *
 * Isi dinamis dari Blade ditandai di self::e supaya teks aplikasi bisa dibedakan dari data pengguna:
 * "Saldo buku {{ $x }}" dicari sebagai "Saldo buku {}". Isian formulir tidak pernah diterjemahkan.
 */
final class Bahasa
{
    public const PILIHAN = ['id' => 'Bahasa Indonesia', 'en' => 'English'];

    private const A = "\u{E000}";

    private const Z = "\u{E001}";

    private const ATRIBUT = '/(\s(?:placeholder|title|aria-label|alt|data-tanya)=")([^"]*)(")/';

    /** Atribut Alpine dan onclick: hanya teks berkutip tunggal di dalamnya yang diterjemahkan. */
    private const SKRIP = '/(\s(?:x-text|:aria-label|:title|:placeholder|onclick|@click)=")([^"]*)(")/';

    private const POTONG = '~(<!--.*?-->|<script\b.*?</script>|<style\b.*?</style>|<textarea\b.*?</textarea>|<pre\b.*?</pre>|<(?:[^"\'<>]++|"[^"]*+"|\'[^\']*+\')*+>)~s';

    private const BULAN = 'Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember|January|February|March|May|June|July|August|October|December';

    private static string $kini = 'id';

    /** @var array<string,string>|null */
    private static ?array $kamus = null;

    /** @var array<int,array{0:string,1:string,2:string}>|null potongan terpanjang, pola, terjemahan */
    private static ?array $pola = null;

    /** @var array<string,string>|null kamus dengan kunci huruf kecil */
    private static ?array $kecil = null;

    /** @var array<string,string> */
    private static array $ingat = [];

    /** @var array<string,true>|null teks yang belum ada di kamus, saat mengumpulkan */
    private static ?array $kumpul = null;

    public static function pakai(?string $b): void
    {
        $b = isset(self::PILIHAN[$b]) ? $b : 'id';
        if ($b !== self::$kini) {
            [self::$kamus, self::$kecil, self::$pola, self::$ingat] = [null, null, null, []];
        }
        self::$kini = $b;
        app()->setLocale(self::$kini);
    }

    public static function kini(): string
    {
        return self::$kini;
    }

    /** Jalankan dengan bahasa lain, misalnya mencetak faktur untuk pelanggan luar negeri. */
    public static function dalam(?string $b, Closure $f): mixed
    {
        $dulu = self::$kini;
        self::pakai($b);
        try {
            return $f();
        } finally {
            self::pakai($dulu);
        }
    }

    private static function menandai(): bool
    {
        return self::$kini !== 'id' || self::$kumpul !== null;
    }

    /** Pengganti e() di semua tampilan Blade. */
    public static function e(mixed $v): string
    {
        $s = e($v);
        if (! self::menandai() || $v instanceof \Illuminate\Contracts\Support\Htmlable) {
            return $s;
        }

        return self::A.$s.self::Z;
    }

    /** Terjemahkan satu teks biasa, misalnya pesan atau judul kolom di berkas Excel. */
    public static function t(?string $s): ?string
    {
        return $s === null || $s === '' || ! self::menandai() ? $s : self::cari($s, true);
    }

    /** Terjemahkan satu halaman HTML yang sudah jadi. */
    public static function halaman(string $html): string
    {
        if (! self::menandai()) {
            return $html;
        }
        $bagian = preg_split(self::POTONG, $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($bagian === false) {
            return str_replace([self::A, self::Z], '', $html);
        }
        foreach ($bagian as $i => $b) {
            if ($i % 2 === 0) {
                $bagian[$i] = preg_match('/\pL/u', $b) ? self::teks($b) : $b;
            } elseif (str_contains($b, '="') && $b[1] !== '!') {
                $bagian[$i] = preg_replace_callback(self::ATRIBUT, fn ($m) => $m[1].self::teks($m[2]).$m[3], $b);
                if (str_contains($b, "'")) {
                    $bagian[$i] = preg_replace_callback(self::SKRIP, fn ($m) => $m[1].preg_replace_callback("/'((?:[^'\\\\]|\\\\.)+)'/u", self::literal(...), $m[2]).$m[3], $bagian[$i]);
                }
            }
        }
        $h = str_replace([self::A, self::Z], '', implode('', $bagian));

        return self::$kini === 'id' ? $h : preg_replace('/<html lang="id"/', '<html lang="'.self::$kini.'"', $h, 1);
    }

    /** Teks HTML yang bisa berisi bagian dinamis bertanda. */
    private static function teks(string $s): string
    {
        [$kunci, $isi] = self::pisah($s);
        $isi = array_map(fn ($x) => self::segmen($x), $isi);
        $polos = html_entity_decode($kunci, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $inti = trim(preg_replace('/\s+/u', ' ', $polos));
        if (preg_match('/\pL/u', $inti)) {
            $t = self::cari($inti, false);
            if ($t !== $inti) {
                preg_match('/^\s*/u', $polos, $awal);
                preg_match('/\s*$/u', $polos, $akhir);
                $kunci = ($awal[0] !== '' ? ' ' : '').e($t).($akhir[0] !== '' ? ' ' : '');
            }
        }

        return self::isikan($kunci, $isi);
    }

    /** Teks berkutip di dalam ekspresi JavaScript, misalnya x-text="n ? 'Kirim' : 'Pilih dulu'". Nama kunci seperti 'bundel' dilewati. */
    private static function literal(array $m): string
    {
        [$kunci, $isi] = self::pisah($m[1]);
        $inti = trim($kunci);
        if (! preg_match('/^\p{Lu}|\s\pL|\pL\s/u', $kunci) || str_contains($kunci, '://')) {
            return $m[0];
        }
        $t = self::cari($inti, false);
        if ($t === $inti) {
            return $m[0];
        }
        $t = e(addcslashes($t, "'\\"));

        return "'".str_replace($inti, self::isikan($t, $isi), $kunci)."'";
    }

    /** Label pilihan [id, label] atau daftar label untuk dipakai JavaScript. */
    public static function daftar(array $d): array
    {
        return self::menandai() ? array_map(function ($x) {
            foreach (is_array($x) ? ['label', 1] : [] as $k) {
                if (is_string($x[$k] ?? null)) {
                    $x[$k] = self::t($x[$k]);
                }
            }

            return is_string($x) ? self::t($x) : $x;
        }, $d) : $d;
    }

    /** @return array{0:string,1:string[]} teks dengan {} di tempat bagian dinamis, dan bagian-bagiannya */
    private static function pisah(string $s): array
    {
        if (! str_contains($s, self::A)) {
            return [$s, []];
        }
        $kunci = '';
        $isi = [];
        $dalam = 0;
        $kini = '';
        foreach (preg_split('/('.self::A.'|'.self::Z.')/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE) as $x) {
            if ($x === self::A) {
                if ($dalam++) {
                    $kini .= $x;
                }
            } elseif ($x === self::Z) {
                if (--$dalam > 0) {
                    $kini .= $x;
                } elseif ($dalam === 0) {
                    $isi[] = $kini;
                    $kunci .= '{}';
                    $kini = '';
                } else {
                    $dalam = 0;
                }
            } elseif ($dalam) {
                $kini .= $x;
            } else {
                $kunci .= $x;
            }
        }

        return [$kunci.$kini, $isi];
    }

    private static function segmen(string $s): string
    {
        if (str_contains($s, self::A)) {
            return self::teks($s);
        }
        if (! preg_match('/\pL{2}/u', $s)) {
            return $s;
        }
        $polos = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = self::cari($polos, true);

        return $t === $polos ? $s : e($t);
    }

    private static function isikan(string $kunci, array $isi): string
    {
        $i = 0;

        return $isi ? preg_replace_callback('/\{(\d*)\}/', function ($m) use (&$i, $isi) {
            return $isi[$m[1] === '' ? $i++ : (int) $m[1] - 1] ?? '';
        }, $kunci) : $kunci;
    }

    /** Cari di kamus: persis dulu, lalu pola. Yang tidak ditemukan dikembalikan apa adanya. */
    private static function cari(string $s, bool $dinamis): string
    {
        if (isset(self::$ingat[$s])) {
            return self::$ingat[$s];
        }
        $k = self::kamus();
        self::$kecil ??= array_change_key_case(array_filter($k, fn ($x) => ! str_contains($x, '{') && strlen($x) < 60, ARRAY_FILTER_USE_KEY));
        $h = $k[$s] ?? null;
        // Akun ditulis dengan kodenya: "1-10001 Kas".
        if ($h === null && $dinamis && preg_match('/^(\s*(?:Akun )?\d[\d.\-]*) (.+)$/u', $s, $m) && isset($k[$m[2]])) {
            $h = str_replace('Akun ', 'Account ', $m[1]).' '.$k[$m[2]];
        }
        if ($h === null && $dinamis) {
            $h = match (true) {
                // Judul halaman: "Anggaran | Akuntansi Vibetool".
                str_ends_with($s, ' | ') => self::cari(substr($s, 0, -3), true).' | ',
                preg_match('/^Per (\d.+)$/u', $s, $m) === 1 => 'As of '.$m[1],
                // "Faktur penjualan INV/2026/07/0001, Kedai Senja" atau "Pajak Agustus 2026"
                preg_match('#^(\pL[\pL ]+?) ([A-Z]{2,5}/\S+.*|\d{4}|-?\(?(?:Rp|[A-Z]{3} )[\d.,]+\)?|(?:'.self::BULAN.') \d{4})$#u', $s, $m) && isset($k[$m[1]]) => (str_contains($m[2], '/') ? preg_replace('/(?<=[a-z])s$/', '', $k[$m[1]]) : $k[$m[1]]).' '.$m[2],
                preg_match('/\pL{2}/u', $s) === 1 && preg_match('/\S\s+\S/u', $s) === 1 => self::cariPola($s),
                default => null,
            };
        }
        // "faktur pembelian" di tengah kalimat, "Kategori Produk" di judul.
        if ($h === null && isset(self::$kecil[$r = mb_strtolower($s)])) {
            $t = self::$kecil[$r];
            $h = $s === $r && ! preg_match('/^\p{Lu}{2}/u', $t) ? mb_strtolower(mb_substr($t, 0, 1)).mb_substr($t, 1) : $t;
        }
        // Kalimat dengan titik di akhir sering muncul juga tanpa titik.
        if ($h === null && str_ends_with($s, '.') && isset($k[$x = substr($s, 0, -1)])) {
            $h = $k[$x].'.';
        }
        if ($h === null && self::$kumpul !== null) {
            self::$kumpul[($dinamis ? 'D|' : 'S|').$s] = true;
        }
        if (count(self::$ingat) > 20000) {
            self::$ingat = [];
        }

        return self::$ingat[$s] = self::$kini === 'id' ? $s : $h ?? $s;
    }

    private static function cariPola(string $s): ?string
    {
        foreach (self::$pola ??= self::susunPola() as [$inti, $pola, $t]) {
            if (str_contains($s, $inti) && preg_match($pola, $s, $m)) {
                array_shift($m);

                return self::isikan($t, array_map(fn ($x) => preg_match('/\pL{3}/u', $x) ? self::cari($x, true) : $x, $m));
            }
        }

        return null;
    }

    private static function susunPola(): array
    {
        $h = [];
        foreach (self::kamus() as $k => $t) {
            if (! str_contains($k, '{}')) {
                continue;
            }
            $potong = explode('{}', $k);
            $inti = collect($potong)->sortByDesc(fn ($x) => strlen($x))->first();
            // Pola yang nyaris tanpa kata tetap akan cocok dengan data apa pun.
            if (preg_match_all('/\pL/u', implode('', $potong)) < 5 && ! preg_match('/^(\{\} \pL{3,4}|Ubah \{\}|Halo, \{\})$/u', $k)) {
                continue;
            }
            // "{} barang" hanya untuk angka, supaya "Persediaan barang" tidak ikut cocok.
            $angka = preg_match('/^\{\} \pL{3,8}$/u', $k) ? '([\d.,]+)' : '(.*?)';
            $h[] = [$inti, '/^'.implode($angka, array_map(fn ($x) => preg_quote($x, '/'), $potong)).'$/us', $t, strlen(implode('', $potong))];
        }
        usort($h, fn ($a, $b) => $b[3] <=> $a[3]);

        return $h;
    }

    /** @return array<string,string> */
    private static function kamus(): array
    {
        return self::$kamus ??= self::$kini === 'id' && self::$kumpul === null ? [] : (is_file($f = lang_path('en/kamus.php')) ? require $f : []);
    }

    /** Untuk menyusun kamus: catat teks yang belum diterjemahkan. */
    public static function kumpulkan(bool $ya = true): void
    {
        self::$kumpul = $ya ? [] : null;
        self::$ingat = [];
    }

    /** @return string[] "S|teks tetap" atau "D|teks dinamis" */
    public static function terkumpul(): array
    {
        return array_keys(self::$kumpul ?? []);
    }

    /** Lupakan isi proses sebelumnya; dipakai uji. */
    public static function lupakan(): void
    {
        [self::$kini, self::$kamus, self::$kecil, self::$pola, self::$ingat] = ['id', null, null, null, []];
    }
}
