import { baca, tulis, tulisQty, sen } from './angka';

const barisKosong = () => ({ kunci: Math.random(), produk_id: '', akun_id: '', asal_baris_id: null, label: '', deskripsi: '', qty: 1, satuan: '', satuanAda: [], harga: 0, diskon_persen: 0, diskon: 0, pajak_id: '', potong_id: '', gudang_id: '', departemen_id: '', proyek_id: '', batch: '', kedaluwarsa: '', seri: '', lacak: 'tidak', stok: null, rinci: false });

/** Formulir semua dokumen jual dan beli. Hitungan di sini hanya pratinjau; server menghitung ulang. */
export default (o) => ({
    d: { ...o.dokumen, baris: (o.dokumen.baris?.length ? o.dokumen.baris : [{}]).map((b) => ({ ...barisKosong(), ...b })) },
    pajak: o.pajak,
    galat: '',
    sibuk: false,
    tulis,
    tulisQty,
    init() {
        this.$watch('d.kontak_id', () => this.sesuaikanHarga());
    },
    tambah(b = {}) {
        this.d.baris.push({ ...barisKosong(), ...b });
    },
    hapus(i) {
        this.d.baris.splice(i, 1);
        if (!this.d.baris.length) this.tambah();
    },
    pilihKontak(x) {
        this.d.kontak_id = x.id;
        this.d.kontak_label = x.label;
        if (x.termin !== undefined && this.d.tanggal && !this.d.tempoManual) {
            const t = new Date(this.d.tanggal + 'T00:00:00');
            t.setDate(t.getDate() + (x.termin || 0));
            this.d.jatuh_tempo = [t.getFullYear(), String(t.getMonth() + 1).padStart(2, '0'), String(t.getDate()).padStart(2, '0')].join('-');
        }
        if (x.sales_id) this.d.sales_id = x.sales_id;
    },
    async pilihBarang(b, x) {
        if (!x.id) return Object.assign(b, { produk_id: '', akun_id: '', label: '' });
        const akun = x.jenis === 'akun';
        Object.assign(b, {
            produk_id: akun ? '' : x.id, akun_id: akun ? x.akun_id : '', label: x.label, deskripsi: akun ? b.deskripsi || x.nama : x.nama, satuan: x.satuan || '', satuanAda: x.satuanAda || [],
            harga: o.sisi === 'jual' ? x.harga_jual || 0 : x.harga_beli || 0, pajak_id: (o.sisi === 'jual' ? x.pajak_jual_id : x.pajak_beli_id) || (akun ? '' : o.pajakBawaan) || '', lacak: x.lacak || 'tidak', stok: x.stok ?? null,
        });
        b.rinci = b.lacak !== 'tidak';
        if (!akun && o.sisi === 'jual' && this.d.kontak_id) await this.hargaBaris(b);
        if (b === this.d.baris[this.d.baris.length - 1]) this.tambah();
    },
    async hargaBaris(b) {
        if (!b.produk_id || o.sisi !== 'jual') return;
        const q = new URLSearchParams({ kontak_id: this.d.kontak_id || '', qty: b.qty, satuan: b.satuan || '', tanggal: this.d.tanggal || '' });
        const r = await fetch(`/cari/harga/${b.produk_id}?${q}`, { headers: { Accept: 'application/json' } });
        if (r.ok) b.harga = (await r.json()).harga;
    },
    sesuaikanHarga() {
        if (o.dokumen.id || o.dokumen.asal_id) return;
        this.d.baris.forEach((b) => this.hargaBaris(b));
    },
    /** Sama dengan HitungDokumen di server. */
    get hitung() {
        const p = Object.fromEntries(this.pajak.map((x) => [x.id, x]));
        const baris = this.d.baris.map((b) => {
            const bruto = sen(baca(b.harga) * baca(b.qty));
            const diskon = baca(b.diskon_persen) ? sen((bruto * baca(b.diskon_persen)) / 100) : baca(b.diskon);
            return { b, jumlah: bruto - diskon, bobot: b.akun_id && !b.produk_id && baca(b.harga) < 0 ? 0 : Math.max(0, bruto - diskon) };
        });
        const dasar = baris.reduce((s, x) => s + x.bobot, 0);
        const diskon = baca(this.d.diskon_persen) ? sen((dasar * baca(this.d.diskon_persen)) / 100) : Math.min(baca(this.d.diskon), dasar);
        let dpp = 0, pajak = 0, potongan = 0;
        const rinci = {};
        baris.forEach((x) => {
            const neto = x.jumlah - (dasar ? (diskon * x.bobot) / dasar : 0);
            const t = p[x.b.pajak_id], w = p[x.b.potong_id];
            const e = t ? (t.tarif * t.p) / t.q / 100 : 0;
            const d = this.d.termasuk_pajak && t ? neto / (1 + e) : neto;
            const n = t ? sen(this.d.termasuk_pajak ? neto - d : d * e) : 0;
            const pot = w ? sen((d * w.tarif * w.p) / w.q / 100) : 0;
            dpp += d; pajak += n; potongan += pot;
            if (n) rinci[t.nama] = (rinci[t.nama] || 0) + n;
            if (pot) rinci[w.nama] = (rinci[w.nama] || 0) - pot;
        });
        const subtotal = baris.reduce((s, x) => s + x.jumlah, 0);
        let total = sen(dpp) + pajak + baca(this.d.ongkir);
        let bulat = 0;
        if (o.pembulatan > 0 && this.d.mata_uang === 'IDR') { const t = Math.round(total / o.pembulatan) * o.pembulatan; bulat = t - total; total = t; }
        return { perBaris: baris.map((x) => x.jumlah), subtotal, diskon, dpp: sen(dpp), pajak, potongan, bulat, total: total - potongan, rinci };
    },
    async simpan(posting) {
        this.galat = '';
        this.sibuk = true;
        try {
            const isi = { ...this.d, posting, baris: this.d.baris.filter((b) => b.produk_id || b.akun_id || (b.deskripsi && baca(b.harga))).map((b) => ({ ...b, qty: baca(b.qty), harga: baca(b.harga), diskon: baca(b.diskon), diskon_persen: baca(b.diskon_persen) })) };
            ['diskon', 'diskon_persen', 'ongkir', 'kurs'].forEach((k) => { isi[k] = baca(isi[k]); });
            const r = await window.kirim(o.url, isi, o.cara || 'POST');
            window.location = r.ke;
        } catch (e) {
            this.galat = e.message;
            this.sibuk = false;
            this.$nextTick(() => this.$refs.galat?.scrollIntoView({ block: 'center' }));
        }
    },
});
