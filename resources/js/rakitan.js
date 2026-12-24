/** Penyusun laporan: susunan disimpan di r, lalu dikirim sebagai JSON di alamat halaman. */
export default (o) => ({
    r: { hitung: [], saring: [], grup: [], ...o.susunan },
    sumber: o.sumber,
    get ada() { return this.sumber[this.r.sumber].kolom; },
    get kunci() { return Object.keys(this.ada); },
    angka(k) { return ['uang', 'qty', 'persen', 'bulat'].includes(this.ada[k]?.[1]); },
    get kolomAngka() { return this.kunci.filter((k) => this.angka(k)); },
    get kolomTeks() { return this.kunci.filter((k) => !this.angka(k)); },
    get isi() {
        const h = this.r.hitung.filter((x) => x.nama && x.a && x.b !== '').map((x) => ({ ...x, b: x.tetap ? window.Angka.baca(x.nilai) : x.b }));
        return JSON.stringify({ ...this.r, hitung: h.map(({ tetap, nilai, ...x }) => x), saring: this.r.saring.filter((x) => x.k), grup: this.r.grup.filter(Boolean) });
    },
    init() {
        this.r.hitung = this.r.hitung.map((h) => (typeof h.b === 'number' ? { ...h, tetap: true, nilai: window.Angka.tulisQty(h.b), b: 0 } : { ...h, tetap: false, nilai: '' }));
    },
    gantiSumber() {
        Object.assign(this.r, { kolom: this.kunci.slice(0, 5), grup: [], hitung: [], saring: [], urut: '' });
    },
    pilih(k) {
        const i = this.r.kolom.indexOf(k);
        if (i < 0) this.r.kolom.push(k);
        else this.r.kolom.splice(i, 1);
    },
    geser(i, n) {
        const j = i + n;
        if (j < 0 || j >= this.r.kolom.length) return;
        [this.r.kolom[i], this.r.kolom[j]] = [this.r.kolom[j], this.r.kolom[i]];
    },
    tambahHitung() { this.r.hitung.push({ nama: '', a: this.kolomAngka[0], op: '-', b: this.kolomAngka[1] || this.kolomAngka[0], tetap: false, nilai: '' }); },
    tambahSaring() { this.r.saring.push({ k: this.kunci[0], op: 'berisi', v: '' }); },
    contoh(x) { Object.assign(this.r, { grup: [], hitung: [], saring: [], urut: '', turun: false, batas: 0 }, JSON.parse(JSON.stringify(x))); this.$nextTick(() => this.$root.requestSubmit()); },
});
