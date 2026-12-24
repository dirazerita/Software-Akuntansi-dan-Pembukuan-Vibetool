/**
 * Jembatan ke aplikasi HP (folder android dan ios). Di peramban biasa semua fungsi ini tidak ada.
 * Aplikasi hanya menerima pesan dari alamat server yang dipilih penggunanya.
 */
const android = window.aplikasi;
const ios = window.webkit?.messageHandlers?.aplikasi;

const kirim = (isi) => (android ? android.postMessage(JSON.stringify(isi)) : ios.postMessage(isi));
const ada = Boolean(android?.postMessage || ios);

let tunggu = null;
// Aplikasi memanggil ini setelah kameranya membaca kode, atau dengan null bila dibatalkan.
window.hasilPindai = (kode) => { tunggu?.(kode || null); tunggu = null; };
if (android) android.onmessage = (e) => { const x = JSON.parse(e.data); if (x.jenis === 'pindai') window.hasilPindai(x.kode); };

if (ada) window.print = () => kirim({ jenis: 'cetak' });

export default {
    ada,
    /** Baca barcode atau QR dengan kamera HP. */
    pindai: () => new Promise((selesai) => { tunggu?.(null); tunggu = selesai; kirim({ jenis: 'pindai' }); }),
    atur: () => kirim({ jenis: 'atur' }),
};
