import { baca, tulis } from './angka';

const kosong = () => ({ kunci: Math.random(), akun_id: '', akun_label: '', debit: '', kredit: '', keterangan: '', kontak_id: '', departemen_id: '', proyek_id: '' });

export default (o) => ({
    j: { ...o.jurnal, baris: (o.jurnal.baris?.length ? o.jurnal.baris : [{}, {}]).map((b) => ({ ...kosong(), ...b })) },
    akun: o.akun,
    galat: '',
    sibuk: false,
    tulis,
    get debit() { return this.j.baris.reduce((s, b) => s + baca(b.debit), 0); },
    get kredit() { return this.j.baris.reduce((s, b) => s + baca(b.kredit), 0); },
    get beda() { return Math.round((this.debit - this.kredit) * 100) / 100; },
    tambah() {
        // Baris baru langsung diisi penyeimbang.
        const b = kosong();
        if (this.beda > 0) b.kredit = tulis(this.beda);
        if (this.beda < 0) b.debit = tulis(-this.beda);
        this.j.baris.push(b);
    },
    hapus(i) { this.j.baris.splice(i, 1); },
    async simpan(posting) {
        this.galat = '';
        this.sibuk = true;
        try {
            const r = await window.kirim(o.url, { ...this.j, posting, baris: this.j.baris.filter((b) => b.akun_id).map((b) => ({ ...b, debit: baca(b.debit), kredit: baca(b.kredit) })) }, o.ubah ? 'PUT' : 'POST');
            window.location = r.ke;
        } catch (e) {
            this.galat = e.message;
            this.sibuk = false;
        }
    },
});
