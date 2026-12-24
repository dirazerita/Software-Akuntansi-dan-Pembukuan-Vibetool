// Menyusun bahan aplikasi Windows: kode Laravel tanpa paket pengembangan, dan PHP resmi untuk Windows.
import { cpSync, existsSync, mkdirSync, rmSync, writeFileSync, readdirSync, copyFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const sini = dirname(fileURLToPath(import.meta.url));
const akar = dirname(sini);
const bahan = join(sini, 'bahan');
const app = join(bahan, 'aplikasi');
rmSync(bahan, { recursive: true, force: true });
mkdirSync(app, { recursive: true });

for (const x of ['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'artisan', 'composer.json', 'composer.lock']) {
    cpSync(join(akar, x), join(app, x), { recursive: true, filter: (s) => !/[\\/]bootstrap[\\/]cache[\\/].+\.php$|\.sqlite|[\\/]public[\\/](hot|storage)$/.test(s) });
}
mkdirSync(join(app, 'storage', 'framework', 'views'), { recursive: true });
mkdirSync(join(app, 'storage', 'logs'), { recursive: true });
const jalan = (p, a) => execFileSync(p, a, { cwd: app, stdio: 'inherit', shell: process.platform === 'win32' });
jalan('composer', ['install', '--no-dev', '--no-interaction', '--no-progress', '--optimize-autoloader', '--prefer-dist']);
rmSync(join(app, 'storage'), { recursive: true, force: true });

if (process.platform === 'win32') {
    const dasar = 'https://windows.php.net/downloads/releases/';
    const ambil = async (u) => {
        const r = await fetch(u, { headers: { 'User-Agent': 'akuntansi-build' } });
        if (!r.ok) throw new Error(`${u}: ${r.status}`);
        return Buffer.from(await r.arrayBuffer());
    };
    const rilis = JSON.parse((await ambil(dasar + 'releases.json')).toString())['8.3'];
    const paket = rilis['nts-vs16-x64'].zip;
    const isi = await ambil(dasar + paket.path);
    if (createHash('sha256').update(isi).digest('hex') !== paket.sha256) throw new Error('Sidik jari PHP tidak cocok.');
    const php = join(bahan, 'php');
    mkdirSync(php);
    writeFileSync(join(bahan, 'php.zip'), isi);
    execFileSync(join(process.env.SystemRoot, 'System32', 'tar.exe'), ['-xf', join(bahan, 'php.zip'), '-C', php]);
    rmSync(join(bahan, 'php.zip'));
    for (const x of ['dev', 'extras', 'lib', 'sasl2', 'phpdbg.exe', 'php-cgi.exe', 'php-win.exe', 'phar.phar.bat', 'pharcommand.phar', 'news.txt', 'README.md', 'readme-redist-bins.txt', 'snapshot.txt']) rmSync(join(php, x), { recursive: true, force: true });

    const cacert = await ambil('https://curl.se/ca/cacert.pem');
    const cap = (await ambil('https://curl.se/ca/cacert.pem.sha256')).toString().split(/\s+/)[0];
    if (createHash('sha256').update(cacert).digest('hex') !== cap) throw new Error('Sidik jari cacert.pem tidak cocok.');
    writeFileSync(join(php, 'cacert.pem'), cacert);
    writeFileSync(join(php, 'php.ini'), [
        ...['curl', 'exif', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sodium', 'sqlite3', 'zip'].map((e) => `extension=${e}`),
        'zend_extension=opcache', 'opcache.enable=1', 'opcache.enable_cli=1', 'opcache.memory_consumption=128', 'opcache.max_accelerated_files=20000', 'opcache.validate_timestamps=0',
        'memory_limit=768M', 'max_execution_time=300', 'upload_max_filesize=64M', 'post_max_size=70M', 'date.timezone=Asia/Jakarta', 'variables_order=EGPCS', 'display_errors=0', 'log_errors=1', 'expose_php=0', '',
    ].join('\r\n'));

    // Pustaka Visual C++ yang dibutuhkan PHP, diambil dari folder yang memang boleh dibagikan ulang.
    const vs = [process.env.ProgramFiles, process.env['ProgramFiles(x86)']].flatMap((p) => {
        const d = join(p, 'Microsoft Visual Studio');
        return existsSync(d) ? readdirSync(d, { recursive: true, withFileTypes: false }).filter((x) => /Redist[\\/]MSVC[\\/][^\\/]+[\\/]x64[\\/]Microsoft\.VC\d+\.CRT[\\/]vcruntime140\.dll$/i.test(x)).map((x) => dirname(join(d, x))) : [];
    }).sort().pop();
    if (!vs) throw new Error('Pustaka Visual C++ tidak ditemukan.');
    for (const x of ['vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll']) copyFileSync(join(vs, x), join(php, x));
    console.log(`PHP ${rilis.version}, Visual C++ dari ${vs}`);
}
