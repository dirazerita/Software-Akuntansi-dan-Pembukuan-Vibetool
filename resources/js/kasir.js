import { baca, tulis, tulisQty } from './angka';

/** Kasir cepat: pilih atau pindai barang, terima uang, cetak struk. */
export default (o) => ({
    cari: '',
    barang: [],
    keranjang: [],
    akun: o.akun,
    kontak_id: o.kontak,
    diterima: '',
    diskon: '',
    galat: '',
    sibuk: false,
    selesai: null,
    tulis,
    tulisQty,
    init() { this.muat(); },
    async muat() {
        const r = await fetch('/cari/produk?kasir=1&q=' + encodeURIComponent(this.cari), { headers: { Accept: 'application/json' } });
        this.barang = await r.json();
    },
    async enter() {
        await this.muat();
        const pas = this.barang.find((x) => x.barcode === this.cari || x.kode === this.cari) || (this.barang.length === 1 ? this.barang[0] : null);
        if (pas) { this.masuk(pas); this.cari = ''; this.muat(); }
    },
    /** Kamera HP: baca terus sampai dibatalkan, supaya belanjaan banyak tidak perlu menekan tombol berulang. */
    async kamera() {
        for (let kode; (kode = await this.$store.hp.pindai());) {
            this.cari = kode;
            await this.enter();
            if (this.cari) break;
        }
    },
    masuk(x) {
        this.selesai = null;
        const a = this.keranjang.find((k) => k.id === x.id);
        a ? a.qty++ : this.keranjang.push({ id: x.id, nama: x.nama, harga: x.harga_jual, qty: 1, pajak_id: x.pajak_jual_id || '' });
    },
    ubah(k, n) {
        k.qty = Math.max(0, baca(k.qty) + n);
        if (!k.qty) this.keranjang = this.keranjang.filter((x) => x !== k);
    },
    get jumlah() { return this.keranjang.reduce((s, k) => s + k.harga * baca(k.qty), 0); },
    get total() { return Math.max(0, this.jumlah - baca(this.diskon)); },
    get kembali() { return baca(this.diterima) - this.total; },
    async bayar() {
        if (!this.keranjang.length) return;
        this.galat = '';
        this.sibuk = true;
        try {
            this.selesai = await window.kirim('/kasir', { akun_kas_id: this.akun, kontak_id: this.kontak_id, diskon: baca(this.diskon), diterima: baca(this.diterima) || this.total, baris: this.keranjang.map((k) => ({ produk_id: k.id, qty: baca(k.qty), harga: k.harga, pajak_id: k.pajak_id })) });
            this.keranjang = [];
            this.diterima = '';
            this.diskon = '';
            this.muat();
        } catch (e) {
            this.galat = e.message;
        }
        this.sibuk = false;
    },
});
