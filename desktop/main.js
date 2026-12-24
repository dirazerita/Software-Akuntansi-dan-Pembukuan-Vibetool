// Jendela Windows untuk Akuntansi Vibetool: menjalankan PHP di komputer ini dan membuka aplikasinya, tanpa internet.
const { app, BrowserWindow, Menu, dialog, shell, clipboard } = require('electron');
const { spawn } = require('node:child_process');
const crypto = require('node:crypto');
const fs = require('node:fs');
const net = require('node:net');
const path = require('node:path');

const ujian = process.argv.find((x) => x.startsWith('--uji='))?.slice(6);
if (ujian) app.setPath('userData', path.join(ujian, 'data'));
const nama = 'Akuntansi Vibetool';
const merek = 'Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id';
const bahan = app.isPackaged ? process.resourcesPath : path.join(__dirname, 'bahan');
const kode = fs.existsSync(path.join(bahan, 'aplikasi')) ? path.join(bahan, 'aplikasi') : path.dirname(__dirname);
const phpBawaan = path.join(bahan, 'php', 'php.exe');
const php = fs.existsSync(phpBawaan) ? phpBawaan : 'php';
const data = app.getPath('userData');
const basis = path.join(data, 'akuntansi.sqlite');
const simpanan = path.join(data, 'cadangan');
const catatan = path.join(data, 'penyimpanan', 'logs', 'jendela.log');

let jendela, server, alamat, menutup = false;
const jadwal = [];

const catat = (x) => { try { fs.appendFileSync(catatan, `${new Date().toISOString()} ${x}\n`); } catch { /* catatan tidak boleh menghentikan aplikasi */ } };

function siapkanFolder() {
    for (const x of ['app/private', 'app/public', 'fonts', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) fs.mkdirSync(path.join(data, 'penyimpanan', x), { recursive: true });
    fs.mkdirSync(simpanan, { recursive: true });
    if (!fs.existsSync(basis)) fs.writeFileSync(basis, '');
    const f = path.join(data, 'kunci.txt');
    if (!fs.existsSync(f)) fs.writeFileSync(f, 'base64:' + crypto.randomBytes(32).toString('base64'), { mode: 0o600 });
    return fs.readFileSync(f, 'utf8').trim();
}

let lingkungan;
function susunLingkungan(kunci, port) {
    lingkungan = {
        ...process.env, APP_NAME: nama, APP_ENV: 'production', APP_DEBUG: 'false', APP_KEY: kunci, APP_URL: `http://127.0.0.1:${port}`, APP_DESKTOP: 'true', APP_LOCALE: 'id', IZINKAN_DAFTAR: 'false',
        DB_CONNECTION: 'sqlite', DB_DATABASE: basis, LARAVEL_STORAGE_PATH: path.join(data, 'penyimpanan'), VIEW_COMPILED_PATH: path.join(data, 'penyimpanan', 'framework', 'views'),
        SESSION_DRIVER: 'file', SESSION_LIFETIME: '720', CACHE_STORE: 'file', QUEUE_CONNECTION: 'database', LOG_CHANNEL: 'daily', LOG_LEVEL: 'warning', PHP_CLI_SERVER_WORKERS: undefined,
    };
}

const pilihanPhp = () => {
    const p = ['-d', 'variables_order=EGPCS'];
    if (php === phpBawaan) {
        const d = path.dirname(php);
        p.push('-c', path.join(d, 'php.ini'), '-d', `extension_dir=${path.join(d, 'ext')}`, '-d', `curl.cainfo=${path.join(d, 'cacert.pem')}`, '-d', `openssl.cafile=${path.join(d, 'cacert.pem')}`);
    }
    return p;
};

/** Jalankan satu perintah artisan dan kembalikan keluarannya. */
const artisan = (...arg) => new Promise((ok, gagal) => {
    const p = spawn(php, [...pilihanPhp(), 'artisan', ...arg, '--no-interaction', '--no-ansi'], { cwd: kode, env: lingkungan, windowsHide: true });
    let isi = '';
    p.stdout.on('data', (x) => (isi += x));
    p.stderr.on('data', (x) => (isi += x));
    p.on('error', gagal);
    p.on('close', (n) => (n === 0 ? ok(isi.trim()) : gagal(new Error(isi.trim().slice(-1500) || `artisan ${arg[0]} berhenti dengan kode ${n}`))));
});

const cobaPort = (port) => new Promise((ok) => {
    const s = net.createServer().once('error', () => ok(0)).once('listening', () => { const p = s.address().port; s.close(() => ok(p)); });
    s.listen(port, '127.0.0.1');
});

function nyalakanServer(port) {
    server = spawn(php, [...pilihanPhp(), '-S', `127.0.0.1:${port}`, '-t', path.join(kode, 'public'), path.join(kode, 'vendor', 'laravel', 'framework', 'src', 'Illuminate', 'Foundation', 'resources', 'server.php')], { cwd: path.join(kode, 'public'), env: lingkungan, windowsHide: true, stdio: ['ignore', 'ignore', 'pipe'] });
    server.stderr.on('data', (x) => { if (!/Accepted|Closing|\[200\]|\[30\d\]/.test(x)) catat(String(x).trim()); });
    server.on('error', (e) => catat(`server: ${e.message}`));
    server.on('exit', (n) => {
        if (menutup) return;
        catat(`server berhenti (${n}), dinyalakan lagi`);
        setTimeout(() => !menutup && nyalakanServer(port), 800);
    });
}

async function tungguServer() {
    for (let i = 0; i < 150; i++) {
        try { if ((await fetch(alamat + '/up')).ok) return; } catch { /* belum siap */ }
        await new Promise((r) => setTimeout(r, 200));
    }
    throw new Error('Server di komputer ini tidak merespons.');
}

const cap = () => { const d = new Date(), n = (x) => String(x).padStart(2, '0'); return `${d.getFullYear()}-${n(d.getMonth() + 1)}-${n(d.getDate())}`; };

/** Salinan otomatis sekali sehari sebelum aplikasi dibuka; 14 salinan terakhir disimpan. */
async function cadangHarian(sebelumPembaruan) {
    if (fs.statSync(basis).size === 0) return;
    const t = path.join(simpanan, `akuntansi-${cap()}${sebelumPembaruan ? '-sebelum-' + app.getVersion() : ''}.sqlite`);
    if (!fs.existsSync(t)) await artisan('akuntansi:salin', t);
    fs.readdirSync(simpanan).filter((x) => /^akuntansi-\d{4}-\d\d-\d\d\.sqlite$/.test(x)).sort().slice(0, -14).forEach((x) => fs.rmSync(path.join(simpanan, x)));
}

function buatJendela() {
    jendela = new BrowserWindow({ width: 1366, height: 840, minWidth: 380, minHeight: 560, title: nama, icon: path.join(__dirname, 'ikon.png'), backgroundColor: '#ecf1ee', show: !ujian, webPreferences: { contextIsolation: true, sandbox: true, nodeIntegration: false, plugins: true, spellcheck: false } });
    jendela.loadFile('tunggu.html');
    if (!ujian) jendela.maximize();
    const milikSendiri = (u) => alamat && (u === alamat || u.startsWith(alamat + '/'));
    const keLuar = (u) => /^(https?|mailto|tel|whatsapp):/i.test(u) && shell.openExternal(u);
    const jaga = (w) => {
        w.setWindowOpenHandler(({ url }) => {
            if (milikSendiri(url)) return { action: 'allow', overrideBrowserWindowOptions: { width: 1000, height: 800, autoHideMenuBar: true, icon: path.join(__dirname, 'ikon.png') } };
            keLuar(url);
            return { action: 'deny' };
        });
        w.on('will-navigate', (e, u) => { if (!milikSendiri(u)) { e.preventDefault(); keLuar(u); } });
        w.on('did-create-window', (x) => jaga(x.webContents));
    };
    jaga(jendela.webContents);
    jendela.webContents.session.setPermissionRequestHandler((w, izin, balas) => balas(['clipboard-sanitized-write', 'fullscreen', 'media'].includes(izin) && milikSendiri(w.getURL())));
}

async function salinManual() {
    const { filePath } = await dialog.showSaveDialog(jendela, { title: 'Simpan salinan data', defaultPath: path.join(app.getPath('documents'), `akuntansi-${cap()}.sqlite`), filters: [{ name: 'Data Akuntansi', extensions: ['sqlite'] }] });
    if (!filePath) return;
    fs.rmSync(filePath, { force: true });
    await artisan('akuntansi:salin', filePath);
    dialog.showMessageBox(jendela, { message: 'Salinan data tersimpan.', detail: filePath });
}

async function pulihkan() {
    const { filePaths } = await dialog.showOpenDialog(jendela, { title: 'Pilih salinan data', defaultPath: simpanan, properties: ['openFile'], filters: [{ name: 'Data Akuntansi', extensions: ['sqlite'] }] });
    if (!filePaths[0]) return;
    const kepala = Buffer.alloc(16);
    const f = fs.openSync(filePaths[0], 'r');
    fs.readSync(f, kepala, 0, 16, 0);
    fs.closeSync(f);
    if (!kepala.toString('latin1').startsWith('SQLite format 3')) throw new Error('Berkas itu bukan salinan data Akuntansi Vibetool.');
    const { response } = await dialog.showMessageBox(jendela, { type: 'warning', message: 'Ganti semua data dengan salinan ini?', detail: 'Data yang sekarang disimpan dulu di folder cadangan.', buttons: ['Batal', 'Ganti data'], defaultId: 0, cancelId: 0 });
    if (response !== 1) return;
    await artisan('akuntansi:salin', path.join(simpanan, `sebelum-dipulihkan-${Date.now()}.sqlite`));
    menutup = true;
    jadwal.forEach(clearInterval);
    await new Promise((r) => { server.once('exit', r); server.kill(); });
    for (const x of ['', '-wal', '-shm']) fs.rmSync(basis + x, { force: true });
    fs.copyFileSync(filePaths[0], basis);
    app.relaunch();
    app.exit(0);
}

async function sandiBaru() {
    const isi = await artisan('akuntansi:pengguna');
    const email = isi.split(/\r?\n/).map((x) => x.trim()).filter(Boolean);
    if (!email.length) return dialog.showMessageBox(jendela, { message: 'Belum ada akun di aplikasi ini.' });
    const { response } = await dialog.showMessageBox(jendela, { message: 'Buat kata sandi baru untuk akun mana?', buttons: [...email.slice(0, 8), 'Batal'], cancelId: Math.min(8, email.length) });
    if (response >= Math.min(8, email.length)) return;
    const s = (await artisan('akuntansi:sandi', email[response])).match(/baru: (\S+)/)?.[1];
    clipboard.writeText(s);
    dialog.showMessageBox(jendela, { message: `Kata sandi baru: ${s}`, detail: 'Sudah disalin. Tempel di halaman masuk, lalu ganti di halaman akun Anda.' });
}

const aman = (f) => () => f().catch((e) => { catat(e.stack); dialog.showErrorBox('Belum berhasil', e.message); });

function buatMenu() {
    Menu.setApplicationMenu(Menu.buildFromTemplate([
        { label: '&Berkas', submenu: [
            { label: 'Simpan salinan data...', click: aman(salinManual) }, { label: 'Pulihkan dari salinan...', click: aman(pulihkan) }, { label: 'Buka folder data', click: () => shell.openPath(data) },
            { type: 'separator' }, { label: 'Cetak halaman', accelerator: 'Ctrl+P', click: () => BrowserWindow.getFocusedWindow()?.webContents.print() }, { type: 'separator' }, { role: 'quit', label: 'Keluar' }] },
        { label: '&Ubah', submenu: [{ role: 'undo', label: 'Urungkan' }, { role: 'redo', label: 'Ulangi' }, { type: 'separator' }, { role: 'cut', label: 'Potong' }, { role: 'copy', label: 'Salin' }, { role: 'paste', label: 'Tempel' }, { role: 'selectAll', label: 'Pilih semua' }] },
        { label: '&Tampilan', submenu: [
            { label: 'Kembali', accelerator: 'Alt+Left', click: () => jendela.webContents.navigationHistory.goBack() }, { role: 'reload', label: 'Muat ulang' }, { type: 'separator' },
            { role: 'zoomIn', label: 'Perbesar', accelerator: 'Ctrl+=' }, { role: 'zoomOut', label: 'Perkecil' }, { role: 'resetZoom', label: 'Ukuran awal' }, { role: 'togglefullscreen', label: 'Layar penuh' }] },
        { label: 'B&antuan', submenu: [
            { label: 'Panduan', click: () => jendela.loadURL(alamat + '/panduan') }, { label: 'Buat kata sandi baru...', click: aman(sandiBaru) }, { type: 'separator' },
            { label: `Tentang ${nama}`, click: () => dialog.showMessageBox(jendela, { title: nama, message: `${nama} ${app.getVersion()}`, detail: merek }) }] },
    ]));
}

/** Uji asap: membuat akun, mengisi data contoh, membuka halaman utama, dan mencetak PDF. Dipakai saat membangun. */
async function uji() {
    const hasil = {}, w = jendela.webContents, js = (x) => w.executeJavaScript(x);
    const siap = () => new Promise((r) => w.once('did-finish-load', () => setTimeout(r, 900)));
    const kirim = async (x) => { const s = siap(); await js(x); await s; };
    const potret = async (n) => fs.writeFileSync(path.join(ujian, `${n}.png`), (await jendela.capturePage()).toPNG());
    hasil.awal = new URL(w.getURL()).pathname;
    await potret('1-daftar');
    await kirim(`for (const [k,v] of Object.entries({name:'Uji',email:'uji@contoh.test',password:'rahasia-123',password_confirmation:'rahasia-123'})) document.querySelector('[name='+k+']').value=v; document.querySelector('main form, form[action="/daftar"]').submit()`);
    hasil.setelahDaftar = new URL(w.getURL()).pathname;
    await kirim(`document.querySelector('form[action="/perusahaan/contoh"]').submit()`);
    hasil.setelahContoh = new URL(w.getURL()).pathname;
    await potret('2-beranda');
    hasil.merek = await js(`document.body.innerText.replace(/\\s+/g,' ').includes(${JSON.stringify(merek)})`);
    for (const u of ['/laporan/neraca', '/dokumen/daftar/faktur_jual', '/kasir', '/pengaturan']) hasil[u] = await js(`fetch(${JSON.stringify(u)}).then(r=>r.status)`);
    hasil.pdf = await js(`fetch('/laporan/neraca?unduh=pdf').then(async r=>[r.status,new TextDecoder('latin1').decode((await r.arrayBuffer()).slice(0,5))])`);
    hasil.excel = await js(`fetch('/laporan/neraca?unduh=xlsx').then(async r=>[r.status,(await r.arrayBuffer()).byteLength])`);
    const s = siap(); w.loadURL(alamat + '/laporan/neraca'); await s; await potret('3-neraca');
    hasil.harian = (await artisan('akuntansi:harian')) || 'beres';
    const t = path.join(ujian, 'salinan.sqlite'); fs.rmSync(t, { force: true }); await artisan('akuntansi:salin', t); hasil.salinan = fs.statSync(t).size;
    hasil.sandi = /baru: \S+/.test(await artisan('akuntansi:sandi', (await artisan('akuntansi:pengguna')).trim()));
    hasil.lolos = hasil.awal === '/daftar' && hasil.setelahContoh === '/' && hasil.merek && hasil['/laporan/neraca'] === 200 && hasil['/dokumen/daftar/faktur_jual'] === 200 && hasil['/kasir'] === 200 && hasil['/pengaturan'] === 200 && hasil.pdf[0] === 200 && hasil.pdf[1] === '%PDF-' && hasil.excel[0] === 200 && hasil.excel[1] > 3000 && hasil.salinan > 100000 && hasil.sandi;
    return hasil;
}

/** Uji pembaruan: membuka data yang dibuat versi sebelumnya, masuk dengan akun lama, dan membuka halaman baru. */
async function ujiLanjut() {
    const hasil = {}, w = jendela.webContents, js = (x) => w.executeJavaScript(x);
    const siap = () => new Promise((r) => w.once('did-finish-load', () => setTimeout(r, 900)));
    hasil.versi = app.getVersion();
    hasil.cadanganSebelum = fs.readdirSync(simpanan).length;
    const surel = (await artisan('akuntansi:pengguna')).trim().split(/\s+/).find((x) => x.includes('@'));
    const sandi = (await artisan('akuntansi:sandi', surel)).match(/baru: (\S+)/)[1];
    // Yang sudah masuk di versi lama tidak perlu masuk lagi; setelah dicatat, kukinya dihapus supaya akun lamanya juga diuji.
    hasil.halamanPertama = new URL(w.getURL()).pathname;
    await w.session.clearStorageData({ storages: ['cookies'] });
    let s = siap(); w.loadURL(alamat + '/masuk'); await s;
    hasil.halamanMasuk = new URL(w.getURL()).pathname;
    if (hasil.halamanMasuk !== '/masuk') return { ...hasil, lolos: false };
    s = siap(); await js(`document.querySelector('[name=email]').value=${JSON.stringify(surel)}; document.querySelector('[name=password]').value=${JSON.stringify(sandi)}; document.querySelector('[name=password]').form.submit()`); await s;
    hasil.setelahMasuk = new URL(w.getURL()).pathname;
    for (const u of ['/', '/laporan/neraca', '/dokumen/daftar/faktur_jual', '/sambungan', '/toko', '/pajak/kirim', '/laporan/rakitan']) hasil[u] = await js(`fetch(${JSON.stringify(u)}).then(r=>r.status+' '+new URL(r.url).pathname)`);
    fs.writeFileSync(path.join(ujian, 'lanjut.png'), (await jendela.capturePage()).toPNG());
    const t = path.join(ujian, 'sesudah.sqlite'); fs.rmSync(t, { force: true }); await artisan('akuntansi:salin', t);
    hasil.lolos = hasil.setelahMasuk === '/' && hasil.cadanganSebelum > 0 && Object.entries(hasil).every(([k, v]) => !k.startsWith('/') || v === `200 ${k}`);
    return hasil;
}

async function mulai() {
    const kunci = siapkanFolder();
    buatMenu();
    buatJendela();
    const port = (await cobaPort(47113)) || (await cobaPort(0));
    alamat = `http://127.0.0.1:${port}`;
    susunLingkungan(kunci, port);
    const tanda = path.join(data, 'versi.txt');
    const lama = fs.existsSync(tanda) ? fs.readFileSync(tanda, 'utf8') : '';
    await cadangHarian(lama !== '' && lama !== app.getVersion());
    if (lama !== app.getVersion() || fs.statSync(basis).size === 0) {
        fs.rmSync(path.join(data, 'penyimpanan', 'framework', 'views'), { recursive: true, force: true });
        fs.mkdirSync(path.join(data, 'penyimpanan', 'framework', 'views'), { recursive: true });
    }
    await artisan('migrate', '--force');
    fs.writeFileSync(tanda, app.getVersion());
    nyalakanServer(port);
    await tungguServer();
    await jendela.loadURL(alamat + '/');
    if (ujian) return;
    const rutin = (x) => () => artisan(x).catch((e) => catat(`${x}: ${e.message}`));
    setTimeout(rutin('akuntansi:harian'), 8000);
    setTimeout(rutin('akuntansi:sambungan'), 20000);
    jadwal.push(setInterval(rutin('akuntansi:harian'), 3 * 3600e3), setInterval(rutin('akuntansi:antrean'), 5 * 60e3), setInterval(rutin('akuntansi:sambungan'), 5 * 60e3));
}

if (!ujian && !app.requestSingleInstanceLock()) app.quit();
else {
    app.on('second-instance', () => { if (jendela) { jendela.isMinimized() && jendela.restore(); jendela.focus(); } });
    app.whenReady().then(async () => {
        try {
            await mulai();
            if (ujian) {
                const h = await (process.argv.includes('--uji-lanjut') ? ujiLanjut() : uji());
                fs.writeFileSync(path.join(ujian, 'hasil.json'), JSON.stringify(h, null, 2));
                app.exit(h.lolos ? 0 : 1);
            }
        } catch (e) {
            catat(e.stack);
            if (ujian) { fs.writeFileSync(path.join(ujian, 'hasil.json'), JSON.stringify({ lolos: false, galat: e.stack })); return app.exit(1); }
            dialog.showErrorBox('Aplikasi belum bisa dibuka', `${e.message}\n\nCatatan lengkap: ${catatan}`);
            app.quit();
        }
    });
    const padam = () => { menutup = true; jadwal.forEach(clearInterval); server?.kill(); };
    app.on('window-all-closed', () => app.quit());
    app.on('will-quit', padam);
    process.on('exit', padam);
}
