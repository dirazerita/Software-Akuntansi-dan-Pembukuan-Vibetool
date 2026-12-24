<?php

// Memastikan setiap baris di basis data lama masih ada dan sama di basis data baru.
// Pemakaian: php tests/bandingkan-basis.php lama.sqlite baru.sqlite
[$lama, $baru] = array_map(fn ($f) => new PDO('sqlite:'.$f, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]), [$argv[1], $argv[2]]);
// Isinya memang berganti setiap kali aplikasi dibuka.
$lewat = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sqlite_sequence', 'password_reset_tokens'];
// Uji ini mengganti sandi supaya bisa masuk.
$abaikan = ['users' => ['password', 'remember_token', 'updated_at']];
$beda = $jumlah = $tabel = 0;
foreach ($lama->query("select name from sqlite_master where type='table'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
    if (in_array($t, $lewat, true)) {
        continue;
    }
    $tabel++;
    $isi = $lama->query("select * from \"{$t}\"")->fetchAll();
    $kunci = $isi && isset($isi[0]['id']) ? 'id' : null;
    $ada = $kunci ? array_column($baru->query("select * from \"{$t}\"")->fetchAll(), null, 'id') : $baru->query("select * from \"{$t}\"")->fetchAll();
    foreach ($isi as $i => $b) {
        $jumlah++;
        $x = $ada[$kunci ? $b['id'] : $i] ?? null;
        foreach ($b as $k => $v) {
            if (! in_array($k, $abaikan[$t] ?? [], true) && ($x === null || ! array_key_exists($k, $x) || $x[$k] !== $v)) {
                $beda++;
                echo $x === null ? "HILANG {$t} #".($b['id'] ?? $i)."\n" : "BEDA {$t} #".($b['id'] ?? $i)." {$k}\n";
                if ($x === null) {
                    break;
                }
            }
        }
    }
}
echo "{$jumlah} baris di {$tabel} tabel diperiksa, {$beda} berbeda.\n";
exit($jumlah > 500 && $beda === 0 ? 0 : 1);
