/** Kotak pilihan yang bisa dicari, dari daftar tetap atau pencarian server. */
export default (o) => ({
    awal: '',
    buka: false,
    teks: o.label || '',
    nilai: o.nilai ?? '',
    daftar: o.daftar || [],
    sorot: 0,
    muat: false,
    waktu: null,
    init() {
        if (!this.teks && this.nilai && o.daftar) this.teks = o.daftar.find((x) => String(x.id) === String(this.nilai))?.label || '';
        this.awal = this.teks;
    },
    get hasil() {
        if (o.url) return this.daftar;
        const c = this.teks === this.awal ? '' : this.teks.toLowerCase();
        return (o.daftar || []).filter((x) => x.label.toLowerCase().includes(c)).slice(0, 60);
    },
    cari() {
        this.buka = true;
        this.sorot = 0;
        if (!o.url) return;
        clearTimeout(this.waktu);
        this.waktu = setTimeout(async () => {
            this.muat = true;
            try {
                const r = await fetch(o.url + (o.url.includes('?') ? '&' : '?') + 'q=' + encodeURIComponent(this.teks === this.awal ? '' : this.teks), { headers: { Accept: 'application/json' } });
                this.daftar = await r.json();
            } finally {
                this.muat = false;
            }
        }, 160);
    },
    ambil(x) {
        if (!x) return;
        this.nilai = x.id;
        this.teks = this.awal = x.label;
        this.buka = false;
        this.$dispatch('terpilih', x);
        this.$nextTick(() => this.$refs.nilai?.dispatchEvent(new Event('change', { bubbles: true })));
    },
    tutup() {
        setTimeout(() => {
            this.buka = false;
            if (this.teks === '') {
                if (this.nilai !== '') {
                    this.nilai = '';
                    this.awal = '';
                    this.$dispatch('terpilih', { id: '', label: '' });
                }
            } else this.teks = this.awal;
        }, 160);
    },
    tombol(e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); this.buka ? (this.sorot = Math.min(this.sorot + 1, this.hasil.length - 1)) : this.cari(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); this.sorot = Math.max(0, this.sorot - 1); }
        else if (e.key === 'Enter' && this.buka) { e.preventDefault(); this.ambil(this.hasil[this.sorot]); }
        else if (e.key === 'Escape') this.buka = false;
    },
});
